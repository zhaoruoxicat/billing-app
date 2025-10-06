<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

/** 获取参数并规范化 */
$start   = $_GET['start'] ?? date('Y-m-01');
$end     = $_GET['end']   ?? date('Y-m-d');
$sources = $_GET['source'] ?? ['drink', 'takeout', 'daily'];
if (!is_array($sources)) $sources = [$sources];
$sources = array_values(array_intersect($sources, ['drink','takeout','daily']));
if (!$sources) $sources = ['drink','takeout','daily'];

/** 定义数据表 */
$sourceMap = [
  'drink'  => ['table' => 'drink_records',  'column' => 'price'],
  'takeout'=> ['table' => 'takeout_records','column' => 'price'],
  'daily'  => ['table' => 'daily_records',  'column' => 'price'],
];

/** 收集所有价格首位数字 */
$prices = [];
foreach ($sources as $src) {
  if (!isset($sourceMap[$src])) continue;
  $table = $sourceMap[$src]['table'];
  $col   = $sourceMap[$src]['column'];

  $stmt = $pdo->prepare("SELECT $col FROM $table WHERE purchase_date BETWEEN ? AND ?");
  $stmt->execute([$start, $end]);
  $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

  foreach ($rows as $val) {
    // 绝对值，去除前导 0 和小数点，找到首个非 0 的数字
    $val = ltrim((string)abs($val), '0.');
    if (preg_match('/^[1-9]/', $val, $m)) {
      $prices[] = $m[0];
    }
  }
}

/** 计算实际频率 */
$total = count($prices);
$actualFreq = array_count_values($prices);
for ($i = 1; $i <= 9; $i++) {
  $actualFreq[$i] = isset($actualFreq[$i]) ? $actualFreq[$i] / ($total ?: 1) : 0;
}

/** 本福特标准分布 */
$benford = [];
for ($d = 1; $d <= 9; $d++) {
  $benford[$d] = log10(1 + 1/$d);
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>本福特定律分析</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 与其它页面一致：本地 Tabler -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">

  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .table-tight { table-layout: auto; width: 100%; }
    @media (max-width: 576px){
      .table-tight th, .table-tight td { white-space: nowrap; }
    }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（右侧用户操作） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">消费数据本福特定律分析</span>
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
              <h2 class="page-title">本福特定律分析</h2>
              <div class="text-secondary">检查金额首位数字分布是否接近本福特分布。</div>
            </div>
            <div class="col-auto">
              <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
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
              <h3 class="card-title">筛选条件</h3>
            </div>
            <div class="card-body">
              <form method="get" class="row g-3">
                <div class="col-6 col-md-3">
                  <label class="form-label">开始日期</label>
                  <input type="date" name="start" class="form-control" value="<?= htmlspecialchars($start) ?>">
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">结束日期</label>
                  <input type="date" name="end" class="form-control" value="<?= htmlspecialchars($end) ?>">
                </div>
                <div class="col-12 col-md-3">
                  <label class="form-label">消费类型</label>
                  <?php foreach (['drink'=>'饮品','takeout'=>'外卖','daily'=>'日常'] as $val=>$label): ?>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="source[]" value="<?= $val ?>"
                             id="src_<?= $val ?>" <?= in_array($val, $sources, true) ? 'checked' : '' ?>>
                      <label class="form-check-label" for="src_<?= $val ?>"><?= $label ?></label>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="col-12 col-md-3 d-flex align-items-end gap-2">
                  <button class="btn btn-primary w-100">分析</button>
                </div>

                <!-- 如需“切换即提交”，可取消注释： -->
                <!-- <script>document.currentScript.parentElement.querySelectorAll('input').forEach(el=>el.addEventListener('change',()=>el.form.submit()));</script> -->
              </form>
            </div>
          </div>

          <!-- 结果卡片 -->
          <div class="card">
            <div class="card-body">
              <?php if ($total > 0): ?>
                <div class="mb-2 text-secondary">样本数：<?= (int)$total ?></div>
                <div class="table-responsive">
                  <table class="table table-vcenter card-table table-tight">
                    <thead>
                      <tr>
                        <th>首位数字</th>
                        <th>本福特标准值 (%)</th>
                        <th>实际值 (%)</th>
                        <th>偏差 (%)</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php for ($i = 1; $i <= 9; $i++): ?>
                        <tr>
                          <td><?= $i ?></td>
                          <td><?= number_format($benford[$i] * 100, 1) ?></td>
                          <td><?= number_format($actualFreq[$i] * 100, 1) ?></td>
                          <td><?= number_format(($actualFreq[$i] - $benford[$i]) * 100, 1) ?></td>
                        </tr>
                      <?php endfor; ?>
                    </tbody>
                  </table>
                </div>
              <?php else: ?>
                <div class="alert alert-info mb-0">当前筛选范围内没有有效的消费记录。</div>
              <?php endif; ?>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可选页脚 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <!-- 确保 header 交互可用 -->
  <script src="/style/tabler.min.js"></script>
</body>
</html>
