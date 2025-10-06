<?php
require 'auth.php';
require 'db.php';

date_default_timezone_set('Asia/Shanghai');

$message = '';

// 先读取当前配置，便于“***”表示保持不变
$stmt = $pdo->query("SELECT * FROM email_settings WHERE id = 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
  'smtp_host' => '',
  'smtp_port' => 465,
  'smtp_user' => '',
  'smtp_password' => '',
  'smtp_secure' => 'ssl',
  'from_name' => '',
  'from_email' => '',
  'to_email' => '',
  'attachment_password' => ''
];

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // “***” 表示保持附件密码不变；空字符串表示清空（存 NULL）
    $postedAttach = $_POST['attachment_password'] ?? '';
    if ($postedAttach === '***') {
        $finalAttach = $config['attachment_password'];          // 保持原值
    } elseif ($postedAttach === '') {
        $finalAttach = null;                                     // 清空
    } else {
        $finalAttach = $postedAttach;                            // 使用新值
    }

    $stmt = $pdo->prepare("
        REPLACE INTO email_settings (
            id, smtp_host, smtp_port, smtp_user, smtp_password,
            smtp_secure, from_name, from_email, to_email, attachment_password
        ) VALUES (
            1, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
    ");
    $stmt->execute([
        $_POST['smtp_host'],
        (int)$_POST['smtp_port'],
        $_POST['smtp_user'],
        $_POST['smtp_password'],
        $_POST['smtp_secure'],
        $_POST['from_name'],
        $_POST['from_email'],
        $_POST['to_email'],
        $finalAttach
    ]);

    // 重新读取配置用于页面显示
    $stmt = $pdo->query("SELECT * FROM email_settings WHERE id = 1");
    $config = $stmt->fetch(PDO::FETCH_ASSOC);

    $message = '✅ 邮箱配置已保存';
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>邮箱配置 - 提醒系统</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 与记账页面一致的 Tabler UI -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .card { border-radius: 1rem; }
    .input-group .btn { white-space: nowrap; }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">📧 邮箱配置</span>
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
              <h2 class="page-title">邮箱配置</h2>
              <div class="text-secondary">配置 SMTP 信息用于发送月报、提醒邮件等。</div>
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
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
          <?php endif; ?>

          <div class="card card-md">
            <div class="card-header">
              <h3 class="card-title">SMTP 基本配置</h3>
            </div>
            <div class="card-body">
              <form method="post" class="row g-3" id="emailForm">
                <div class="col-12 col-md-6">
                  <label class="form-label">SMTP 服务器</label>
                  <input type="text" name="smtp_host" class="form-control" required
                         value="<?= htmlspecialchars($config['smtp_host'] ?? '') ?>">
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">SMTP 端口</label>
                  <input type="number" name="smtp_port" class="form-control" required
                         value="<?= htmlspecialchars($config['smtp_port'] ?? 465) ?>">
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">加密方式</label>
                  <select name="smtp_secure" class="form-select">
                    <option value="ssl" <?= ($config['smtp_secure'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL</option>
                    <option value="tls" <?= ($config['smtp_secure'] ?? '') === 'tls' ? 'selected' : '' ?>>TLS</option>
                  </select>
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">邮箱账号（SMTP 用户名）</label>
                  <input type="text" name="smtp_user" class="form-control" required
                         value="<?= htmlspecialchars($config['smtp_user'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label">SMTP 授权码 / 密码</label>
                  <input type="password" name="smtp_password" class="form-control" required
                         value="<?= htmlspecialchars($config['smtp_password'] ?? '') ?>">
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">发件人邮箱</label>
                  <input type="email" name="from_email" class="form-control" required
                         value="<?= htmlspecialchars($config['from_email'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label">发件人名称（可选）</label>
                  <input type="text" name="from_name" class="form-control"
                         value="<?= htmlspecialchars($config['from_name'] ?? '') ?>">
                </div>

                <div class="col-12 col-md-6">
                  <label class="form-label">收件人邮箱</label>
                  <input type="email" name="to_email" class="form-control" required
                         value="<?= htmlspecialchars($config['to_email'] ?? '') ?>">
                </div>

                <!-- ✅ 附件密码：默认显示 ***，点击“显示/隐藏”才展示明文 -->
                <div class="col-12 col-md-6">
                  <label class="form-label">压缩附件密码（可选）</label>
                  <div class="input-group">
                    <input
                      type="password"
                      class="form-control"
                      id="attachment_password"
                      name="attachment_password"
                      value="*********"
                      data-secret="<?= htmlspecialchars($config['attachment_password'] ?? '') ?>"
                      autocomplete="new-password"
                    >
                    <button type="button" class="btn btn-outline-secondary" id="toggleAttachBtn">显示</button>
                   
                  </div>

                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                  <button type="submit" class="btn btn-primary">保存配置</button>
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
  <script>
    (function () {
      const input = document.getElementById('attachment_password');
      const btnToggle = document.getElementById('toggleAttachBtn');
      const btnClear  = document.getElementById('clearAttachBtn');

      let revealed = false; // 当前是否处于“已显示明文”的状态

      function showSecret() {
        const real = input.dataset.secret || '';
        input.type = 'text';
        input.value = real || '';
        btnToggle.textContent = '隐藏';
        revealed = true;
      }

      function hideSecret() {
        input.type = 'password';
        input.value = '***';
        btnToggle.textContent = '显示';
        revealed = false;
      }

      btnToggle?.addEventListener('click', () => {
        if (!revealed) showSecret(); else hideSecret();
      });

      btnClear?.addEventListener('click', () => {
        input.type = 'text';
        input.value = '';
        btnToggle.textContent = '显示';
        revealed = true;
      });

      // 防止用户误提交“***”：如果值仍是“***”，后端会保持不变，这里无需额外处理。
      // 但若用户点击“显示”后又不想改，可再次点击“隐藏”回到“***”状态。
    })();
  </script>
</body>
</html>
