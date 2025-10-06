<?php
session_start();
require 'auth.php';
// donate.php - 打赏展示页（静态版）
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>支持作者 · 打赏</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .card { border-radius: 1rem; }
    .qr-wrap { display: flex; gap: 2rem; flex-wrap: wrap; justify-content: center; margin: 2rem 0; }
    .qr-item { text-align: center; }
    .qr-item img { max-width: 300px; border: 1px solid var(--tblr-border-color); border-radius:.5rem; }
    .links { display:flex; gap:1rem; flex-wrap:wrap; justify-content:center; margin-top:2rem; }
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航：使用 header_user.php 显示用户操作菜单 -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">💖 支持项目</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php include 'header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper">
      <div class="page-header">
        <div class="container-tight">
          <h2 class="page-title">打赏支持</h2>
          <div class="text-secondary">如果这个项目对你有帮助，可以通过以下方式打赏支持作者 ☕</div>
        </div>
      </div>

      <div class="page-body">
        <div class="container-tight">
          <div class="card card-md">
            <div class="card-body">
              <div class="qr-wrap">
                <div class="qr-item">
                  <img src="/style/wechat_qr.png" alt="微信收款码">
                  
                </div>
                <div class="qr-item">
                  <img src="/style/alipay_qr.jpg" alt="支付宝收款码">
                  
                </div>
                <div class="qr-item">
                  <img src="/style/alipay_qr1.jpg" alt="支付宝收款码">
                  
                </div>                
              </div>

              <div class="links">
                <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                <a href="https://afdian.com/a/zhaoruoxi" class="btn btn-outline-secondary">爱发电</a>
              </div>
            </div>
          </div>
        </div>
      </div>

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight text-secondary text-center">
          打赏完全自愿，感谢支持 🙏
        </div>
      </footer>
    </div>
  </div>

  <script src="/style/tabler.min.js"></script>
</body>
</html>
