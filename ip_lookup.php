<?php
declare(strict_types=1);
require 'db.php';

header('Content-Type: text/plain; charset=UTF-8');

$ip = $_GET['ip'] ?? '';
$ip = trim($ip);

// 验证 IP 格式
if (!filter_var($ip, FILTER_VALIDATE_IP)) {
    exit("无效 IP");
}

// 查询缓存
$stmt = $pdo->prepare("SELECT meituan, ipsb FROM ip_cache WHERE ip = ?");
$stmt->execute([$ip]);
$cached = $stmt->fetch(PDO::FETCH_ASSOC);
$forceRefresh = ($_GET['refresh'] ?? '') === '1';

if (!$forceRefresh && $cached && $cached['meituan'] && $cached['ipsb']) {
    echo "美团：" . $cached['meituan'] . "\n";
    echo "ip.sb：" . $cached['ipsb'];
    exit;
}


// 初始化默认值
$meituanPlace = '未知';
$ipsbPlace = '未知';

// 查询美团 API
$mtUrl = "https://apimobile.meituan.com/locate/v2/ip/loc?rgeo=true&ip=" . urlencode($ip);
$mtJson = @file_get_contents($mtUrl);
if ($mtJson !== false) {
    $mt = json_decode($mtJson, true);
    if (isset($mt['data']['rgeo'])) {
        $rgeo = $mt['data']['rgeo'];
        $meituanPlace = trim($rgeo['country'] . ' ' . $rgeo['province'] . ' ' . $rgeo['city'] . ' ' . ($rgeo['district'] ?? ''));
    }
}

// 查询 ip.sb API
$sbUrl = "https://api.ip.sb/geoip/" . urlencode($ip);
$sbJson = @file_get_contents($sbUrl);
if ($sbJson !== false) {
    $sb = json_decode($sbJson, true);
    if (isset($sb['country']) && isset($sb['organization'])) {
        $ipsbPlace = $sb['country'] . ' - ' . $sb['organization'];
    }
}

// 写入缓存
$insert = $pdo->prepare("
    INSERT INTO ip_cache (ip, meituan, ipsb)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE meituan = VALUES(meituan), ipsb = VALUES(ipsb)
");
$insert->execute([$ip, $meituanPlace, $ipsbPlace]);

// 输出
echo "美团：{$meituanPlace}\n";
echo "ip.sb：{$ipsbPlace}";
