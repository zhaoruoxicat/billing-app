<?php
session_start();
require 'auth.php';
require 'db.php';
require_once 'lib/GoogleAuthenticator.php';

date_default_timezone_set('Asia/Shanghai');

$ga = new PHPGangsta_GoogleAuthenticator();

$userId = $_SESSION['user_id'] ?? 0;
$stmt = $pdo->prepare("SELECT ga_secret FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$secret = $user['ga_secret'] ?? '';

if (!$secret) {
    die('未绑定两步验证密钥，无法进行 Token 操作');
}

$msg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_token'])) {
    $token       = trim($_POST['new_token']);
    $description = trim($_POST['description'] ?? '');
    $expires_at  = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;
    $code        = trim($_POST['totp_code'] ?? '');

    if ($token === '' || $code === '') {
        $msg = 'Token 和验证码不能为空';
    } elseif (!$ga->verifyCode($secret, $code, 2)) {
        $msg = '两步验证码错误';
    } else {
        $stmt = $pdo->prepare("INSERT INTO app_tokens (token, description, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$token, $description, $expires_at]);
        header("Location: token_manage.php");
        exit;
    }
}

if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM app_tokens WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: token_manage.php");
    exit;
}

if (isset($_GET['toggle'])) {
    $id = (int)$_GET['toggle'];
    $stmt = $pdo->prepare("UPDATE app_tokens SET is_active = NOT is_active WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: token_manage.php");
    exit;
}

$tokens = $pdo->query("
    SELECT id, token, description, is_active, usage_count, created_at, expires_at, last_used_at
    FROM app_tokens
    ORDER BY created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>Token 管理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 统一使用本地 Tabler，与其它页面一致 -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .table-responsive-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .table-tight { table-layout: auto; width: 100%; }
    @media (max-width: 576px){
      .table-tight th, .table-tight td { white-space: nowrap; }
    }
  </style>
  <script>
    // 安全随机生成 Token（32位，A-Za-z0-9）
    function generateToken(length = 32) {
      const charset = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
      const cryptoObj = window.crypto || window.msCrypto;
      const buf = new Uint8Array(length);
      cryptoObj.getRandomValues(buf);
      let out = '';
      for (let i = 0; i < length; i++) {
        out += charset[buf[i] % charset.length];
      }
      const el = document.getElementById('new_token');
      if (el) el.value = out;
    }
  </script>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">🔐 Token 管理</span>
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
              <h2 class="page-title">Token 管理</h2>
              <div class="text-secondary">生成、启用/禁用或删除访问 Token，需通过两步验证码确认。</div>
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

          <?php if (!empty($msg)): ?>
            <div class="alert alert-warning"><?= htmlspecialchars($msg) ?></div>
          <?php endif; ?>

          <!-- 添加 Token 卡片 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">添加新 Token</h3>
            </div>
            <div class="card-body">
              <form method="post" class="row g-3">
                <div class="col-12 col-md-5">
                  <label for="new_token" class="form-label">Token</label>
                  <div class="input-group">
                    <input type="text" name="new_token" id="new_token" class="form-control" placeholder="建议点击生成随机值" required>
                    <button type="button" class="btn" onclick="generateToken()">生成</button>
                  </div>
                </div>
                <div class="col-12 col-md-3">
                  <label for="description" class="form-label">备注</label>
                  <input type="text" name="description" id="description" class="form-control" placeholder="设备/用途（可选）">
                </div>
                <div class="col-12 col-md-4">
                  <label for="expires_at" class="form-label">过期时间</label>
                  <input type="datetime-local" name="expires_at" id="expires_at" class="form-control">
                </div>
                <div class="col-12 col-md-4">
                  <label for="totp_code" class="form-label">两步动态验证码</label>
                  <input type="text" name="totp_code" id="totp_code" class="form-control" placeholder="6位验证码" required>
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                  <button type="submit" class="btn btn-primary">添加 Token</button>
                  <a href="token_manage.php" class="btn btn-outline-secondary">重置表单</a>
                </div>
              </form>
            </div>
          </div>

          <!-- Token 列表卡片 -->
          <div class="card">
            <div class="card-header">
              <h3 class="card-title">Token 列表</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-striped table-hover table-tight align-middle text-center">
                  <thead>
                    <tr>
                      <th style="width: 60px;">ID</th>
                      <th>Token</th>
                      <th>备注</th>
                      <th>创建时间</th>
                      <th>过期时间</th>
                      <th>状态</th>
                      <th>使用次数</th>
                      <th>最后使用</th>
                      <th style="width: 180px;">操作</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($tokens as $row): ?>
                      <tr class="<?= $row['is_active'] ? '' : 'text-secondary' ?>">
                        <td><?= (int)$row['id'] ?></td>
                        <td><code><?= htmlspecialchars($row['token']) ?></code></td>
                        <td><?= htmlspecialchars((string)$row['description']) ?></td>
                        <td><?= htmlspecialchars((string)$row['created_at']) ?></td>
                        <td><?= $row['expires_at'] ? htmlspecialchars((string)$row['expires_at']) : '无限' ?></td>
                        <td class="<?= $row['is_active'] ? 'text-success' : 'text-muted' ?>">
                          <?= $row['is_active'] ? '启用' : '禁用' ?>
                        </td>
                        <td><?= (int)$row['usage_count'] ?></td>
                        <td><?= $row['last_used_at'] ? htmlspecialchars((string)$row['last_used_at']) : '-' ?></td>
                        <td>
                          <div class="btn-list">
                            <a href="?toggle=<?= (int)$row['id'] ?>"
                               class="btn btn-sm <?= $row['is_active'] ? 'btn-warning' : 'btn-success' ?>">
                              <?= $row['is_active'] ? '禁用' : '启用' ?>
                            </a>
                            <a href="?delete=<?= (int)$row['id'] ?>"
                               class="btn btn-sm btn-danger"
                               onclick="return confirm('确认删除该 Token？')">
                              删除
                            </a>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$tokens): ?>
                      <tr>
                        <td colspan="9" class="text-secondary text-center">暂无 Token</td>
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
          <div class="text-secondary"><!-- 可补充页脚 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
