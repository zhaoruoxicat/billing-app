<?php
session_start();
require 'auth.php';
require 'db.php';
require_once 'lib/GoogleAuthenticator.php';

date_default_timezone_set('Asia/Shanghai');

$ga = new PHPGangsta_GoogleAuthenticator();

// 获取当前用户绑定的 secret
$userId = $_SESSION['user_id'] ?? 0;
$stmt = $pdo->prepare("SELECT ga_secret FROM users WHERE id = ?");
$stmt->execute([$userId]);
$secret = $stmt->fetchColumn();

if (!$secret) {
    die('您尚未绑定两步验证器');
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');

    if ($ga->verifyCode($secret, $code, 1)) {
        $message = '<div class="alert alert-success">验证码正确</div>';
    } else {
        $message = '<div class="alert alert-danger">验证码错误，请重试</div>';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>验证两步验证码</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 与其它页面一致的 Tabler UI -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .card { border-radius: 1rem; }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">两步验证</span>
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
              <h2 class="page-title">输入两步验证器验证码</h2>
              <div class="text-secondary">请输入手机验证器上的 6 位动态验证码完成验证。</div>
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

          <?php if ($message): ?>
            <?= $message ?>
          <?php endif; ?>

          <div class="card card-md">
            <div class="card-header">
              <h3 class="card-title">验证验证码</h3>
            </div>
            <div class="card-body">
              <form method="post" class="row g-3" autocomplete="off">
                <div class="col-12 col-md-4">
                  <label class="form-label">验证码</label>
                  <input
                    type="text"
                    name="code"
                    class="form-control"
                    required
                    pattern="\d{6}"
                    maxlength="6"
                    inputmode="numeric"
                    placeholder="6 位数字"
                  >
                  <div class="form-text">验证码每 30 秒更新一次，如失败请稍后重试。</div>
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">验证</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                </div>
              </form>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可添加帮助或安全提示 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
