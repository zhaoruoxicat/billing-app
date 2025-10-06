<?php
session_save_path(sys_get_temp_dir());
session_start();

require 'db.php';
require 'log_visitor.php';
require_once 'lib/GoogleAuthenticator.php';

$error = '';
$ga = new PHPGangsta_GoogleAuthenticator();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $gaCode = trim($_POST['ga_code'] ?? '');
    $clientTime = $_POST['client_time'] ?? '';
    $now = date('Y-m-d H:i:s'); // fallback 服务器时间

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $gaSecret = $user['ga_secret'] ?? '';
        $deviceToken = $_COOKIE['device_token'] ?? '';
        $trusted = false;

        // 判断当前设备是否受信
        if ($deviceToken) {
            $stmt = $pdo->prepare("SELECT 1 FROM trusted_devices WHERE device_token = ? AND user_id = ? AND expires_at > NOW()");
            $stmt->execute([$deviceToken, $user['id']]);
            $trusted = (bool) $stmt->fetchColumn();
        }

        // 需要验证码时进行两步验证
        if ($gaSecret && !$trusted) {
            if (!$gaCode) {
                $error = '请输入验证码';
            } elseif (!$ga->verifyCode($gaSecret, $gaCode, 1)) {
                $error = '验证码错误';
            }
        }

        // 登录成功
        if (!$error) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];

            // 多设备自动登录：写入 user_tokens 表
            $token = bin2hex(random_bytes(32));
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            $stmt = $pdo->prepare("INSERT INTO user_tokens (user_id, token, user_agent, ip_address) VALUES (?, ?, ?, ?)");
            $stmt->execute([$user['id'], $token, $ua, $ip]);
            setcookie('remember_token', $token, time() + 86400 * 30, '/');

            // 记录受信设备
            if (!$trusted) {
                $deviceToken = bin2hex(random_bytes(32));
                $created = $clientTime ?: $now;
                $stmt = $pdo->prepare("INSERT INTO trusted_devices 
                    (user_id, device_token, created_at, expires_at) 
                    VALUES (?, ?, ?, DATE_ADD(?, INTERVAL 90 DAY))");
                $stmt->execute([$user['id'], $deviceToken, $created, $created]);
                setcookie('device_token', $deviceToken, time() + 86400 * 90, '/');
            }

            header("Location: index.php");
            exit;
        }
    } else {
        $error = '账号或密码错误';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>登录</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      background-color: #f8f9fa;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .login-card {
      max-width: 400px;
      width: 100%;
      padding: 2rem;
      background: #fff;
      border-radius: 10px;
      box-shadow: 0 0 10px rgba(0,0,0,0.05);
    }
    @media (prefers-color-scheme: dark) {
      body {
        background-color: #121212;
        color: #fff;
      }
      .login-card {
        background-color: #1e1e1e;
        color: #fff;
      }
      .form-control {
        background-color: #2a2a2a;
        color: #fff;
        border-color: #444;
      }
    }
  </style>
</head>
<body>
  <div class="login-card">
    <h4 class="text-center mb-4">用户登录</h4>
    <?php if (!empty($error)): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post">
      <div class="mb-3">
        <label class="form-label">账号</label>
        <input type="text" name="username" class="form-control" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label">密码</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <div class="mb-3">
        <label class="form-label">验证码</label>
        <input type="text" name="ga_code" class="form-control" placeholder="若设置了两步验证，请输入">
      </div>
      <input type="hidden" name="client_time" id="client_time">
      <script>
        document.getElementById('client_time').value = new Date().toISOString().slice(0, 19).replace('T', ' ');
      </script>
      <button class="btn btn-primary w-100">登录</button>
    </form>
  </div>
</body>
</html>
