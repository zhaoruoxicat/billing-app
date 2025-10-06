<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

/** 获取年份列表（合并三表的年份并去重、降序） */
$years = [];
foreach (['drink_records', 'takeout_records', 'daily_records'] as $table) {
    $stmt = $pdo->query("SELECT DISTINCT YEAR(purchase_date) AS y FROM $table ORDER BY y DESC");
    $years = array_unique(array_merge($years, $stmt->fetchAll(PDO::FETCH_COLUMN)));
}
rsort($years);

/** 获取筛选参数并规范化 */
$selectedSources = $_GET['source'] ?? ['drink', 'takeout', 'daily'];
if (!is_array($selectedSources)) $selectedSources = [$selectedSources]; // 单选时转数组
$selectedYear  = $_GET['year']  ?? date('Y');
$selectedMonth = $_GET['month'] ?? 'all';

/** 查询并构建数据集 */
$labels = [];
$datasets = [];
$sourceMap = [
    'drink'  => ['table' => 'drink_records',  'label' => '饮品', 'color' => '#36a2eb'],
    'takeout'=> ['table' => 'takeout_records','label' => '外卖', 'color' => '#ff6384'],
    'daily'  => ['table' => 'daily_records',  'label' => '日常', 'color' => '#4bc0c0'],
];

foreach ($selectedSources as $src) {
    if (!isset($sourceMap[$src])) continue;
    $table = $sourceMap[$src]['table'];
    $label = $sourceMap[$src]['label'];

    $where = [];
    $params = [];

    if ($selectedYear !== 'all') {
        $where[] = "YEAR(purchase_date) = ?";
        $params[] = $selectedYear;
    }
    if ($selectedMonth !== 'all') {
        $where[] = "MONTH(purchase_date) = ?";
        $params[] = $selectedMonth;
    }

    $whereSQL = $where ? "WHERE " . implode(' AND ', $where) : '';

    $stmt = $pdo->prepare("
        SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS ym, SUM(price) AS total
        FROM $table
        $whereSQL
        GROUP BY ym
        ORDER BY ym
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // ym => total

    // 累积横轴标签
    foreach ($rows as $ym => $val) {
        $labels[$ym] = true;
    }

    $datasets[] = [
        'key'   => $src,   // 内部用
        'label' => $label,
        'raw'   => $rows,  // 先存原始 kv，后面统一按 labels 补齐
        'backgroundColor' => $sourceMap[$src]['color']
    ];
}

/** 整理 labels：统一去重后按时间排序（字符串 YYYY-MM 可直接字典序排） */
$labels = array_keys($labels);
sort($labels);

/** 补齐每个数据集到同一 labels */
foreach ($datasets as &$ds) {
    $filled = [];
    foreach ($labels as $l) {
        $filled[] = isset($ds['raw'][$l]) ? (float)$ds['raw'][$l] : 0;
    }
    $ds['data'] = $filled;
    unset($ds['raw'], $ds['key']);
}
unset($ds);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>消费图表分析</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 与各记账页一致：本地 Tabler -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <script src="/style/tabler.min.js"></script>

  <link rel="stylesheet" href="theme.css">

  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    /* 让图表容器在小屏也不被撑爆 */
    .chart-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    /* 小屏筛选区更紧凑 */
    @media (max-width: 576px) {
      .form-check { margin-bottom: .25rem; }
    }
  </style>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（右侧用户操作） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">消费图表分析</span>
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
              <h2 class="page-title">消费图表分析</h2>
              <div class="text-secondary">按来源与年月筛选，生成堆叠柱状图。</div>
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
              <form method="get" class="row g-3">
                <div class="col-12 col-md-4">
                  <div class="form-label">数据来源</div>
                  <?php foreach (['drink' => '饮品', 'takeout' => '外卖', 'daily' => '日常'] as $val => $label): ?>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="source[]" value="<?= $val ?>" id="src_<?= $val ?>"
                        <?= in_array($val, $selectedSources, true) ? 'checked' : '' ?>>
                      <label class="form-check-label" for="src_<?= $val ?>"><?= $label ?></label>
                    </div>
                  <?php endforeach; ?>
                </div>

                <div class="col-6 col-md-4">
                  <label class="form-label">年份</label>
                  <select name="year" class="form-select">
                    <option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>>全部</option>
                    <?php foreach ($years as $y): ?>
                      <option value="<?= $y ?>" <?= (string)$selectedYear===(string)$y ? 'selected' : '' ?>><?= $y ?> 年</option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-6 col-md-4">
                  <label class="form-label">月份</label>
                  <select name="month" class="form-select">
                    <option value="all" <?= $selectedMonth === 'all' ? 'selected' : '' ?>>全部</option>
                    <?php for ($m = 1; $m <= 12; $m++): $v = str_pad($m, 2, '0', STR_PAD_LEFT); ?>
                      <option value="<?= $v ?>" <?= (string)$selectedMonth===(string)$v ? 'selected' : '' ?>><?= $m ?> 月</option>
                    <?php endfor; ?>
                  </select>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">生成图表</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>

                  <!-- 可选：启用自动提交（如需与列表页一致的“切换即提交”，取消注释下一行 JS） -->
                  <!-- <script>document.querySelectorAll('select, input[type=checkbox]').forEach(el=>el.addEventListener('change',()=>el.form.submit()));</script> -->
                </div>
              </form>
            </div>
          </div>

          <!-- 图表卡片 -->
          <div class="card">
            <div class="card-header">
              <h3 class="card-title">堆叠柱状图</h3>
            </div>
            <div class="card-body chart-wrap">
              <canvas id="expenseChart" height="300"></canvas>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 可选页脚 --></div>
        </div>
      </footer>
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script>
    const chartData = {
      labels: <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>,
      datasets: <?= json_encode($datasets, JSON_UNESCAPED_UNICODE) ?>
    };

    const ctx = document.getElementById('expenseChart').getContext('2d');
    const chart = new Chart(ctx, {
      type: 'bar',
      data: chartData,
      options: {
        responsive: true,
        maintainAspectRatio: false, // 让卡片高度更可控
        plugins: {
          legend: { position: 'top' },
          title:  { display: true, text: '消费分类柱状图' },
          tooltip: {
            callbacks: {
              label: (ctx) => {
                const v = ctx.parsed.y ?? 0;
                return `${ctx.dataset.label}: ￥${v.toFixed(2)}`;
              }
            }
          }
        },
        scales: {
          x: { stacked: true },
          y: {
            beginAtZero: true,
            stacked: true,
            ticks: {
              callback: (v) => '￥' + Number(v).toFixed(0)
            }
          }
        }
      }
    });
  </script>
</body>
</html>
