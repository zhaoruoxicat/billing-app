<?php
// header_user.php —— 输出 Navbar 用户区
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$username = $_SESSION['username'] ?? '用户';
?>
<!-- 打赏入口按钮 -->
<div class="nav-item me-3">
  <a href="donate.php" class="btn btn-sm btn-outline-success">
    💖 打赏支持
  </a>
</div>

<!-- 用户下拉菜单 -->
<div class="nav-item dropdown">
  <a href="#" class="nav-link d-flex lh-1 align-items-center" data-bs-toggle="dropdown" aria-expanded="false">
    <span class="avatar avatar-sm">👤</span>
    <div class="d-none d-md-block ps-2">
      <div class="fw-medium"><?= htmlspecialchars($username) ?></div>
      <div class="small text-secondary">已登录</div>
    </div>
  </a>
  <div class="dropdown-menu dropdown-menu-end">
    <a class="dropdown-item" href="change_password.php">修改用户名密码</a>
    <a class="dropdown-item" href="ga_setup.php">添加两步验证器</a>
    <a class="dropdown-item" href="ga_verify.php">验证码检测</a>
    <a class="dropdown-item" href="visitor_view.php">访问记录</a>
    <a class="dropdown-item" href="trusted_devices.php">信任设备管理</a>
    <a class="dropdown-item" href="download_backup.php">备份数据库</a>
    <a class="dropdown-item" href="email_set.php">邮件设置</a>
    <a class="dropdown-item" href="token_manage.php">Token设置</a>
    <div class="dropdown-divider"></div>
    <a class="dropdown-item text-danger" href="logout.php">退出</a>
  </div>
</div>
