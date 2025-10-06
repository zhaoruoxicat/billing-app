<?php
declare(strict_types=1);
session_start();
require 'auth.php';          // 保留：用于确保已登录
require 'db.php';
require_once 'lib/GoogleAuthenticator.php';

date_default_timezone_set('Asia/Shanghai');
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
function check_csrf($t){ if(!hash_equals($_SESSION['csrf'],$t??'')){ http_response_code(400); die('CSRF 校验失败'); } }

$ga = new PHPGangsta_GoogleAuthenticator();
$userId = (int)($_SESSION['user_id'] ?? 0);

// 取当前用户的 TOTP 密钥与用户名（用于二维码账户名显示）
$stmt = $pdo->prepare("SELECT username, ga_secret FROM users WHERE id = ?");
$stmt->execute([$userId]);
[$username, $currentSecret] = $stmt->fetch(PDO::FETCH_NUM) ?: [null, null];

$ok = null; $err = null;

// 提交处理：同页完成，不重定向
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf($_POST['csrf'] ?? '');
  $act = $_POST['act'] ?? '';

  // 未设置且点击生成，则生成新的 secret（同页渲染）
  if ($act === 'generate' && !$currentSecret) {
    try {
      $newSecret = $ga->createSecret();
      $stmt = $pdo->prepare("UPDATE users SET ga_secret = ? WHERE id = ?");
      $stmt->execute([$newSecret, $userId]);
      $currentSecret = $newSecret; // 立即在本次渲染中可见
      $ok = '已生成密钥，请用手机验证器扫码，并输入 6 位验证码完成绑定。';
    } catch (Throwable $e) {
      $err = '生成失败：'.htmlspecialchars($e->getMessage(),ENT_QUOTES);
    }
  }

  // 已生成密钥，校验 6 位验证码
  if ($act === 'verify' && $currentSecret) {
    $code = trim($_POST['code'] ?? '');
    if (!preg_match('/^\d{6}$/', $code)) {
      $err = '请输入 6 位数字验证码。';
    } else {
      $window = 1; // 容忍 ±30s
      if ($ga->verifyCode($currentSecret, $code, $window)) {
        $ok = '两步验证绑定成功！';
        // 如有需要，可在这里设置 ga_enabled=1（若你新增了该字段）
        // $pdo->prepare("UPDATE users SET ga_enabled=1 WHERE id=?")->execute([$userId]);
      } else {
        $err = '验证码不正确，请确认手机时间已自动校准后再试。';
      }
    }
  }
}

// 展示信息
$secret = $currentSecret ?: '';
$appIssuer = '我的记账系统';
$account   = $username ? ($appIssuer . ':' . $username) : $appIssuer;
$qrCodeUrl = $secret ? $ga->getQRCodeGoogleUrl($account, $secret, $appIssuer) : '';
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>绑定两步验证器</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .card { border-radius: 1rem; }
    .qr-wrap { display:flex; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
    .qr-wrap img { border: 1px solid var(--tblr-border-color); border-radius:.5rem; }
    code.secret { user-select: all; }
  </style>
</head>
<body>
  <div class="page">
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">两步验证绑定</span>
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
              <h2 class="page-title">绑定两步验证器</h2>
              <div class="text-secondary">启用 TOTP 动态口令，提高账户安全性。</div>
            </div>
            <div class="col-auto">
              <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
            </div>
          </div>
        </div>
      </div>

      <div class="page-body">
        <div class="container-tight">
          <div class="card card-md">
            <div class="card-header">
              <h3 class="card-title">两步验证状态</h3>
            </div>
            <div class="card-body">
              <?php if ($ok): ?><div class="alert alert-success"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
              <?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

              <?php if (!$secret): ?>
                <p class="mb-1">当前尚未绑定两步验证。</p>
                <div class="text-secondary mb-3">点击下方按钮生成密钥与二维码，然后用手机验证器（Google Authenticator、Authy、iOS 密钥等）扫描。</div>
                <form method="post" class="d-flex gap-2">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                  <input type="hidden" name="act" value="generate">
                  <button class="btn btn-primary" type="submit">生成二维码</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                </form>

              <?php else: ?>
                <div class="alert alert-info">已生成密钥。扫码或手动输入密钥后，输入 6 位验证码完成绑定。</div>

                <?php if ($qrCodeUrl): ?>
                  <div class="qr-wrap mb-3">
                    <img src="<?= htmlspecialchars($qrCodeUrl) ?>" alt="TOTP 二维码" width="180" height="180">
                    <div class="text-secondary">
                      账户：<code><?= htmlspecialchars($account) ?></code><br>
                      密钥：<code class="secret"><?= htmlspecialchars($secret) ?></code><br>
                      <small>若相机不可用，可手动输入密钥；请确保手机时间自动校准。</small>
                    </div>
                  </div>
                <?php endif; ?>

                <form method="post" class="row g-2 align-items-end">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                  <input type="hidden" name="act" value="verify">
                  <div class="col-md-4">
                    <label class="form-label">6 位验证码</label>
                    <input class="form-control" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="例如 123456" required>
                  </div>
                  <div class="col-md-auto">
                    <button class="btn btn-success" type="submit">验证并完成绑定</button>
                  </div>
                  <div class="col-md-auto">
                    <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                  </div>
                </form>

                <div class="mt-3 text-secondary">
                  <small>验证码每 30 秒更换一次；若多次失败，请确认服务器与手机时间同步。</small>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"></div>
        </div>
      </footer>
    </div>
  </div>

  <script src="/style/tabler.min.js"></script>
</body>
</html>
