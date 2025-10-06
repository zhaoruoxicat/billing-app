<?php
session_start();
require 'db.php';

// 删除当前设备的登录 token
if (isset($_COOKIE['remember_token'])) {
    $stmt = $pdo->prepare("DELETE FROM user_tokens WHERE token = ?");
    $stmt->execute([$_COOKIE['remember_token']]);
    setcookie("remember_token", "", time() - 3600, "/");
}

// ❌ 不再清除 device_token（保持设备受信任状态）
// setcookie("device_token", "", time() - 3600, "/");

session_unset();
session_destroy();

header("Location: login.php");
exit;
