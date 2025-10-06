<?php
declare(strict_types=1);

// ====== 基础安全 ======
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax','secure'=>isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on']);
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

$rootDir = dirname(__DIR__);               // 根目录
$dbFile  = $rootDir . DIRECTORY_SEPARATOR . 'db.php';
$schemaFile = __DIR__ . DIRECTORY_SEPARATOR . 'schema.sql';
$isInstalled = file_exists($dbFile);

// 已安装则阻止重复安装（可按需改为“允许覆盖”）
if ($isInstalled && empty($_GET['force'])) {
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><meta charset="utf-8"><title>已安装</title>
  <style>body{font:16px/1.6 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,PingFang SC,Microsoft YaHei;} .box{max-width:760px;margin:8vh auto;padding:24px;border:1px solid #e5e7eb;border-radius:14px}</style>
  <div class="box">
    <h2>系统已安装</h2>
    <p>检测到 <code>db.php</code> 已存在。如需重新安装，请先备份并移除该文件，或在开发环境访问 <code>?force=1</code> 强制覆盖。</p>
    <p><a href="/">返回首页</a></p>
  </div>';
  exit;
}

// CSRF
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }

// 表单提交处理
$errors = [];
$okMsg  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // 1) CSRF
  $csrf = $_POST['csrf'] ?? '';
  if (!hash_equals($_SESSION['csrf'], $csrf)) {
    $errors[] = 'CSRF 校验失败，请刷新页面重试。';
  }

  // 2) 读取参数
  $db_host = trim($_POST['db_host'] ?? 'localhost');
  $db_port = (int)($_POST['db_port'] ?? 3306);
  $db_name = trim($_POST['db_name'] ?? '');
  $db_user = trim($_POST['db_user'] ?? '');
  $db_pass = (string)($_POST['db_pass'] ?? '');
  $db_charset = trim($_POST['db_charset'] ?? 'utf8mb4');
  $db_timezone = trim($_POST['db_timezone'] ?? '+08:00'); // 北京时间

  $admin_user = trim($_POST['admin_user'] ?? '');
  $admin_pass = (string)($_POST['admin_pass'] ?? '');
  $admin_pass2 = (string)($_POST['admin_pass2'] ?? '');

  // 3) 基本校验
  if ($db_name === '' || $db_user === '' || $db_host === '') { $errors[] = '请完整填写数据库主机/库名/用户名。'; }
  if ($admin_user !== '' || $admin_pass !== '' || $admin_pass2 !== '') {
    if ($admin_user === '' || $admin_pass === '' || $admin_pass2 === '') {
      $errors[] = '如需创建管理员，请同时填写完整的管理员用户名与两次密码。';
    } elseif ($admin_pass !== $admin_pass2) {
      $errors[] = '管理员两次密码不一致。';
    } elseif (strlen($admin_pass) < 8) {
      $errors[] = '管理员密码至少 8 位。';
    }
  }

  // 4) 尝试连接数据库
  if (!$errors) {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";
    try {
      $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      ]);
      // 设置会话层参数
      $pdo->exec("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'");
      $pdo->exec("SET time_zone=" . $pdo->quote($db_timezone));
    } catch (Throwable $e) {
      $errors[] = '数据库连接失败：' . htmlspecialchars($e->getMessage(), ENT_QUOTES);
    }
  }

  // 5) 导入 schema（可选：当 /install/schema.sql 存在时）
  if (!$errors && file_exists($schemaFile)) {
    try {
      $sql = file_get_contents($schemaFile);
      if ($sql === false) { throw new RuntimeException('无法读取 schema.sql'); }
      // 简单执行（要求 schema.sql 不包含 DELIMITER 自定义块）
      $pdo->exec($sql);
    } catch (Throwable $e) {
      $errors[] = '导入数据库结构失败：' . htmlspecialchars($e->getMessage(), ENT_QUOTES);
    }
  }

  // 6) 创建管理员（若 users 表存在且填写了 admin_*）
  if (!$errors && $admin_user !== '' && $admin_pass !== '') {
    try {
      // 检查 users 表是否存在
      $hasUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn() !== false;
      if ($hasUsers) {
        $hash = password_hash($admin_pass, PASSWORD_DEFAULT);
        // 若用户名已存在则跳过插入
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username=? LIMIT 1");
        $stmt->execute([$admin_user]);
        $exists = $stmt->fetchColumn();

        if (!$exists) {
          $stmt = $pdo->prepare("INSERT INTO users(username, password_hash, created_at) VALUES(?, ?, CURRENT_TIMESTAMP)");
          $stmt->execute([$admin_user, $hash]);
        }
      }
    } catch (Throwable $e) {
      $errors[] = '创建管理员失败：' . htmlspecialchars($e->getMessage(), ENT_QUOTES);
    }
  }

  // 7) 生成并写入根目录 db.php（原子写入）
  if (!$errors) {
    try {
      $configPhp = "<?php\n".
        "declare(strict_types=1);\n".
        "/**\n * 本文件由安装程序生成：数据库连接与会话级初始化。\n * 若需修改，请编辑此文件并妥善保管（建议权限 0640）。\n */\n".
        "\$DB_CONFIG = [\n".
        "  'host' => ".var_export($db_host, true).",\n".
        "  'port' => ".var_export($db_port, true).",\n".
        "  'name' => ".var_export($db_name, true).",\n".
        "  'user' => ".var_export($db_user, true).",\n".
        "  'pass' => ".var_export($db_pass, true).",\n".
        "  'charset' => ".var_export($db_charset, true).",\n".
        "  'timezone' => ".var_export($db_timezone, true).",\n".
        "];\n\n".
        "try {\n".
        "  \$dsn = \"mysql:host={\$DB_CONFIG['host']};port={\$DB_CONFIG['port']};dbname={\$DB_CONFIG['name']};charset={\$DB_CONFIG['charset']}\";\n".
        "  \$pdo = new PDO(\$dsn, \$DB_CONFIG['user'], \$DB_CONFIG['pass'], [\n".
        "    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n".
        "    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n".
        "  ]);\n".
        "  // 统一会话参数（北京时间 +08:00；SQL 模式）\n".
        "  \$pdo->exec(\"SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'\");\n".
        "  \$pdo->exec(\"SET time_zone='\".str_replace(\"'\",\"\\'\",\$DB_CONFIG['timezone']).\"'\");\n".
        "} catch (Throwable \$e) {\n".
        "  http_response_code(500);\n".
        "  die('数据库连接失败：'.htmlspecialchars(\$e->getMessage(), ENT_QUOTES));\n".
        "}\n";

      $tmp = $dbFile . '.tmp-' . bin2hex(random_bytes(8));
      if (file_put_contents($tmp, $configPhp, LOCK_EX) === false) {
        throw new RuntimeException('写入临时配置文件失败');
      }
      // 权限：0640（-rw-r-----）
      @chmod($tmp, 0640);
      // 原子替换
      if (file_exists($dbFile)) { @unlink($dbFile); }
      if (!@rename($tmp, $dbFile)) {
        // 某些 Windows/FTP 环境不允许 rename 覆盖
        if (!@copy($tmp, $dbFile)) {
          throw new RuntimeException('写入 db.php 失败，请检查目录权限');
        }
        @unlink($tmp);
      }

      $okMsg = '安装成功！已生成 db.php。请删除 /install 目录以提升安全性。';
      $isInstalled = true;

    } catch (Throwable $e) {
      $errors[] = '生成配置失败：' . htmlspecialchars($e->getMessage(), ENT_QUOTES);
    }
  }
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<meta charset="utf-8">
<title>安装程序</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  :root{--fg:#111827;--muted:#6b7280;--bd:#e5e7eb;--ok:#065f46;--err:#b91c1c;}
  body{font:16px/1.6 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,PingFang SC,Microsoft YaHei;background:#fafafa;color:var(--fg);}
  .wrap{max-width:820px;margin:5vh auto;padding:24px}
  .card{background:#fff;border:1px solid var(--bd);border-radius:14px;padding:24px}
  h1{margin:0 0 16px}
  fieldset{border:none;padding:0;margin:0 0 16px}
  label{display:block;font-weight:600;margin:10px 0 6px}
  input{width:100%;padding:10px 12px;border:1px solid var(--bd);border-radius:10px}
  .row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  .btn{display:inline-block;background:#111827;color:#fff;padding:10px 16px;border-radius:10px;text-decoration:none;border:none;cursor:pointer}
  .muted{color:var(--muted)}
  .msg-ok{background:#ecfdf5;border:1px solid #10b981;color:var(--ok);padding:12px;border-radius:10px;margin:12px 0}
  .msg-err{background:#fef2f2;border:1px solid #ef4444;color:var(--err);padding:12px;border-radius:10px;margin:12px 0}
  code{background:#f3f4f6;border-radius:6px;padding:1px 6px}
</style>
<div class="wrap">
  <div class="card">
    <h1>记账软件 · 安装程序</h1>
    <?php if ($okMsg): ?>
      <div class="msg-ok"><?= htmlspecialchars($okMsg) ?></div>
      <p><a class="btn" href="/">进入首页</a></p>
      <p class="muted">建议操作：删除 <code>/install</code> 目录；保管好 <code>db.php</code>。</p>
    <?php else: ?>
      <?php if ($errors): ?>
        <div class="msg-err">
          <?= implode('<br>', array_map(fn($x)=>htmlspecialchars($x,ENT_QUOTES), $errors)) ?>
        </div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <fieldset>
          <h3>数据库连接</h3>
          <div class="row">
            <div><label>主机名</label><input name="db_host" required value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>"></div>
            <div><label>端口</label><input name="db_port" type="number" required value="<?= htmlspecialchars((string)($_POST['db_port'] ?? '3306')) ?>"></div>
          </div>
          <div class="row">
            <div><label>数据库名</label><input name="db_name" required value="<?= htmlspecialchars($_POST['db_name'] ?? '') ?>"></div>
            <div><label>用户名</label><input name="db_user" required value="<?= htmlspecialchars($_POST['db_user'] ?? '') ?>"></div>
          </div>
          <div class="row">
            <div><label>密码</label><input name="db_pass" type="password" value="<?= htmlspecialchars($_POST['db_pass'] ?? '') ?>"></div>
            <div><label>字符集</label><input name="db_charset" value="<?= htmlspecialchars($_POST['db_charset'] ?? 'utf8mb4') ?>"></div>
          </div>
          <div class="row">
            <div><label>MySQL 时区</label><input name="db_timezone" value="<?= htmlspecialchars($_POST['db_timezone'] ?? '+08:00') ?>"></div>
            <div><label>&nbsp;</label><div class="muted">默认 +08:00（北京时间）</div></div>
          </div>
        </fieldset>

        <fieldset>
          <h3>管理员账号（可选，需已有 <code>users</code> 表）</h3>
          <div class="row">
            <div><label>管理员用户名</label><input name="admin_user" value="<?= htmlspecialchars($_POST['admin_user'] ?? '') ?>"></div>
            <div><label>密码</label><input name="admin_pass" type="password"></div>
          </div>
          <div class="row">
            <div><label>重复密码</label><input name="admin_pass2" type="password"></div>
            <div><label>&nbsp;</label><div class="muted">留空则不创建管理员</div></div>
          </div>
        </fieldset>

        <fieldset>
          <h3>初始化结构</h3>
          <p class="muted">若 <code>/install/schema.sql</code> 存在，将在安装时自动导入。</p>
        </fieldset>

        <button class="btn" type="submit">开始安装</button>
      </form>
    <?php endif; ?>
  </div>
</div>
