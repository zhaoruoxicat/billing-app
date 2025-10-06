<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth_app.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require __DIR__ . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

date_default_timezone_set('Asia/Shanghai');

// 获取数据库连接信息
global $host, $user, $pass, $db;

// 生成 SQL 备份文件
$timestamp = date('Ymd_His');
$backupName = "backup_{$db}_{$timestamp}.sql";
$backupPath = sys_get_temp_dir() . '/' . $backupName;

$command = "mysqldump -h {$host} -u {$user} -p'{$pass}' {$db} > {$backupPath}";
exec($command, $output, $result);

if ($result !== 0 || !file_exists($backupPath)) {
    exit("❌ 数据库备份失败，无法创建 SQL 文件。\n");
}

// 获取邮件配置
$stmt = $pdo->query("SELECT * FROM email_settings WHERE id = 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$config) {
    unlink($backupPath);
    exit("❌ 未找到邮件配置信息，请先在后台配置。\n");
}

// 读取附件压缩密码
$zipPassword = trim($config['attachment_password'] ?? '');
$zipName = "backup_{$db}_{$timestamp}.zip";
$zipPath = sys_get_temp_dir() . '/' . $zipName;

// 创建 ZIP 文件（使用 ZipArchive）
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    unlink($backupPath);
    exit("❌ 无法创建 ZIP 压缩文件。\n");
}

if ($zipPassword !== '') {
    $zip->setPassword($zipPassword);
    $zip->addFile($backupPath, $backupName);
    $zip->setEncryptionName($backupName, ZipArchive::EM_AES_256); // 加密内容（强加密）
} else {
    $zip->addFile($backupPath, $backupName);
}

$zip->close();

// 构建并发送邮件
try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['smtp_user'];
    $mail->Password = $config['smtp_password'];
    $mail->SMTPSecure = $config['smtp_secure'];
    $mail->Port = (int)$config['smtp_port'];
    $mail->CharSet = 'UTF-8';

    $mail->setFrom($config['from_email'], $config['from_name'] ?: $config['from_email']);
    $mail->addAddress($config['to_email']);
    $mail->Subject = "📦 数据库备份文件 - " . date('Y-m-d H:i');
    $mail->Body = "请查收附件中的数据库备份 ZIP 文件。\n\n生成时间：" . date('Y-m-d H:i:s');
    if ($zipPassword !== '') {
        $mail->Body .= "\n\n📌 附件已加密，解压密码在网页端设置可查看。";
    }

    $mail->addAttachment($zipPath);

    $mail->send();
    echo "✅ 数据库备份 ZIP 邮件发送成功：" . basename($zipPath) . "\n";
} catch (Exception $e) {
    echo "❌ 邮件发送失败：" . htmlspecialchars($mail->ErrorInfo) . "\n";
}

// 清理临时文件
unlink($backupPath);
unlink($zipPath);
