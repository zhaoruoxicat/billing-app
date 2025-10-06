<?php
session_start();
require 'auth.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

$startDate = $_GET['start'] ?? date('Y-m-01');
$endDate   = $_GET['end']   ?? date('Y-m-d');
$selectedSources = $_GET['source'] ?? ['drink', 'takeout'];
if (!is_array($selectedSources)) $selectedSources = [$selectedSources];
$selectedSources = array_values(array_intersect($selectedSources, ['drink','takeout']));
if (!$selectedSources) $selectedSources = ['drink','takeout'];

/** 新增：TopN 开关与数值（默认 10，至少 1） */
$topEnable = isset($_GET['top_enable']);
$topN = isset($_GET['top_n']) ? max(1, (int)$_GET['top_n']) : 10;

/** 汇总映射：按名称合并（饮品=品牌名，外卖=店铺名） */
$countMap  = [];
$amountMap = [];

/** 饮品 */
if (in_array('drink', $selectedSources, true)) {
    $stmt = $pdo->prepare("
        SELECT b.name AS n, COUNT(*) AS cnt, SUM(r.price) AS total
        FROM drink_records r
        JOIN drink_brands b ON r.brand_id = b.id
        WHERE r.purchase_date BETWEEN ? AND ?
        GROUP BY b.name
    ");
    $stmt->execute([$startDate, $endDate]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $n = (string)$row['n'];
        $countMap[$n]  = ($countMap[$n]  ?? 0) + (int)$row['cnt'];
        $amountMap[$n] = ($amountMap[$n] ?? 0) + (float)$row['total'];
    }
}

/** 外卖 */
if (in_array('takeout', $selectedSources, true)) {
    $stmt = $pdo->prepare("
        SELECT s.name AS n, COUNT(*) AS cnt, SUM(r.price) AS total
        FROM takeout_records r
        JOIN takeout_shops s ON r.shop_id = s.id
        WHERE r.purchase_date BETWEEN ? AND ?
        GROUP BY s.name
    ");
    $stmt->execute([$startDate, $endDate]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $n = (string)$row['n'];
        $countMap[$n]  = ($countMap[$n]  ?? 0) + (int)$row['cnt'];
        $amountMap[$n] = ($amountMap[$n] ?? 0) + (float)$row['total'];
    }
}

/** 输出数组（先按金额降序，便于观察主要项） */
$labels = array_keys($amountMap);
usort($labels, function($a,$b) use($amountMap){
    $da = $amountMap[$a] ?? 0; $db = $amountMap[$b] ?? 0;
    if ($db == $da) return strcmp($a,$b);
    return ($db <=> $da);
});

/** 应用 TopN（基于金额排序结果），其余汇总为“其它” */
if ($topEnable && count($labels) > $topN) {
    $topLabels = array_slice($labels, 0, $topN);
    $otherLabels = array_slice($labels, $topN);

    $otherCount = 0; $otherAmount = 0.0;
    foreach ($otherLabels as $name) {
        $otherCount  += (int)($countMap[$name]  ?? 0);
        $otherAmount += (float)($amountMap[$name] ?? 0);
        unset($countMap[$name], $amountMap[$name]);
    }
    // 追加“其它”
    if ($otherCount > 0 || $otherAmount > 0) {
        $countMap['其它']  = ($countMap['其它']  ?? 0) + $otherCount;
        $amountMap['其它'] = ($amountMap['其它'] ?? 0) + $otherAmount;
        $labels = array_merge($topLabels, ['其它']);
    } else {
        $labels = $topLabels;
    }
}

/** 生成数据数组（按 labels 顺序） */
$countData  = array_map(fn($k)=> (int)($countMap[$k]  ?? 0), $labels);
$amountData = array_map(fn($k)=> (float)($amountMap[$k] ?? 0), $labels);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title>品牌消费饼图</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- 与其它页面一致：本地 Tabler -->
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
<script src="/style/tabler.min.js"></script>

  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .chart-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    @media (max-width: 576px){
      .form-check { margin-bottom: .25rem; }
    }
  </style>

  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels"></script>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（右侧用户操作） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">品牌消费饼图</span>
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
              <h2 class="page-title">品牌消费饼图</h2>
              <div class="text-secondary">按时间范围与数据源生成次数与金额占比；支持仅显示 Top N。</div>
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
              <form method="get" class="row g-3" id="filterForm">
                <div class="col-6 col-md-3">
                  <label class="form-label">起始日期</label>
                  <input type="date" name="start" value="<?= htmlspecialchars($startDate) ?>" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label">结束日期</label>
                  <input type="date" name="end" value="<?= htmlspecialchars($endDate) ?>" class="form-control">
                </div>
                <div class="col-12 col-md-3">
                  <label class="form-label">数据源</label>
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="source[]" value="drink" id="drink"
                           <?= in_array('drink', $selectedSources, true) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="drink">饮品</label>
                  </div>
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="source[]" value="takeout" id="takeout"
                           <?= in_array('takeout', $selectedSources, true) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="takeout">外卖</label>
                  </div>
                </div>

                <!-- 新增：TopN 控件 -->
                <div class="col-12 col-md-3">
                  <label class="form-label">仅显示 Top</label>
                  <div class="d-flex align-items-center gap-2">
                    <div class="form-check form-switch mb-0">
                      <input class="form-check-input" type="checkbox" id="top_enable" name="top_enable" value="1" <?= $topEnable ? 'checked' : '' ?>>
                      <label class="form-check-label" for="top_enable">启用</label>
                    </div>
                    <input type="number" class="form-control" name="top_n" id="top_n" min="1" step="1" value="<?= (int)$topN ?>" style="max-width:100px">
                  </div>
                  <div class="form-text">按金额降序取前 N，剩余汇总为“其它”。</div>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary">生成图表</button>
                  <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                </div>

                <!-- 如需切换即提交，可取消注释：
                <script>document.currentScript.previousElementSibling.querySelectorAll('input,select').forEach(el=>el.addEventListener('change',()=>el.form.submit()));</script> -->
              </form>
            </div>
          </div>

          <!-- 图表卡片 -->
          <div class="card">
            <div class="card-body">
              <?php if ($labels): ?>
                <div class="row">
                  <div class="col-md-6 mb-4">
                    <h5 class="text-center">品牌消费次数分布</h5>
                    <div class="chart-wrap">
                      <canvas id="countChart" height="420"></canvas>
                    </div>
                  </div>
                  <div class="col-md-6 mb-4">
                    <h5 class="text-center">品牌消费金额分布</h5>
                    <div class="chart-wrap">
                      <canvas id="amountChart" height="420"></canvas>
                    </div>
                  </div>
                </div>
              <?php else: ?>
                <div class="alert alert-info mb-0">所选条件下暂无数据。</div>
              <?php endif; ?>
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
    // TopN 启用时才允许输入 N
    (function(){
      const toggle = document.getElementById('top_enable');
      const inputN = document.getElementById('top_n');
      function sync(){
        inputN.disabled = !toggle.checked;
      }
      toggle.addEventListener('change', sync);
      sync();
    })();

    <?php if ($labels): ?>
    Chart.register(ChartDataLabels);

    const labels     = <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>;
    const countData  = <?= json_encode($countData) ?>;
    const amountData = <?= json_encode($amountData) ?>;

    function makeFormatter(dataArr, isMoney=false) {
      const total = dataArr.reduce((a,b)=>a+b,0);
      return (value, ctx) => {
        const label = ctx.chart.data.labels[ctx.dataIndex];
        const percent = total>0 ? (value/total*100).toFixed(1) : '0.0';
        const valText = isMoney ? `￥${Number(value).toFixed(2)}` : value;
        return `${label}: ${valText} (${percent}%)`;
      };
    }
    function makeTooltipFormatter(dataArr, isMoney=false) {
      const total = dataArr.reduce((a,b)=>a+b,0);
      return (tooltipItem) => {
        const label = tooltipItem.label;
        const value = tooltipItem.raw;
        const percent = total>0 ? (value/total*100).toFixed(1) : '0.0';
        const valText = isMoney ? `￥${Number(value).toFixed(2)}` : value;
        return `${label}: ${valText} (${percent}%)`;
      };
    }
    function renderPieChart(ctxId, dataArr, title, isMoney=false) {
      const ctx = document.getElementById(ctxId).getContext('2d');
      new Chart(ctx, {
        type: 'pie',
        data: {
          labels,
          datasets: [{
            data: dataArr,
            backgroundColor: labels.map((_,i)=>`hsl(${(i*45)%360},70%,70%)`)
          }]
        },
        options: {
          responsive: true,
          plugins: {
            datalabels: {
              formatter: makeFormatter(dataArr, isMoney),
              font: { size: 12 },
              color: '#000'
            },
            tooltip: {
              callbacks: { label: makeTooltipFormatter(dataArr, isMoney) }
            },
            legend: { position: 'bottom' },
            title: { display: true, text: title }
          }
        },
        plugins: [ChartDataLabels]
      });
    }

    renderPieChart('countChart',  countData,  '品牌消费次数分布', false);
    renderPieChart('amountChart', amountData, '品牌消费金额分布', true);
    <?php endif; ?>
  </script>
</body>
</html>
