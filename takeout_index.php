<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

$currentYear  = date('Y');
$currentMonth = date('m');
$selectedYear  = $_GET['year']  ?? $currentYear;
$selectedMonth = $_GET['month'] ?? $currentMonth;

/** 允许排序字段（使用选择字段/别名直接排序） */
$allowedSortFields = ['shop', 'channel', 'price', 'purchase_date'];
$sortField = in_array($_GET['sort'] ?? '', $allowedSortFields, true) ? $_GET['sort'] : 'purchase_date';
$sortDir   = (($_GET['dir'] ?? '') === 'asc') ? 'asc' : 'desc';

$yearList  = $pdo->query("SELECT DISTINCT YEAR(purchase_date) AS y FROM takeout_records ORDER BY y DESC")->fetchAll(PDO::FETCH_COLUMN);
$monthList = range(1, 12);

/** 年月筛选条件 */
$whereSQL = '';
$params   = [];
if ($selectedYear !== 'all') {
  $whereSQL .= "YEAR(r.purchase_date) = ?";
  $params[]  = (int)$selectedYear;
}
if ($selectedMonth !== 'all') {
  if ($whereSQL !== '') $whereSQL .= " AND ";
  $whereSQL .= "MONTH(r.purchase_date) = ?";
  $params[]  = (int)$selectedMonth;
}
$whereClause = $whereSQL !== '' ? "WHERE $whereSQL" : '';

/** —— 推荐：最近10次中“最常用店铺与渠道”（并列取最近） —— */
$suggestShopId    = null;
$suggestChannelId = null;

$last10 = $pdo->query("
  SELECT shop_id, channel_id
  FROM takeout_records
  ORDER BY purchase_date DESC, id DESC
  LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

if ($last10) {
  $shopFreq = $channelFreq = [];
  foreach ($last10 as $row) {
    $sid = (int)$row['shop_id'];
    $cid = (int)$row['channel_id'];
    $shopFreq[$sid]    = ($shopFreq[$sid]    ?? 0) + 1;
    $channelFreq[$cid] = ($channelFreq[$cid] ?? 0) + 1;
  }
  if ($shopFreq) {
    arsort($shopFreq);
    $top = reset($shopFreq);
    $cands = array_keys(array_filter($shopFreq, fn($c)=>$c===$top));
    foreach ($last10 as $row) { if (in_array((int)$row['shop_id'], $cands, true)) { $suggestShopId = (int)$row['shop_id']; break; } }
  }
  if ($channelFreq) {
    arsort($channelFreq);
    $top = reset($channelFreq);
    $cands = array_keys(array_filter($channelFreq, fn($c)=>$c===$top));
    foreach ($last10 as $row) { if (in_array((int)$row['channel_id'], $cands, true)) { $suggestChannelId = (int)$row['channel_id']; break; } }
  }
}

/** 下拉数据 */
$shops = $pdo->query("SELECT id, name FROM takeout_shops ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$channels = $pdo->query("SELECT id, name FROM takeout_channels ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

/** 排序规则：同一天按 created_at DESC；其他排序并列时也按时间优先 */
switch ($sortField) {
  case 'shop':     // 别名 s.name AS shop
  case 'channel':  // 别名 c.name AS channel
  case 'price':    // r.price
    $orderSql = "$sortField $sortDir, r.purchase_date DESC, r.created_at DESC, r.id DESC";
    break;
  case 'purchase_date':
  default:
    // 关键：同一天固定按 created_at DESC（不跟随 dir 反转）
    $orderSql = "r.purchase_date $sortDir, r.created_at DESC, r.id DESC";
    break;
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>外卖消费记录</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- 使用本地 Tabler，与饮品页一致 -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .table-responsive-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .table-tight { table-layout: auto; width: 100%; --tblr-table-cell-padding-y:.42rem; --tblr-table-cell-padding-x:.6rem; }
    .table-tight th a { text-decoration: none; color: inherit; }
    .table-tight th a:hover { text-decoration: underline; }
    .month-row { font-weight: 600; }
    .table-tight .month-row td { padding-top:.36rem; padding-bottom:.36rem; }
    .col-actions .btn-list { display:inline-flex; gap:.25rem; flex-wrap:nowrap; align-items:center; }
    .col-actions .btn { padding:.25rem .45rem; line-height:1; }

    @media (min-width:577px){ .table-tight th, .table-tight td { white-space: normal; } }
    @media (max-width:576px){
      .table-tight{ font-size:.98rem; --tblr-table-cell-padding-y:.48rem; --tblr-table-cell-padding-x:.56rem; }
      .table-tight th, .table-tight td{ white-space:nowrap; }
      .month-row .d-flex{ flex-wrap:nowrap; gap:.5rem; }
      .col-actions{ width:1%; }
    }

    /* 暗色下关闭条纹 */
    html[data-bs-theme="dark"] .table,
    html[data-bs-theme="dark"] .table-striped,
    html[data-bs-theme="dark"] .card-table{
      --tblr-table-bg-type:none!important;
      --tblr-table-striped-bg:transparent!important;
    }
    html[data-bs-theme="dark"] .table-hover>tbody>tr:hover{
      --tblr-table-hover-bg:rgba(255,255,255,.06);
      --tblr-table-hover-color:inherit;
    }
    html[data-bs-theme="dark"] .table{ --tblr-border-color:rgba(255,255,255,.12); }
    html[data-bs-theme="dark"] .card-table .month-row{ background-color:rgba(255,255,255,.06)!important; color:inherit; }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">外卖消费记录</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php include 'header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper">
      <!-- 页头 -->
      <div class="page-header">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">外卖消费记录</h2>
              <div class="text-secondary">
                管理外卖账单、快速添加与按年月筛选；同一天内按添加时间倒序展示（越晚越靠上）。
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 内容 -->
      <div class="page-body">
        <div class="container-tight">

          <!-- 筛选卡片 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">按时间筛选</h3>
            </div>
            <div class="card-body">
              <form method="get" class="row g-2">
                <div class="col-6 col-md-3">
                  <div class="form-label">年份</div>
                  <select name="year" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>>全部年份</option>
                    <?php foreach ($yearList as $y): ?>
                      <option value="<?= $y ?>" <?= (string)$y === (string)$selectedYear ? 'selected' : '' ?>><?= $y ?> 年</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-3">
                  <div class="form-label">月份</div>
                  <select name="month" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?= $selectedMonth === 'all' ? 'selected' : '' ?>>全部月份</option>
                    <?php foreach ($monthList as $m): $mVal = str_pad($m, 2, '0', STR_PAD_LEFT); ?>
                      <option value="<?= $mVal ?>" <?= (string)$mVal === (string)$selectedMonth ? 'selected' : '' ?>><?= $m ?> 月</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <!-- 切换年月不丢排序 -->
                <input type="hidden" name="sort" value="<?= htmlspecialchars($sortField) ?>">
                <input type="hidden" name="dir"  value="<?= htmlspecialchars($sortDir) ?>">
              </form>
            </div>
          </div>

          <!-- 添加记录卡片 -->
          <div class="card card-md mb-4">
            <div class="card-header">
              <h3 class="card-title">添加记录</h3>
            </div>
            <div class="card-body">
              <form class="row g-3" method="post" action="takeout_add_record.php">
                <div class="col-12 col-md-4">
                  <label class="form-label">店铺</label>
                  <select class="form-select" name="shop_id" required>
                    <?php foreach ($shops as $s): ?>
                      <option value="<?= (int)$s['id'] ?>" <?= ($suggestShopId !== null && (int)$s['id'] === $suggestShopId) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-12 col-md-4">
                  <label class="form-label">渠道</label>
                  <select class="form-select" name="channel_id" required>
                    <?php foreach ($channels as $c): ?>
                      <option value="<?= (int)$c['id'] ?>" <?= ($suggestChannelId !== null && (int)$c['id'] === $suggestChannelId) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label">价格（元）</label>
                  <input type="number" class="form-control" name="price" step="0.01" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">日期</label>
                    <input type="date" class="form-control" name="purchase_date" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">添加记录</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                  <div class="w-100 my-1 d-block d-md-none"></div>
                  <a href="takeout_shops.php" class="btn btn-secondary">管理店铺</a>
                  <a href="takeout_channels.php" class="btn btn-outline-secondary">管理渠道</a>
                  <a href="import_takeout.php" class="btn btn-outline-secondary">导入数据</a>
                </div>
              </form>
            </div>
          </div>

          <!-- 动态范围标题 -->
          <div class="mb-2">
            <h3 class="m-0">
              <?php
                if ($selectedYear === 'all' && $selectedMonth === 'all') {
                  echo "全部记录";
                } elseif ($selectedYear !== 'all' && $selectedMonth === 'all') {
                  echo "{$selectedYear} 年全部记录";
                } elseif ($selectedYear === 'all' && $selectedMonth !== 'all') {
                  echo "{$selectedMonth} 月所有年份记录";
                } else {
                  echo "{$selectedYear} 年 {$selectedMonth} 月记录";
                }
              ?>
            </h3>
          </div>

          <!-- 记录表格 -->
          <div class="card">
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-striped table-hover table-tight">
                  <thead>
                    <tr>
                      <?php
                        $toggleDir = $sortDir === 'asc' ? 'desc' : 'asc';
                        $baseLink  = "year=$selectedYear&month=$selectedMonth";
                      ?>
                      <th>
                        <a href="?<?= "$baseLink&sort=shop&dir=$toggleDir" ?>">
                          店铺<?= $sortField === 'shop' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>
                        <a href="?<?= "$baseLink&sort=channel&dir=$toggleDir" ?>">
                          渠道<?= $sortField === 'channel' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th class="text-nowrap">
                        <a href="?<?= "$baseLink&sort=price&dir=$toggleDir" ?>">
                          价格<?= $sortField === 'price' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th class="text-nowrap">
                        <a href="?<?= "$baseLink&sort=purchase_date&dir=$toggleDir" ?>">
                          日期<?= $sortField === 'purchase_date' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>操作</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    /** 查询并按所选字段排序（shop/channel 为别名） */
                    $stmt = $pdo->prepare("
                      SELECT r.id, r.price, r.purchase_date, r.created_at, s.name AS shop, c.name AS channel
                      FROM takeout_records r
                      JOIN takeout_shops s    ON r.shop_id = s.id
                      JOIN takeout_channels c ON r.channel_id = c.id
                      $whereClause
                      ORDER BY $orderSql
                    ");
                    $stmt->execute($params);
                    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    /** 分组到月份 */
                    $grouped = [];
                    foreach ($records as $r) {
                      $key = date('Y-m', strtotime($r['purchase_date']));
                      $grouped[$key][] = $r;
                    }

                    $palette = ['bg-azure-lt','bg-green-lt','bg-orange-lt','bg-cyan-lt','bg-pink-lt','bg-yellow-lt','bg-purple-lt','bg-red-lt','bg-blue-lt'];
                    $index = 0;

                    foreach ($grouped as $month => $items):
                      $bg = $palette[$index++ % count($palette)];
                      $monthText  = date('Y年n月', strtotime($month));
                      $monthTotal = array_sum(array_column($items, 'price'));
                      $monthCount = count($items);
                      $monthAvg   = $monthCount > 0 ? number_format($monthTotal / $monthCount, 2) : '0.00';
                    ?>
                    <tr class="month-row <?= $bg ?>">
                      <td colspan="5">
                        <div class="d-flex align-items-center gap-3">
                          <span><?= $monthText ?></span>
                          <span>合计：<strong><?= number_format($monthTotal, 2) ?></strong>元</span>
                          <span>均价：<strong><?= $monthAvg ?></strong>元</span>
                          <span>单数：<strong><?= $monthCount ?></strong>单</span>
                        </div>
                      </td>
                    </tr>
                    <?php foreach ($items as $r): ?>
                      <tr>
                        <td><?= htmlspecialchars($r['shop']) ?></td>
                        <td><?= htmlspecialchars($r['channel']) ?></td>
                        <td><?= number_format($r['price'], 2) ?></td>
                        <td>
                          <?= htmlspecialchars($r['purchase_date']) ?>
                          <?php /* 调试可显示添加时间： */ ?>
                          <?php /* <div class="text-secondary small">添加：<?= htmlspecialchars($r['created_at']) ?></div> */ ?>
                        </td>
                        <td class="col-actions">
                          <div class="btn-list">
                            <a href="takeout_edit_record.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-primary" title="编辑">✏️</a>
                            <a href="takeout_delete_record.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-danger" title="删除" onclick="return confirm('确认删除此记录？')">🗑️</a>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php endforeach; ?>

                    <?php if (count($records) === 0): ?>
                      <tr><td colspan="5" class="text-center text-secondary">暂无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可填页脚 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
