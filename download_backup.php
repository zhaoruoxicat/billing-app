<?php
declare(strict_types=1);
require 'db.php';
require 'auth.php';
date_default_timezone_set('Asia/Shanghai');

// 读取 DB 配置：优先 $DB_CONFIG，其次从 $pdo->getAttribute(PDO::ATTR_CONNECTION_STATUS)/DSN 解析
function get_db_conf(PDO $pdo): array {
    $conf = ['host'=>'localhost','port'=>3306,'name'=>'','user'=>'','pass'=>''];
    if (isset($GLOBALS['DB_CONFIG']) && is_array($GLOBALS['DB_CONFIG'])) {
        $c = $GLOBALS['DB_CONFIG'];
        $conf['host'] = (string)($c['host'] ?? 'localhost');
        $conf['port'] = (int)($c['port'] ?? 3306);
        $conf['name'] = (string)($c['name'] ?? '');
        $conf['user'] = (string)($c['user'] ?? '');
        $conf['pass'] = (string)($c['pass'] ?? '');
        return $conf;
    }
    // 兜底：从 DSN 粗略解析
    $dsn = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
        ? (string)$pdo->getAttribute(PDO::ATTR_CONNECTION_STATUS)
        : '';
    // 更稳妥：直接从 PDO DSN
    $ref = new ReflectionObject($pdo);
    if ($ref->hasProperty('attributes')) { /* 某些实现不可见，忽略 */ }
    // 退而求其次：让用户在 db.php 提供 $DB_CONFIG。这里仅最佳努力：
    return $conf;
}

function function_enabled(string $fn): bool {
    if (!function_exists($fn)) return false;
    $disabled = strtolower((string)ini_get('disable_functions'));
    if (!$disabled) return true;
    return !in_array(strtolower($fn), array_map('trim', explode(',', $disabled)), true);
}

function which_mysqldump(): ?string {
    if (!function_enabled('exec')) return null;
    $cmd = stripos(PHP_OS, 'WIN') === 0 ? 'where mysqldump' : 'which mysqldump';
    @exec($cmd, $out, $code);
    if ($code === 0 && !empty($out[0])) return trim($out[0]);
    return null;
}

function dump_via_mysqldump(array $conf, string $backupPath): bool {
    if (!function_enabled('exec')) return false;
    $bin = which_mysqldump();
    if (!$bin) return false;

    $host = $conf['host'] ?: 'localhost';
    $port = (int)$conf['port'] ?: 3306;
    $name = $conf['name'];
    $user = $conf['user'];
    $pass = $conf['pass'];

    if ($name === '' || $user === '') return false;

    // 参数都做安全转义；--password 用等号形式，避免空格拆词
    $args = [];
    $args[] = escapeshellarg($bin);
    $args[] = '-h ' . escapeshellarg($host);
    $args[] = '-P ' . escapeshellarg((string)$port);
    $args[] = '-u ' . escapeshellarg($user);
    // 密码避免出现在进程列表？mysqldump 只能走参数或交互式，这里沿用参数（常见做法）
    $args[] = '--password=' . escapeshellarg($pass ?? '');
    $args[] = '--single-transaction --quick --lock-tables=false';
    $args[] = escapeshellarg($name);
    $cmd = implode(' ', $args) . ' > ' . escapeshellarg($backupPath);

    @exec($cmd, $out, $code);
    return $code === 0 && file_exists($backupPath) && filesize($backupPath) > 0;
}

function dump_via_php(PDO $pdo, string $dbName, string $backupPath): bool {
    // 纯 PHP：导出结构 + 数据（适合小中型库；大库也能用但会慢）
    $fh = @fopen($backupPath, 'wb');
    if (!$fh) return false;

    $write = function(string $s) use ($fh) {
        fwrite($fh, $s);
    };

    $write("-- PHP SQL Export\n-- Generated at ".date('Y-m-d H:i:s')."\n\n");
    $write("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+08:00';\n\n");

    // 列出所有表
    $tables = [];
    foreach ($pdo->query('SHOW TABLES') as $row) {
        $tables[] = array_values($row)[0];
    }

    foreach ($tables as $t) {
        // 结构
        $stmt = $pdo->prepare("SHOW CREATE TABLE `$t`");
        $stmt->execute();
        $create = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!empty($create['Create Table'])) {
            $write("--\n-- Table structure for `$t`\n--\n");
            $write("DROP TABLE IF EXISTS `$t`;\n");
            $write($create['Create Table'].";\n\n");
        }

        // 数据
        $write("--\n-- Dumping data for `$t`\n--\n");
        $count = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        if ($count === 0) { $write("\n"); continue; }

        $chunk = 1000;
        for ($offset=0; $offset<$count; $offset+=$chunk) {
            $stmt = $pdo->prepare("SELECT * FROM `$t` LIMIT $chunk OFFSET $offset");
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) continue;

            $cols = array_map(fn($c)=>"`".str_replace("`","``",$c)."`", array_keys($rows[0]));
            $write("INSERT INTO `$t` (".implode(',', $cols).") VALUES\n");

            $lines = [];
            foreach ($rows as $r) {
                $vals = [];
                foreach ($r as $v) {
                    if (is_null($v)) { $vals[] = 'NULL'; continue; }
                    // 转义二进制/文本
                    $vals[] = $pdo->quote((string)$v);
                }
                $lines[] = "(".implode(',', $vals).")";
            }
            $write(implode(",\n", $lines).";\n");
        }
        $write("\n");
    }

    fclose($fh);
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conf = get_db_conf($pdo);
    $dbName = $conf['name'] ?: '';
    if ($dbName === '') {
        http_response_code(500);
        exit('❌ 无法确定数据库名。请在 db.php 提供 $DB_CONFIG 或检查 PDO 连接。');
    }

    $backupName = "backup_{$dbName}_" . date('Ymd_His') . ".sql";
    $backupPath = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . $backupName;

    $ok = false;
    // 方案1：mysqldump（若可用）
    if (dump_via_mysqldump($conf, $backupPath)) {
        $ok = true;
    } else {
        // 方案2：纯 PHP 导出
        $ok = dump_via_php($pdo, $dbName, $backupPath);
    }

    if (!$ok || !file_exists($backupPath)) {
        http_response_code(500);
        exit("❌ 数据库备份失败：服务器未启用 exec/mysqldump 或纯PHP导出失败。");
    }

    // 下载
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($backupPath) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($backupPath));
    readfile($backupPath);
    @unlink($backupPath);
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>数据库备份下载</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>.container-tight{max-width:1100px;margin:0 auto}.card{border-radius:1rem}</style>
</head>
<body>
  <div class="page">
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php"><span class="navbar-brand-text">📦 数据库备份</span></a>
        <div class="navbar-nav flex-row ms-auto"><?php include 'header_user.php'; ?></div>
      </div>
    </header>
    <div class="page-wrapper">
      <div class="page-header">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">数据库备份下载</h2>
              <div class="text-secondary">优先使用 <code>mysqldump</code>；不可用时自动切到纯 PHP 导出。</div>
            </div>
            <div class="col-auto"><a href="index.php" class="btn btn-outline-secondary">返回首页</a></div>
          </div>
        </div>
      </div>
      <div class="page-body">
        <div class="container-tight">
          <div class="card card-md">
            <div class="card-body">
              <div class="alert alert-warning">
                若主机禁用了 <code>exec</code> 或未安装 <code>mysqldump</code>，会采用纯 PHP 导出（速度略慢，兼容性更好）。
              </div>
              <form method="post" class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">⬇️ 下载 SQL 备份文件</button>
                <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
              </form>
            </div>
          </div>
        </div>
      </div>
      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight"><div class="text-secondary"></div></div>
      </footer>
    </div>
  </div>
  <script src="/style/tabler.min.js"></script>
</body>
</html>
