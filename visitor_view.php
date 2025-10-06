<?php
session_start();
require 'auth.php';
require 'db.php';

date_default_timezone_set('Asia/Shanghai');

$start = $_GET['start'] ?? '';
$end   = $_GET['end']   ?? '';
$page  = max(1, intval($_GET['page'] ?? 1));
$pageSize = 50;
$offset   = ($page - 1) * $pageSize;

$where  = [];
$params = [];

if ($start) {
    $where[]  = "visit_time >= ?";
    $params[] = $start . " 00:00:00";
}
if ($end) {
    $where[]  = "visit_time <= ?";
    $params[] = $end . " 23:59:59";
}
$whereSQL = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// 总记录数
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM visitor_log $whereSQL");
$countStmt->execute($params);
$total      = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $pageSize));

// 当前页数据
$stmt = $pdo->prepare("
  SELECT id, ip_address, user_agent, visit_time
  FROM visitor_log
  $whereSQL
  ORDER BY visit_time DESC
  LIMIT $pageSize OFFSET $offset
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 简单 UA 解析
function parse_browser($ua) {
    if (strpos($ua, 'Chrome') !== false && strpos($ua, 'Edg') === false) return 'Chrome';
    if (strpos($ua, 'Firefox') !== false) return 'Firefox';
    if (strpos($ua, 'Safari') !== false && strpos($ua, 'Chrome') === false) return 'Safari';
    if (strpos($ua, 'Edg') !== false) return 'Edge';
    if (strpos($ua, 'MSIE') !== false || strpos($ua, 'Trident') !== false) return 'Internet Explorer';
    return '其他';
}
function parse_os($ua) {
    if (strpos($ua, 'Windows NT 10.0') !== false) {
        return strpos($ua, 'Win64; x64; rv:') !== false ? 'Windows 11' : 'Windows 10';
    }
    if (strpos($ua, 'Windows NT 6.1') !== false) return 'Windows 7';
    if (strpos($ua, 'iPad') !== false) return 'iPadOS';
    if (strpos($ua, 'iPhone') !== false) return 'iOS';
    if (strpos($ua, 'Android') !== false) return 'Android';
    if (strpos($ua, 'Macintosh') !== false) return 'macOS';
    if (strpos($ua, 'Linux') !== false) return 'Linux';
    return '其他';
}

// 生成分页链接（保留筛选）
function page_link($p, $start, $end) {
    return '?' . http_build_query(['start' => $start, 'end' => $end, 'page' => $p]);
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>访客记录查看</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 与其他页面保持一致：本地 Tabler -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1500px; margin: 0 auto; }
    .table-responsive-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .table-tight { table-layout: auto; width: 100%; }
    .ip-location { color: var(--tblr-secondary); font-size: .9rem; }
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
          <span class="navbar-brand-text">访客记录</span>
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
              <h2 class="page-title">访客记录</h2>
              <div class="text-secondary">按时间筛选与分页查看访客 IP、UA、系统与归属地。</div>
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

          <!-- 筛选卡片 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">筛选条件</h3>
            </div>
            <div class="card-body">
              <form method="get" class="row g-2">
                <div class="col-12 col-md-4">
                  <label class="form-label">起始日期</label>
                  <input type="date" name="start" value="<?= htmlspecialchars($start) ?>" class="form-control">
                </div>
                <div class="col-12 col-md-4">
                  <label class="form-label">结束日期</label>
                  <input type="date" name="end" value="<?= htmlspecialchars($end) ?>" class="form-control">
                </div>
                <div class="col-12 col-md-4 d-flex align-items-end gap-2">
                  <button class="btn btn-primary">筛选</button>
                  <button id="refreshCache" class="btn btn-warning" type="button">刷新归属地缓存</button>
                </div>
              </form>
            </div>
          </div>

          <!-- 统计提示 -->
          <div class="mb-2 text-secondary">
            共 <span class="fw-semibold"><?= number_format($total) ?></span> 条记录，
            第 <span class="fw-semibold"><?= $page ?></span> / <?= $totalPages ?> 页
          </div>

          <!-- 表格卡片 -->
          <div class="card">
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-striped table-hover table-tight">
                  <thead>
                    <tr>
                      <th style="width: 160px;">访问时间</th>
                      <th style="width: 100px;">IP 地址</th>
                      <th style="width: 140px;">操作系统</th>
                      <th style="width: 120px;">浏览器</th>
                      <th style="min-width: 360px;">User Agent</th>
                      <th style="min-width: 240px;">归属地</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rows as $row):
                      $ip   = (string)$row['ip_address'];
                      $ua   = (string)$row['user_agent'];
                      $os   = parse_os($ua);
                      $bro  = parse_browser($ua);
                    ?>
                      <tr>
                        <td><?= htmlspecialchars((string)$row['visit_time']) ?></td>
                        <td><?= htmlspecialchars($ip) ?></td>
                        <td><?= htmlspecialchars($os) ?></td>
                        <td><?= htmlspecialchars($bro) ?></td>
                        <td><?= htmlspecialchars($ua) ?></td>
                        <td><span class="ip-location" data-ip="<?= htmlspecialchars($ip) ?>">加载中...</span></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                      <tr><td colspan="6" class="text-center text-secondary">暂无数据</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <!-- 分页 -->
              <?php if ($totalPages > 1): ?>
                <div class="d-flex justify-content-center mt-3">
                  <ul class="pagination">
                    <?php
                    $startPage = max(1, $page - 3);
                    $endPage   = min($totalPages, $page + 3);
                    if ($page > 1): ?>
                      <li class="page-item">
                        <a class="page-link" href="<?= page_link(1, $start, $end) ?>">«</a>
                      </li>
                      <li class="page-item">
                        <a class="page-link" href="<?= page_link($page - 1, $start, $end) ?>">‹</a>
                      </li>
                    <?php endif; ?>
                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                      <li class="page-item <?= $p == $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= page_link($p, $start, $end) ?>"><?= $p ?></a>
                      </li>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                      <li class="page-item">
                        <a class="page-link" href="<?= page_link($page + 1, $start, $end) ?>">›</a>
                      </li>
                      <li class="page-item">
                        <a class="page-link" href="<?= page_link($totalPages, $start, $end) ?>">»</a>
                      </li>
                    <?php endif; ?>
                  </ul>
                </div>
              <?php endif; ?>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可补充页脚信息 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
  <script>
    // 查询 IP 归属地
    function renderLocation(span, text){
      span.innerHTML = text.trimStart().replace(/\\n/g, '<br>');
    }
    document.querySelectorAll('.ip-location').forEach(span => {
      const ip = span.dataset.ip;
      fetch('ip_lookup.php?ip=' + encodeURIComponent(ip))
        .then(res => res.text())
        .then(text => renderLocation(span, text))
        .catch(() => { span.textContent = '查询失败'; });
    });

    // 刷新缓存
    document.getElementById('refreshCache')?.addEventListener('click', () => {
      document.querySelectorAll('.ip-location').forEach(span => {
        const ip = span.dataset.ip;
        fetch('ip_lookup.php?ip=' + encodeURIComponent(ip) + '&refresh=1')
          .then(res => res.text())
          .then(text => renderLocation(span, text))
          .catch(() => { span.textContent = '查询失败'; });
      });
    });
  </script>
</body>
</html>
