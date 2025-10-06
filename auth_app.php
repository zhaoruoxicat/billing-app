<?php
require_once 'db.php';

// 设置响应头为 JSON 格式
header('Content-Type: application/json; charset=utf-8');

// 获取 token（支持 GET 和 POST）
$token = $_POST['token'] ?? $_GET['token'] ?? '';

// 校验 token 是否为空
if (empty($token)) {
    http_response_code(403);
    echo json_encode(['error' => '缺少 token'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 可选：限制 token 长度防止恶意传入超长值
if (strlen($token) > 100) {
    http_response_code(400);
    echo json_encode(['error' => 'token 长度异常'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 查询数据库验证 token
$stmt = $pdo->prepare("SELECT 1 FROM app_tokens WHERE token = ? AND is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())");
$stmt->execute([$token]);

// 验证失败
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => '无效或已过期的 token'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 可选：返回验证通过信息
echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
