<?php
require_once 'db.php'; // 使用你的记账程序 PDO 数据连接


function get_real_ip() {
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        return $_SERVER['HTTP_CF_CONNECTING_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ipList = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ipList[0]);
    } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
        return $_SERVER['REMOTE_ADDR'];
    } else {
        return '未知';
    }
}

$ip = get_real_ip();
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '未知';
$now = date('Y-m-d H:i:s');

try {
    // 检查十分钟内是否已有相同 IP 的访问记录
    $check = $pdo->prepare("SELECT COUNT(*) FROM visitor_log WHERE ip_address = ? AND visit_time >= (NOW() - INTERVAL 10 MINUTE)");
    $check->execute([$ip]);
    $exists = $check->fetchColumn();

    if ($exists == 0) {
        // 插入访问记录
        $insert = $pdo->prepare("INSERT INTO visitor_log (ip_address, user_agent, visit_time) VALUES (?, ?, ?)");
        $insert->execute([$ip, $ua, $now]);
    }
} catch (PDOException $e) {
    error_log('访客记录错误：' . $e->getMessage());
}
?>
