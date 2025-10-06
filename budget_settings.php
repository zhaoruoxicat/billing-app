<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

// 读取当前预算
$stmt = $pdo->prepare("SELECT total_budget, drink_budget, takeout_budget, daily_budget, updated_at FROM budgets WHERE id = 1");
$stmt->execute();
$current = $stmt->fetch(PDO::FETCH_ASSOC);

$drink = (float)($current['drink_budget'] ?? 0);
$takeout = (float)($current['takeout_budget'] ?? 0);
$daily = (float)($current['daily_budget'] ?? 0);
$total = (float)($current['total_budget'] ?? ($drink + $takeout + $daily));
$updatedAt = $current['updated_at'] ?? null;

$alert = null;     // 成功/错误提示
$alertType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 获取并规范化输入
    $drink   = isset($_POST['drink_budget'])   ? max(0, round((float)$_POST['drink_budget'],   2)) : 0.00;
    $takeout = isset($_POST['takeout_budget']) ? max(0, round((float)$_POST['takeout_budget'], 2)) : 0.00;
    $daily   = isset($_POST['daily_budget'])   ? max(0, round((float)$_POST['daily_budget'],   2)) : 0.00;

    // 后端统一以三项之和为准，覆盖 total
    $sumCat = round($drink + $takeout + $daily, 2);
    $total  = $sumCat;

    try {
        // 单行表：id 固定为 1
        $stmt = $pdo->prepare("
            INSERT INTO budgets (id, total_budget, drink_budget, takeout_budget, daily_budget)
            VALUES (1, :total, :drink, :takeout, :daily)
            ON DUPLICATE KEY UPDATE
              total_budget = VALUES(total_budget),
              drink_budget = VALUES(drink_budget),
              takeout_budget = VALUES(takeout_budget),
              daily_budget  = VALUES(daily_budget)
        ");
        $stmt->execute([
            ':total'   => $total,
            ':drink'   => $drink,
            ':takeout' => $takeout,
            ':daily'   => $daily,
        ]);

        // 重新读取更新时间
        $stmt2 = $pdo->prepare("SELECT updated_at FROM budgets WHERE id = 1");
        $stmt2->execute();
        $updatedAt = $stmt2->fetchColumn();

        $alert = "保存成功！合计预算已按各类目之和自动校正为 ￥" . number_format($total, 2);
        $alertType = 'success';
    } catch (Throwable $e) {
        $alert = "保存失败：" . htmlspecialchars($e->getMessage());
        $alertType = 'danger';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>消费预算设置</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- 与其它页面一致：使用本地 Tabler -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }

    /* 数字等宽，便于金额对齐 */
    .mono {
      font-variant-numeric: tabular-nums;
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    }

    /* 小屏下单列；中大屏两列排布 */
    @media (min-width: 768px) {
      .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    }
    @media (max-width: 767.98px) {
      .grid-2 { display: grid; grid-template-columns: 1fr; gap: 12px; }
    }

    /* 暗色模式：Tabler 默认已处理，无需强制改 text-muted 颜色 */
    html[data-bs-theme="dark"] .form-text { color: rgba(255,255,255,.6); }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">消费预算设置</span>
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
              <h2 class="page-title">消费预算设置</h2>
              <div class="text-secondary">
                设置饮品/外卖/日常三类预算，合计预算自动等于三项之和。
              </div>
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

          <?php if ($alert): ?>
            <div class="alert alert-<?= $alertType ?>"><?= $alert ?></div>
          <?php endif; ?>

          <!-- 说明卡片 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">说明</h3>
            </div>
            <div class="card-body">
              <p class="mb-2">
                预算为<strong>当前全局生效</strong>（默认按月使用）。“合计预算”始终等于三类目预算之和，并在保存时自动校正。
              </p>
              <?php if ($updatedAt): ?>
                <p class="mb-0">最近更新：<?= htmlspecialchars($updatedAt) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <!-- 设置表单卡片 -->
          <form method="post" class="card card-md">
            <div class="card-header">
              <h3 class="card-title">设置预算</h3>
            </div>
            <div class="card-body">
              <div class="grid-2">
                <div>
                  <label class="form-label">饮品预算（元）</label>
                  <input type="number" name="drink_budget" class="form-control mono" step="0.01" min="0"
                         value="<?= htmlspecialchars(number_format($drink, 2, '.', '')) ?>" oninput="autoSum()">
                </div>
                <div>
                  <label class="form-label">外卖预算（元）</label>
                  <input type="number" name="takeout_budget" class="form-control mono" step="0.01" min="0"
                         value="<?= htmlspecialchars(number_format($takeout, 2, '.', '')) ?>" oninput="autoSum()">
                </div>
                <div>
                  <label class="form-label">日常消费预算（元）</label>
                  <input type="number" name="daily_budget" class="form-control mono" step="0.01" min="0"
                         value="<?= htmlspecialchars(number_format($daily, 2, '.', '')) ?>" oninput="autoSum()">
                </div>
                <div>
                  <label class="form-label">合计预算（元）</label>
                  <input type="number" id="total_budget" class="form-control mono" step="0.01" min="0"
                         value="<?= htmlspecialchars(number_format($total, 2, '.', '')) ?>" readonly>
                  <div class="form-text">自动计算：饮品 + 外卖 + 日常消费</div>
                </div>
              </div>
            </div>
            <div class="card-footer d-flex justify-content-end">
              <button class="btn btn-primary">保存设置</button>
            </div>
          </form>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可选：页脚信息 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
  <script>
    function toNum(v){ return isNaN(parseFloat(v)) ? 0 : parseFloat(v); }
    function autoSum(){
      const drink   = toNum(document.querySelector('input[name="drink_budget"]').value);
      const takeout = toNum(document.querySelector('input[name="takeout_budget"]').value);
      const daily   = toNum(document.querySelector('input[name="daily_budget"]').value);
      const total   = (drink + takeout + daily).toFixed(2);
      document.getElementById('total_budget').value = total;
    }
  </script>
</body>
</html>
