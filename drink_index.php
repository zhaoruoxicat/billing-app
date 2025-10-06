<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

$currentYear = date('Y');
$currentMonth = date('m');
$selectedYear = $_GET['year'] ?? $currentYear;
$selectedMonth = $_GET['month'] ?? $currentMonth;

$allowedSortFields = ['brand', 'price', 'purchase_date'];
$sortField = in_array($_GET['sort'] ?? '', $allowedSortFields) ? $_GET['sort'] : 'purchase_date';
$sortDir = ($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc';

/** 排序规则：同一天按添加时间（created_at）倒序，越晚越靠上；其他排序并列时同样按时间优先 */
switch ($sortField) {
  case 'brand':
    // brand 为 SELECT 中的别名（b.name AS brand）
    $orderSql = "brand $sortDir, r.purchase_date DESC, r.created_at DESC, r.id DESC";
    break;
  case 'price':
    $orderSql = "r.price $sortDir, r.purchase_date DESC, r.created_at DESC, r.id DESC";
    break;
  case 'purchase_date':
  default:
    $orderSql = "r.purchase_date $sortDir, r.created_at DESC, r.id DESC";
    break;
}

$yearList = $pdo->query("SELECT DISTINCT YEAR(purchase_date) AS y FROM drink_records ORDER BY y DESC")->fetchAll(PDO::FETCH_COLUMN);
$monthList = range(1, 12);

$whereSQL = '';
$params = [];

if ($selectedYear !== 'all') {
    $whereSQL .= "YEAR(r.purchase_date) = ?";
    $params[] = (int)$selectedYear;
}
if ($selectedMonth !== 'all') {
    if ($whereSQL !== '') $whereSQL .= " AND ";
    $whereSQL .= "MONTH(r.purchase_date) = ?";
    $params[] = (int)$selectedMonth;
}
$whereClause = $whereSQL !== '' ? "WHERE $whereSQL" : '';

// —— 推荐品牌：最近10次记录中出现频率最高 —— //
$suggestBrandId = null;
$last10 = $pdo->query("
    SELECT brand_id
    FROM drink_records
    ORDER BY purchase_date DESC, id DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_COLUMN);

if ($last10) {
    $freq = [];
    foreach ($last10 as $bid) {
        $freq[$bid] = ($freq[$bid] ?? 0) + 1;
    }
    arsort($freq);
    $topCount = reset($freq);
    $candidates = array_keys(array_filter($freq, fn($c) => $c === $topCount));
    foreach ($last10 as $bid) {
        if (in_array($bid, $candidates, true)) {
            $suggestBrandId = (int)$bid;
            break;
        }
    }
}

// 取全部品牌用于下拉
$brands = $pdo->query("
    SELECT id, name
    FROM drink_brands
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>饮品消费记录</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- 使用本地 Tabler -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <!-- 如有自定义覆盖可继续引入 -->
  <link rel="stylesheet" href="theme.css">
  <style>
    /* 居中并限制桌面最大宽度，避免“铺满全屏” */
    .container-tight {
      max-width: 1100px;   /* 可按需微调：1000~1200 */
      margin: 0 auto;
    }

    /* 表格容器允许横向滚动（用于小屏“左右滑开”查看） */
    .table-responsive-wrapper {
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    /* 紧凑表格：由内容决定列宽，减少空隙 */
    .table-tight {
      table-layout: auto;     /* 关键：根据内容自适应列宽 */
      width: 100%;
      --tblr-table-cell-padding-y: .42rem;
      --tblr-table-cell-padding-x: .6rem;
    }

    /* 表头链接外观 */
    .table-tight th a {
      text-decoration: none;
      color: inherit;
    }
    .table-tight th a:hover { text-decoration: underline; }

    /* 月度分组行 */
    .month-row { font-weight: 600; }
    .table-tight .month-row td {
      padding-top: .36rem;
      padding-bottom: .36rem;
    }

    /* 操作列：按钮行不换行，按钮更紧凑 */
    .col-actions .btn-list {
      display: inline-flex;
      gap: .25rem;
      flex-wrap: nowrap;
      align-items: center;
    }
    .col-actions .btn {
      padding: .25rem .45rem;
      line-height: 1;
    }

    /* 如果仍使用旧类名，确保不强制nowrap */
    .table-auto-width {
      table-layout: auto !important;
      white-space: normal;
    }

    /* —— 宽屏（≥577px）策略：正常换行，阅读更舒适 —— */
    @media (min-width: 577px) {
      .table-tight th,
      .table-tight td {
        white-space: normal;   /* 允许换行，避免桌面横向空白 */
      }
    }

    /* —— 小屏（≤576px）策略：不换行，左右滑动查看 —— */
    @media (max-width: 576px) {
      .table-tight {
        font-size: 0.98rem;    /* 恢复略大的字号，避免“过于紧凑” */
        --tblr-table-cell-padding-y: .48rem;
        --tblr-table-cell-padding-x: .56rem;
      }
      .table-tight th,
      .table-tight td {
        white-space: nowrap;   /* 关键：每格单行，不要多行在一个单元格里 */
      }
      /* 分组行内信息同样不换行，保证一行展示，通过横向滚动查看 */
      .month-row .d-flex {
        flex-wrap: nowrap;
        gap: .5rem;
      }
      /* 小屏时让操作列尽量收窄，配合横向滑动 */
      .col-actions { width: 1%; }
    }

    /* =========================
       暗色模式：禁用表格条纹机制
       ========================= */
    html[data-bs-theme="dark"] .table,
    html[data-bs-theme="dark"] .table-striped,
    html[data-bs-theme="dark"] .card-table {
      --tblr-table-bg-type: none !important;          /* 直接关闭条纹机制 */
      --tblr-table-striped-bg: transparent !important;/* 兜底，条纹背景透明 */
    }

    /* 可选：暗色模式下悬停/边框微调，避免过亮 */
    html[data-bs-theme="dark"] .table-hover > tbody > tr:hover {
      --tblr-table-hover-bg: rgba(255,255,255,.06);
      --tblr-table-hover-color: inherit;
    }
    html[data-bs-theme="dark"] .table {
      --tblr-border-color: rgba(255,255,255,.12);
    }

    /* 暗色：月度分组行使用柔和背景，避免“发白” */
    html[data-bs-theme="dark"] .card-table .month-row {
      background-color: rgba(255,255,255,.06) !important;
      color: inherit;
    }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">饮品消费记录</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php include 'header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper">
      <!-- 页头：限制宽度 -->
      <div class="page-header">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">饮品消费记录</h2>
              <div class="text-secondary">
                管理饮品账单、快速添加与按年月筛选，支持品牌/价格/日期排序（同一天按添加时间倒序展示）。
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 内容：限制宽度 -->
      <div class="page-body">
        <div class="container-tight">

          <!-- 按时间筛选 -->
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
                      <option value="<?= $y ?>" <?= $y == $selectedYear ? 'selected' : '' ?>><?= $y ?> 年</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-3">
                  <div class="form-label">月份</div>
                  <select name="month" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?= $selectedMonth === 'all' ? 'selected' : '' ?>>全部月份</option>
                    <?php foreach ($monthList as $m): $mVal = str_pad($m, 2, '0', STR_PAD_LEFT); ?>
                      <option value="<?= $mVal ?>" <?= $mVal == $selectedMonth ? 'selected' : '' ?>><?= $m ?> 月</option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </form>
            </div>
          </div>

          <!-- 添加记录 -->
          <div class="card card-md mb-4">
            <div class="card-header">
              <h3 class="card-title">添加记录</h3>
            </div>
            <div class="card-body">
              <form class="row g-3" method="post" action="drink_add_record.php">
                <div class="col-12 col-md-4">
                  <label class="form-label">品牌</label>
                  <select class="form-select" name="brand_id" required>
                    <?php foreach ($brands as $b): ?>
                      <option value="<?= (int)$b['id'] ?>" <?= ($suggestBrandId !== null && (int)$b['id'] === $suggestBrandId) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($b['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-4">
                  <label class="form-label">价格（元）</label>
                  <input type="number" class="form-control" name="price" step="0.01" required>
                </div>
                <div class="col-6 col-md-4">
                  <label class="form-label">日期</label>
                  <input type="date" class="form-control" name="purchase_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">添加记录</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                  <div class="w-100 my-1 d-block d-md-none"></div>
                  <a href="drink_brands.php" class="btn btn-secondary">管理品牌</a>
                  <a href="import_drink.php" class="btn btn-outline-secondary">导入数据</a>
                </div>
              </form>
            </div>
          </div>

          <!-- 动态范围标题 -->
          <div class="mb-2">
            <h3 class="m-0">
              <?php
                if ($selectedYear === 'all' && $selectedMonth === 'all') echo "全部记录";
                elseif ($selectedYear !== 'all' && $selectedMonth === 'all') echo "{$selectedYear} 年全部记录";
                elseif ($selectedYear === 'all' && $selectedMonth !== 'all') echo "{$selectedMonth} 月所有年份记录";
                else echo "{$selectedYear} 年 {$selectedMonth} 月记录";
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
                        $baseLink = "year=$selectedYear&month=$selectedMonth";
                      ?>
                      <th>
                        <a href="?<?= "$baseLink&sort=brand&dir=$toggleDir" ?>">
                          品牌<?= $sortField === 'brand' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>
                        <a href="?<?= "$baseLink&sort=price&dir=$toggleDir" ?>">
                          价格<?= $sortField === 'price' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>
                        <a href="?<?= "$baseLink&sort=purchase_date&dir=$toggleDir" ?>">
                          日期<?= $sortField === 'purchase_date' ? " " . strtoupper($sortDir) : '' ?>
                        </a>
                      </th>
                      <th>操作</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $stmt = $pdo->prepare("
                      SELECT r.id, r.price, r.purchase_date, r.created_at, b.name AS brand
                      FROM drink_records r
                      JOIN drink_brands b ON r.brand_id = b.id
                      $whereClause
                      ORDER BY $orderSql
                    ");
                    $stmt->execute($params);
                    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    $grouped = [];
                    foreach ($records as $r) {
                        $key = date('Y-m', strtotime($r['purchase_date']));
                        $grouped[$key][] = $r;
                    }

                    $palette = ['bg-azure-lt','bg-green-lt','bg-orange-lt','bg-cyan-lt','bg-pink-lt','bg-yellow-lt','bg-purple-lt','bg-red-lt','bg-blue-lt'];
                    $index = 0;

                    foreach ($grouped as $month => $items):
                      $bg = $palette[$index++ % count($palette)];
                      $monthText = date('Y年n月', strtotime($month));
                      $monthTotal = array_sum(array_column($items, 'price'));
                      $monthCount = count($items);
                      $monthAvg = $monthCount > 0 ? number_format($monthTotal / $monthCount, 2) : '0.00';
                    ?>
                    <tr class="month-row <?= $bg ?>">
                      <td colspan="4">
                        <div class="d-flex align-items-center gap-3">
                          <span><?= htmlspecialchars($monthText) ?></span>
                          <span>合计：<strong><?= number_format($monthTotal, 2) ?></strong>元</span>
                          <span>均价：<strong><?= $monthAvg ?></strong>元</span>
                          <span>单数：<strong><?= $monthCount ?></strong>单</span>
                        </div>
                      </td>
                    </tr>
                    <?php foreach ($items as $r): ?>
                      <tr>
                        <td><?= htmlspecialchars($r['brand']) ?></td>
                        <td><?= number_format($r['price'], 2) ?></td>
                        <td>
                          <?= htmlspecialchars($r['purchase_date']) ?>
                          <?php /* 如需调试可显示添加时间： */ ?>
                          <?php /* <div class="text-secondary small">添加：<?= htmlspecialchars($r['created_at']) ?></div> */ ?>
                        </td>
                        <td class="col-actions">
                          <div class="btn-list">
                            <a href="drink_edit_record.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-primary" title="编辑">✏️</a>
                            <a href="drink_delete_record.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-danger" title="删除" onclick="return confirm('确认删除此记录？')">🗑️</a>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php endforeach; ?>

                    <?php if (count($records) === 0): ?>
                      <tr>
                        <td colspan="4" class="text-center text-secondary">暂无记录</td>
                      </tr>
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
          <div class="text-secondary">
            <!-- 可按需补充页脚信息 -->
          </div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
