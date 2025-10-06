<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

$currentYear  = date('Y');
$currentMonth = date('m');
$selectedYear  = $_GET['year']  ?? $currentYear;
$selectedMonth = $_GET['month'] ?? $currentMonth;

$filterChannel  = $_GET['channel']  ?? '';
$filterPlatform = $_GET['platform'] ?? '';
$filterMethod   = $_GET['method']   ?? '';
$filterTag      = $_GET['tag']      ?? '';
$filterRemark   = trim($_GET['remark'] ?? '');

/** 允许排序字段（使用 SELECT 中的别名或字段名） */
$allowedSortFields = ['channel','platform','method','remark','price','purchase_date'];
$sortField = in_array($_GET['sort'] ?? '', $allowedSortFields, true) ? $_GET['sort'] : 'purchase_date';
$sortDir   = (($_GET['dir'] ?? '') === 'asc') ? 'asc' : 'desc';
$toggleDir = $sortDir === 'asc' ? 'desc' : 'asc';

/** 年份与下拉数据 */
$yearList  = $pdo->query("SELECT DISTINCT YEAR(purchase_date) AS y FROM daily_records ORDER BY y DESC")->fetchAll(PDO::FETCH_COLUMN);
$tags      = $pdo->query("SELECT id, name FROM daily_tags WHERE visible = 1 ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$channels  = $pdo->query("SELECT id, name FROM daily_channels ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$platforms = $pdo->query("SELECT id, name FROM daily_platforms ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$methods   = $pdo->query("SELECT id, name FROM daily_methods ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

/** WHERE 构建 */
$where = [];
$params = [];

if ($selectedYear !== 'all') { $where[] = "YEAR(r.purchase_date) = ?";  $params[] = (int)$selectedYear; }
if ($selectedMonth !== 'all'){ $where[] = "MONTH(r.purchase_date) = ?"; $params[] = (int)$selectedMonth; }

if ($filterChannel !== '')  { $where[] = "r.channel_id  = ?"; $params[] = (int)$filterChannel; }
if ($filterPlatform !== '') { $where[] = "r.platform_id = ?"; $params[] = (int)$filterPlatform; }
if ($filterMethod !== '')   { $where[] = "r.method_id   = ?"; $params[] = (int)$filterMethod; }
if ($filterTag !== '')      { $where[] = "r.tag_id      = ?"; $params[] = (int)$filterTag; }
if ($filterRemark !== '')   { $where[] = "r.remark LIKE ?";   $params[] = '%'.$filterRemark.'%'; }

$whereClause = $where ? ('WHERE '.implode(' AND ', $where)) : '';

/** 推荐默认选项：最近10次记录中出现频率最高（并列按最近出现优先） */
$suggestChannelId = null;
$suggestPlatformId = null;
$suggestMethodId   = null;

$last10 = $pdo->query("
  SELECT channel_id, platform_id, method_id
  FROM daily_records
  ORDER BY purchase_date DESC, id DESC
  LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

if ($last10) {
  $chFreq = $pfFreq = $mdFreq = [];
  foreach ($last10 as $row) {
    if (!is_null($row['channel_id']))  $chFreq[(int)$row['channel_id']]  = ($chFreq[(int)$row['channel_id']]  ?? 0) + 1;
    if (!is_null($row['platform_id'])) $pfFreq[(int)$row['platform_id']] = ($pfFreq[(int)$row['platform_id']] ?? 0) + 1;
    if (!is_null($row['method_id']))   $mdFreq[(int)$row['method_id']]   = ($mdFreq[(int)$row['method_id']]   ?? 0) + 1;
  }
  if ($chFreq) {
    arsort($chFreq);
    $top = reset($chFreq);
    $cands = array_keys(array_filter($chFreq, fn($c)=>$c===$top));
    foreach ($last10 as $row) { $id=(int)$row['channel_id'];  if (in_array($id,$cands,true)) { $suggestChannelId=$id; break; } }
  }
  if ($pfFreq) {
    arsort($pfFreq);
    $top = reset($pfFreq);
    $cands = array_keys(array_filter($pfFreq, fn($c)=>$c===$top));
    foreach ($last10 as $row) { $id=(int)$row['platform_id']; if (in_array($id,$cands,true)) { $suggestPlatformId=$id; break; } }
  }
  if ($mdFreq) {
    arsort($mdFreq);
    $top = reset($mdFreq);
    $cands = array_keys(array_filter($mdFreq, fn($c)=>$c===$top));
    foreach ($last10 as $row) { $id=(int)$row['method_id'];   if (in_array($id,$cands,true)) { $suggestMethodId=$id; break; } }
  }
}

/** 基础查询串（切换排序时保留筛选） */
$baseQueryArr = [
  'year'    => $selectedYear,
  'month'   => $selectedMonth,
  'channel' => $filterChannel,
  'platform'=> $filterPlatform,
  'method'  => $filterMethod,
  'tag'     => $filterTag,
  'remark'  => $filterRemark,
];
$baseLink = http_build_query($baseQueryArr);

/** 排序规则：同一天按 created_at DESC；其他排序并列时也按时间优先 */
switch ($sortField) {
  case 'channel':   // 别名 ch.name AS channel
  case 'platform':  // 别名 pf.name AS platform
  case 'method':    // 别名 pm.name AS method
  case 'remark':    // 别名 r.remark AS remark
  case 'price':     // r.price
    $orderSql = "$sortField $sortDir, r.purchase_date DESC, r.created_at DESC, r.id DESC";
    break;
  case 'purchase_date':
  default:
    // 关键：同一天 created_at DESC（不随 dir 反转）
    $orderSql = "r.purchase_date $sortDir, r.created_at DESC, r.id DESC";
    break;
}

/** 查询记录：显式取出 created_at 便于调试/展示 */
$sql = "
  SELECT
    r.id,
    r.price,
    r.purchase_date,
    r.created_at,
    r.remark AS remark,
    ch.name AS channel,
    pf.name AS platform,
    pm.name AS method,
    tg.name AS tag
  FROM daily_records r
  LEFT JOIN daily_channels  ch ON r.channel_id  = ch.id
  LEFT JOIN daily_platforms pf ON r.platform_id = pf.id
  LEFT JOIN daily_methods   pm ON r.method_id   = pm.id
  LEFT JOIN daily_tags      tg ON r.tag_id      = tg.id
  $whereClause
  ORDER BY $orderSql
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>日常消费记录</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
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

    @media (min-width:577px){ .table-tight th,.table-tight td{ white-space: normal; } }
    @media (max-width:576px){
      .table-tight{ font-size:.98rem; --tblr-table-cell-padding-y:.48rem; --tblr-table-cell-padding-x:.56rem; }
      .table-tight th,.table-tight td{ white-space:nowrap; }
      .month-row .d-flex{ flex-wrap:nowrap; gap:.5rem; }
      .col-actions{ width:1%; }
    }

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
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">日常消费记录</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php include 'header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper">
      <div class="page-header">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">日常消费记录</h2>
              <div class="text-secondary">
                管理日常账单，支持多条件筛选与排序；同一天内按添加时间倒序展示（越晚越靠上）。
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="page-body">
        <div class="container-tight">

          <!-- 筛选 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">筛选条件</h3>
            </div>
            <div class="card-body">
              <form method="get" class="row g-2">
                <div class="col-6 col-md-2">
                  <div class="form-label">年份</div>
                  <select name="year" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?= $selectedYear==='all' ? 'selected':'' ?>>全部年份</option>
                    <?php foreach ($yearList as $y): ?>
                      <option value="<?= $y ?>" <?= (string)$y===(string)$selectedYear?'selected':'' ?>><?= $y ?> 年</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <div class="form-label">月份</div>
                  <select name="month" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?= $selectedMonth==='all' ? 'selected':'' ?>>全部月份</option>
                    <?php for ($m=1;$m<=12;$m++): $mv=str_pad($m,2,'0',STR_PAD_LEFT); ?>
                      <option value="<?= $mv ?>" <?= $mv===(string)$selectedMonth?'selected':'' ?>><?= $m ?> 月</option>
                    <?php endfor; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <div class="form-label">渠道</div>
                  <select name="channel" class="form-select" onchange="this.form.submit()">
                    <option value="">全部</option>
                    <?php foreach ($channels as $c): ?>
                      <option value="<?= $c['id'] ?>" <?= (string)$c['id']===(string)$filterChannel?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <div class="form-label">平台</div>
                  <select name="platform" class="form-select" onchange="this.form.submit()">
                    <option value="">全部</option>
                    <?php foreach ($platforms as $p): ?>
                      <option value="<?= $p['id'] ?>" <?= (string)$p['id']===(string)$filterPlatform?'selected':'' ?>><?= htmlspecialchars($p['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <div class="form-label">方式</div>
                  <select name="method" class="form-select" onchange="this.form.submit()">
                    <option value="">全部</option>
                    <?php foreach ($methods as $m): ?>
                      <option value="<?= $m['id'] ?>" <?= (string)$m['id']===(string)$filterMethod?'selected':'' ?>><?= htmlspecialchars($m['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <div class="form-label">标签</div>
                  <select name="tag" class="form-select" onchange="this.form.submit()">
                    <option value="">全部</option>
                    <?php foreach ($tags as $t): ?>
                      <option value="<?= $t['id'] ?>" <?= (string)$t['id']===(string)$filterTag?'selected':'' ?>><?= htmlspecialchars($t['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-12 col-md-3">
                  <div class="form-label">备注包含</div>
                  <input type="text" name="remark" class="form-control" value="<?= htmlspecialchars($filterRemark) ?>" onchange="this.form.submit()" placeholder="输入关键词…">
                </div>

                <!-- 切换筛选不丢排序 -->
                <input type="hidden" name="sort" value="<?= htmlspecialchars($sortField) ?>">
                <input type="hidden" name="dir"  value="<?= htmlspecialchars($sortDir) ?>">
              </form>
            </div>
          </div>

          <!-- 添加记录 -->
          <div class="card card-md mb-4">
            <div class="card-header">
              <h3 class="card-title">添加记录</h3>
            </div>
            <div class="card-body">
              <form class="row g-3" method="post" action="daily_add_record.php">
                <div class="col-12 col-md-3">
                  <label class="form-label">渠道</label>
                  <select name="channel_id" class="form-select" required>
                    <?php foreach ($channels as $c): ?>
                      <option value="<?= (int)$c['id'] ?>" <?= ($suggestChannelId!==null && (int)$c['id']===$suggestChannelId)?'selected':'' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-12 col-md-3">
                  <label class="form-label">支付平台</label>
                  <select name="platform_id" class="form-select" required>
                    <?php foreach ($platforms as $p): ?>
                      <option value="<?= (int)$p['id'] ?>" <?= ($suggestPlatformId!==null && (int)$p['id']===$suggestPlatformId)?'selected':'' ?>>
                        <?= htmlspecialchars($p['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-12 col-md-3">
                  <label class="form-label">支付方式</label>
                  <select name="method_id" class="form-select" required>
                    <?php foreach ($methods as $m): ?>
                      <option value="<?= (int)$m['id'] ?>" <?= ($suggestMethodId!==null && (int)$m['id']===$suggestMethodId)?'selected':'' ?>>
                        <?= htmlspecialchars($m['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">金额（元）</label>
                  <input type="number" name="price" step="0.01" class="form-control" required>
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">备注</label>
                  <input type="text" name="remark" class="form-control" placeholder="可选">
                </div>

                <div class="col-6 col-md-3">
                  <label class="form-label">用途标签</label>
                  <select name="tag_id" class="form-select">
                    <option value="">无</option>
                    <?php foreach ($tags as $t): ?>
                      <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">日期</label>
                  <input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">添加记录</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                  <div class="w-100 my-1 d-block d-md-none"></div>
                  <a href="daily_channels.php" class="btn btn-secondary">管理渠道</a>
                  <a href="daily_platforms.php" class="btn btn-outline-secondary">管理平台</a>
                  <a href="daily_methods.php" class="btn btn-outline-secondary">管理方式</a>
                  <a href="daily_tags.php" class="btn btn-outline-secondary">管理标签</a>
                  <a href="import_daily.php" class="btn btn-outline-secondary">导入数据</a>
                </div>
              </form>
            </div>
          </div>

          <!-- 动态范围标题 -->
          <div class="mb-2">
            <h3 class="m-0">
              <?php
                if ($selectedYear==='all' && $selectedMonth==='all') {
                  echo "全部记录";
                } elseif ($selectedYear!=='all' && $selectedMonth==='all') {
                  echo "{$selectedYear} 年全部记录";
                } elseif ($selectedYear==='all' && $selectedMonth!=='all') {
                  echo "{$selectedMonth} 月所有年份记录";
                } else {
                  echo "{$selectedYear} 年 {$selectedMonth} 月记录";
                }
              ?>
            </h3>
          </div>

          <!-- 表格 -->
          <div class="card">
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-striped table-hover table-tight">
                  <thead>
                    <tr>
                      <th>
                        <a href="?<?= $baseLink ?>&sort=channel&dir=<?= $sortField==='channel'?$toggleDir:'asc' ?>">
                          渠道<?= $sortField==='channel' ? ' '.strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>
                        <a href="?<?= $baseLink ?>&sort=platform&dir=<?= $sortField==='platform'?$toggleDir:'asc' ?>">
                          平台<?= $sortField==='platform' ? ' '.strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>
                        <a href="?<?= $baseLink ?>&sort=method&dir=<?= $sortField==='method'?$toggleDir:'asc' ?>">
                          方式<?= $sortField==='method' ? ' '.strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th class="text-nowrap">
                        <a href="?<?= $baseLink ?>&sort=price&dir=<?= $sortField==='price'?$toggleDir:'asc' ?>">
                          金额<?= $sortField==='price' ? ' '.strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>
                        <a href="?<?= $baseLink ?>&sort=remark&dir=<?= $sortField==='remark'?$toggleDir:'asc' ?>">
                          备注<?= $sortField==='remark' ? ' '.strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>标签</th>
                      <th class="text-nowrap">
                        <a href="?<?= $baseLink ?>&sort=purchase_date&dir=<?= $sortField==='purchase_date'?$toggleDir:'asc' ?>">
                          日期<?= $sortField==='purchase_date' ? ' '.strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>操作</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                      $grouped = [];
                      foreach ($records as $r) {
                        $key = date('Y-m', strtotime($r['purchase_date']));
                        $grouped[$key][] = $r;
                      }

                      $palette = ['bg-azure-lt','bg-green-lt','bg-orange-lt','bg-cyan-lt','bg-pink-lt','bg-yellow-lt','bg-purple-lt','bg-red-lt','bg-blue-lt'];
                      $idx = 0;

                      foreach ($grouped as $month => $items):
                        $bg = $palette[$idx++ % count($palette)];
                        $monthText  = date('Y年n月', strtotime($month));
                        $monthTotal = array_sum(array_column($items, 'price'));
                        $monthCount = count($items);
                        $monthAvg   = $monthCount>0 ? number_format($monthTotal/$monthCount, 2) : '0.00';
                    ?>
                      <tr class="month-row <?= $bg ?>">
                        <td colspan="8">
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
                          <td><?= htmlspecialchars((string)$r['channel']) ?></td>
                          <td><?= htmlspecialchars((string)$r['platform']) ?></td>
                          <td><?= htmlspecialchars((string)$r['method']) ?></td>
                          <td><?= number_format((float)$r['price'], 2) ?></td>
                          <td><?= htmlspecialchars((string)$r['remark']) ?></td>
                          <td><?= htmlspecialchars((string)($r['tag'] ?? '')) ?></td>
                          <td>
                            <?= htmlspecialchars((string)$r['purchase_date']) ?>
                            <?php /* 调试时可显示添加时间： */ ?>
                            <?php /* <div class="text-secondary small">添加：<?= htmlspecialchars((string)$r['created_at']) ?></div> */ ?>
                          </td>
                          <td class="col-actions">
                            <div class="btn-list">
                              <a href="daily_edit_record.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-primary" title="编辑">✏️</a>
                              <a href="daily_delete_record.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-danger" title="删除" onclick="return confirm('确认删除此记录？')">🗑️</a>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endforeach; ?>

                    <?php if (count($records) === 0): ?>
                      <tr><td colspan="8" class="text-center text-secondary">暂无记录</td></tr>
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
          <div class="text-secondary"></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
