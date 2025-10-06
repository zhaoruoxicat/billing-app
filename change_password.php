<?php
session_start();
require 'db.php';
require 'auth.php';
require 'lib/GoogleAuthenticator.php';



date_default_timezone_set('Asia/Shanghai');

$message = '';

// 根据 user_id 取当前用户名（避免直接依赖 session username）
$userId = $_SESSION['user_id'] ?? 0;
$stmt = $pdo->prepare("SELECT username, ga_secret FROM users WHERE id = ?");
$stmt->execute([$userId]);
$userRow = $stmt->fetch(PDO::FETCH_ASSOC);
$currentUsername = $userRow['username'] ?? '';
$currentGaSecret = $userRow['ga_secret'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newUsername      = trim($_POST['new_username'] ?? '');
    $oldPassword      = $_POST['old_password'] ?? '';
    $newPassword      = $_POST['new_password'] ?? '';
    $confirmPassword  = $_POST['confirm_password'] ?? '';
    $otpCode          = trim($_POST['otp_code'] ?? '');

    // 使用当前用户名读取完整用户信息
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$currentUsername]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($oldPassword, $user['password_hash'])) {
        $message = '原密码不正确';
    } elseif ($newPassword !== '' && $newPassword !== $confirmPassword) {
        $message = '两次新密码不一致';
    } elseif (!empty($user['ga_secret'])) {
        // 启用两步验证则校验验证码（容差2步）
        $ga = new PHPGangsta_GoogleAuthenticator();
        $check = $ga->verifyCode($user['ga_secret'], $otpCode, 2);
        if (!$check) {
            $message = '验证码错误';
        }
    }

    if ($message === '') {
        $updates = [];
        $params  = [];

        if ($newUsername !== '' && $newUsername !== $currentUsername) {
            $updates[] = "username = ?";
            $params[]  = $newUsername;
        }
        if ($newPassword !== '') {
            $updates[] = "password_hash = ?";
            $params[]  = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        if ($updates) {
            $params[] = $currentUsername;
            $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE username = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            // 如果改了用户名，刷新 session 中的 username（可留作兼容）
            if ($newUsername !== '' && $newUsername !== $currentUsername) {
                $_SESSION['username'] = $newUsername;
                $currentUsername = $newUsername;
            }

            $message = '修改成功';
        } else {
            $message = '没有修改任何内容';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>修改用户名与密码</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 统一使用本地 Tabler，与其它页面保持一致 -->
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
          <span class="navbar-brand-text">账户设置</span>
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
              <h2 class="page-title">修改用户名与密码</h2>
              <div class="text-secondary">
                当前账号：<span class="fw-semibold"><?= htmlspecialchars($currentUsername) ?></span>
                <?= $currentGaSecret ? '（已开启两步验证）' : '' ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 内容 -->
      <div class="page-body">
        <div class="container-tight">
          <?php if ($message): ?>
            <div class="alert alert-info"><?= htmlspecialchars($message) ?></div>
          <?php endif; ?>

          <div class="card card-md">
            <div class="card-header">
              <h3 class="card-title">账户信息</h3>
            </div>
            <div class="card-body">
              <form method="post" class="row g-3">
                <div class="col-12 col-md-6">
                  <label class="form-label">新用户名（留空则不修改）</label>
                  <input type="text" name="new_username" class="form-control" placeholder="当前：<?= htmlspecialchars($currentUsername) ?>">
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">当前密码（必填）</label>
                  <input type="password" name="old_password" class="form-control" required>
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">新密码（可选）</label>
                  <input type="password" name="new_password" class="form-control" placeholder="留空则不修改密码">
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">确认新密码</label>
                  <input type="password" name="confirm_password" class="form-control" placeholder="与新密码一致">
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">两步验证码（如启用）</label>
                  <input type="text" name="otp_code" class="form-control" placeholder="<?= $currentGaSecret ? '请输入动态验证码' : '未启用两步验证，无需填写' ?>">
                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">提交修改</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                </div>
              </form>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可补充说明 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
