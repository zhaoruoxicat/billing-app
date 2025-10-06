<?php
session_start();
require 'auth.php';
require 'db.php';

date_default_timezone_set('Asia/Shanghai');

$userId = $_SESSION['user_id'] ?? 0;

// 处理删除与备注更新
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_id'])) {
        $stmt = $pdo->prepare("DELETE FROM trusted_devices WHERE id = ? AND user_id = ?");
        $stmt->execute([$_POST['delete_id'], $userId]);
        header("Location: trusted_devices.php");
        exit;
    }

    if (isset($_POST['update_remark'], $_POST['device_id'])) {
        $stmt = $pdo->prepare("UPDATE trusted_devices SET remark = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([trim($_POST['update_remark']), $_POST['device_id'], $userId]);
        header("Location: trusted_devices.php");
        exit;
    }
}

// 拉取设备列表
$stmt = $pdo->prepare("
  SELECT id, user_id, device_token, remark, created_at, expires_at
  FROM trusted_devices
  WHERE user_id = ?
  ORDER BY created_at DESC
");
$stmt->execute([$userId]);
$devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 当前设备（cookie 中的 device_token）
$currentDevice = $_COOKIE['device_token'] ?? '';
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>信任设备管理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 新 UI：与记账页面一致 Tabler + 自定义主题 -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .table-responsive-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .table-tight { table-layout: auto; width: 100%; }
    .nowrap-cell { white-space: nowrap; }
    .token-scroll {
      display: inline-block;
      max-width: 100%;
      overflow-x: auto;
      vertical-align: middle;
    }
    @media (max-width: 576px){
      .table-tight th, .table-tight td { white-space: nowrap; }
    }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（用户操作靠右） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">信任设备管理</span>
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
              <h2 class="page-title">信任设备管理</h2>
              <div class="text-secondary">查看、备注并管理已信任的登录设备。</div>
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

          <!-- 设备列表 -->
          <div class="card">
            <div class="card-header">
              <h3 class="card-title">已信任设备</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-striped table-hover table-tight align-middle">
                  <thead>
                    <tr>
                      <th>设备标识</th>
                      <th>备注</th>
                      <th>添加时间</th>
                      <th>过期时间</th>
                      <th>状态</th>
                      <th style="width: 130px;">操作</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php if (empty($devices)): ?>
                    <tr>
                      <td colspan="6" class="text-center text-secondary">暂无已信任设备</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($devices as $d): ?>
                      <tr>
                        <td class="nowrap-cell">
                          <span class="token-scroll"><code>
                            <?php
                              $token = (string)$d['device_token'];
                              if (strlen($token) > 12) {
                                echo htmlspecialchars(substr($token, 0, 6) . '...' . substr($token, -6));
                              } else {
                                echo htmlspecialchars($token);
                              }
                            ?>
                          </code></span>
                        </td>
                        <td style="min-width:220px">
                          <form method="post" class="row gx-2 gy-1 align-items-center">
                            <input type="hidden" name="device_id" value="<?= (int)$d['id'] ?>">
                            <div class="col">
                              <input type="text"
                                     name="update_remark"
                                     class="form-control form-control-sm"
                                     value="<?= htmlspecialchars((string)$d['remark']) ?>"
                                     placeholder="备注">
                            </div>
                            <div class="col-auto">
                              <button class="btn btn-sm btn-primary">保存</button>
                            </div>
                          </form>
                        </td>
                        <td><span class="utc-time"><?= htmlspecialchars((string)$d['created_at']) ?></span></td>
                        <td><span class="utc-time"><?= htmlspecialchars((string)$d['expires_at']) ?></span></td>
                        <td>
                          <?php if ($d['device_token'] === $currentDevice): ?>
                            <span class="badge ">当前设备</span>
                          <?php else: ?>
                            <span class="badge ">已信任</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if ($d['device_token'] !== $currentDevice): ?>
                            <form method="post"
                                  class="d-inline"
                                  onsubmit="return confirm('确认移除此设备？')">
                              <input type="hidden" name="delete_id" value="<?= (int)$d['id'] ?>">
                              <button class="btn btn-sm btn-danger">移除</button>
                            </form>
                          <?php else: ?>
                            <span class="text-muted">不可移除</span>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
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
          <div class="text-secondary"><!-- 可补充说明 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
  <script>
    // 将 UTC 字符串转换为本地时间显示（安全地追加 Z）
    document.querySelectorAll('.utc-time').forEach(el => {
      const raw = (el.textContent || '').trim();
      if (!raw) return;
      // 如果已包含时区信息则不追加 Z
      const hasTZ = /[+-]\d{2}:?\d{2}$/.test(raw) || raw.endsWith('Z');
      const d = new Date(hasTZ ? raw : (raw + 'Z'));
      if (!isNaN(d.getTime())) {
        el.textContent = d.toLocaleString();
      }
    });
  </script>
</body>
</html>
