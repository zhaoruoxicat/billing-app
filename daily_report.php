<?php
// ----------------------------------------------------
// 消费日报（独立页面）：饮品 / 外卖 / 日常 每笔明细
// 默认显示当天，顶部日期筛选
// 依赖：db.php、auth.php、header_user.php、/style/tabler.min.css、theme.css
// ----------------------------------------------------
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
date_default_timezone_set('Asia/Shanghai');

// ---- 读取日期（默认今日） ----
$today   = date('Y-m-d');
$reqDate = $_GET['date'] ?? $today;
// 兜底校验：仅允许 YYYY-MM-DD 格式
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate)) {
  $reqDate = $today;
}
$dayStart = $reqDate . ' 00:00:00';
$dayEnd   = $reqDate . ' 23:59:59';

// ---- 公用函数 ----
function fmoney($n) { return number_format((float)$n, 2); }

// ---- 饮品明细（按时间升序） ----
// 表结构：drink_records(purchase_date, brand_id, price, ...)，无 remark
$drinkStmt = $pdo->prepare("
  SELECT r.purchase_date, b.name AS brand, r.price
  FROM drink_records r
  LEFT JOIN drink_brands b ON r.brand_id = b.id
  WHERE r.purchase_date BETWEEN ? AND ?
  ORDER BY r.purchase_date ASC, r.id ASC
");
$drinkStmt->execute([$dayStart, $dayEnd]);
$drinkRows  = $drinkStmt->fetchAll(PDO::FETCH_ASSOC);
$drinkCount = count($drinkRows);
$drinkTotal = array_sum(array_map(fn($x)=>(float)$x['price'], $drinkRows));

// ---- 外卖明细 ----
// 表结构：takeout_records(purchase_date, shop_id, price, ...)，无 remark
$takeoutStmt = $pdo->prepare("
  SELECT r.purchase_date, s.name AS shop, r.price
  FROM takeout_records r
  LEFT JOIN takeout_shops s ON r.shop_id = s.id
  WHERE r.purchase_date BETWEEN ? AND ?
  ORDER BY r.purchase_date ASC, r.id ASC
");
$takeoutStmt->execute([$dayStart, $dayEnd]);
$takeoutRows  = $takeoutStmt->fetchAll(PDO::FETCH_ASSOC);
$takeoutCount = count($takeoutRows);
$takeoutTotal = array_sum(array_map(fn($x)=>(float)$x['price'], $takeoutRows));

// ---- 日常明细 ----
// 表结构：daily_records(purchase_date, channel_id, platform_id, method_id, remark, price, ...)
$dailyStmt = $pdo->prepare("
  SELECT r.purchase_date,
         c.name AS channel,
         p.name AS platform,
         m.name AS method,
         r.remark,
         r.price
  FROM daily_records r
  LEFT JOIN daily_channels  c ON r.channel_id  = c.id
  LEFT JOIN daily_platforms p ON r.platform_id = p.id
  LEFT JOIN daily_methods   m ON r.method_id   = m.id
  WHERE r.purchase_date BETWEEN ? AND ?
  ORDER BY r.purchase_date ASC, r.id ASC
");
$dailyStmt->execute([$dayStart, $dayEnd]);
$dailyRows  = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);
$dailyCount = count($dailyRows);
$dailyTotal = array_sum(array_map(fn($x)=>(float)$x['price'], $dailyRows));

// ---- 总计 ----
$grandCount = $drinkCount + $takeoutCount + $dailyCount;
$grandTotal = $drinkTotal + $takeoutTotal + $dailyTotal;
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($reqDate) ?> 消费日报</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- 与项目一致的样式 -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .table-tight { table-layout: auto; width: 100%; }
    .table-responsive-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .summary-badge { font-weight: 600; }
    .card { border-radius: 1rem; }
    @media (max-width: 576px){
      .table-tight th, .table-tight td { white-space: nowrap; }
    }
    /* 打印：仅打印报告主体 */
    @media print {
      body * { visibility: hidden !important; }
      #report-container, #report-container * { visibility: visible !important; }
      #report-container {
        position: absolute !important; left: 0; top: 0; width: 100% !important;
        padding: 0 !important; margin: 0 !important;
      }
      .card { border: none !important; box-shadow: none !important; }
      body, table, th, td { font-size: 10px !important; }
    }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航 -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text"><?= htmlspecialchars($reqDate) ?> 消费日报</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php include 'header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper" id="report-container">
      <!-- 页头：日期选择 + 打印 -->
      <div class="page-header d-print-none">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">消费日报</h2>
              <div class="text-secondary">默认显示当天，可选择任意日期查看每笔明细，支持打印。</div>
            </div>
            <div class="col-auto">
              <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                <button onclick="window.print()" class="btn btn-primary">打印</button>
              </div>
            </div>
          </div>

          <div class="row g-2 align-items-end mt-2">
            <div class="col">
              <form method="get" class="row g-2">
                <div class="col-auto">
                  <label class="form-label">日期</label>
                  <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($reqDate) ?>" onchange="this.form.submit()">
                </div>
                <div class="col-auto">
                  <div class="form-text">
                    时间范围：<?= htmlspecialchars($dayStart) ?> ～ <?= htmlspecialchars($dayEnd) ?>
                  </div>
                </div>
              </form>
            </div>
            <div class="col-auto">
              <span class="badge bg-blue-lt summary-badge">
                总计 <?= (int)$grandCount ?> 笔 / ￥<?= fmoney($grandTotal) ?>
              </span>
            </div>
          </div>
        </div>
      </div>

      <!-- 报告主体 -->
      <div class="page-body">
        <div class="container-tight">

          <!-- 饮品 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">🍹 饮品（<?= (int)$drinkCount ?> 笔 / ￥<?= fmoney($drinkTotal) ?>）</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr>
                      <th style="min-width:130px;">时间</th>
                      <th>品牌</th>
                      <th class="text-end" style="min-width:100px;">金额</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($drinkRows as $r): ?>
                      <tr>
                        <td><?= htmlspecialchars($r['purchase_date']) ?></td>
                        <td><?= htmlspecialchars($r['brand'] ?? '') ?></td>
                        <td class="text-end">￥<?= fmoney($r['price']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$drinkRows): ?>
                      <tr><td colspan="3" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                  <?php if ($drinkRows): ?>
                    <tfoot>
                      <tr>
                        <th>小计</th>
                        <th></th>
                        <th class="text-end">￥<?= fmoney($drinkTotal) ?></th>
                      </tr>
                    </tfoot>
                  <?php endif; ?>
                </table>
              </div>
            </div>
          </div>

          <!-- 外卖 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">🍱 外卖（<?= (int)$takeoutCount ?> 笔 / ￥<?= fmoney($takeoutTotal) ?>）</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr>
                      <th style="min-width:130px;">时间</th>
                      <th>店铺</th>
                      <th class="text-end" style="min-width:100px;">金额</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($takeoutRows as $r): ?>
                      <tr>
                        <td><?= htmlspecialchars($r['purchase_date']) ?></td>
                        <td><?= htmlspecialchars($r['shop'] ?? '') ?></td>
                        <td class="text-end">￥<?= fmoney($r['price']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$takeoutRows): ?>
                      <tr><td colspan="3" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                  <?php if ($takeoutRows): ?>
                    <tfoot>
                      <tr>
                        <th>小计</th>
                        <th></th>
                        <th class="text-end">￥<?= fmoney($takeoutTotal) ?></th>
                      </tr>
                    </tfoot>
                  <?php endif; ?>
                </table>
              </div>
            </div>
          </div>

          <!-- 日常 -->
          <div class="card card-md">
            <div class="card-header">
              <h3 class="card-title">📋 日常（<?= (int)$dailyCount ?> 笔 / ￥<?= fmoney($dailyTotal) ?>）</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr>
                      <th style="min-width:130px;">时间</th>
                      <th>渠道</th>
                      <th>平台</th>
                      <th>方式</th>
                      <th>备注</th>
                      <th class="text-end" style="min-width:100px;">金额</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($dailyRows as $r): ?>
                      <tr>
                        <td><?= htmlspecialchars($r['purchase_date']) ?></td>
                        <td><?= htmlspecialchars($r['channel'] ?? '') ?></td>
                        <td><?= htmlspecialchars($r['platform'] ?? '') ?></td>
                        <td><?= htmlspecialchars($r['method'] ?? '') ?></td>
                        <td><?= htmlspecialchars($r['remark'] ?? '') ?></td>
                        <td class="text-end">￥<?= fmoney($r['price']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$dailyRows): ?>
                      <tr><td colspan="6" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                  <?php if ($dailyRows): ?>
                    <tfoot>
                      <tr>
                        <th>小计</th>
                        <th colspan="4"></th>
                        <th class="text-end">￥<?= fmoney($dailyTotal) ?></th>
                      </tr>
                    </tfoot>
                  <?php endif; ?>
                </table>
              </div>
            </div>
          </div>

          <!-- 总结卡片 -->
          <div class="card card-md mt-3">
            <div class="card-body">
              <strong>合计：</strong>
              <?= (int)$grandCount ?> 笔，
              ￥<?= fmoney($grandTotal) ?>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <!-- 交互脚本 -->
  <script src="/style/tabler.min.js"></script>
</body>
</html>
