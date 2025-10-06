<?php
session_start();
require 'auth.php';
require 'log_visitor.php';
require 'db.php';
date_default_timezone_set('Asia/Shanghai');

// 获取所有年份
$yearRows = $pdo->query("
    SELECT DISTINCT YEAR(purchase_date) AS y FROM (
        SELECT purchase_date FROM drink_records
        UNION ALL
        SELECT purchase_date FROM takeout_records
        UNION ALL
        SELECT purchase_date FROM daily_records
    ) AS all_dates
    ORDER BY y DESC
")->fetchAll(PDO::FETCH_COLUMN);

$currentYear = date('Y');
$selectedYear = $_GET['year'] ?? $currentYear;
$whereClause = $selectedYear === 'all' ? '' : "WHERE YEAR(purchase_date) = $selectedYear";

// 月度合计
$query = "
    SELECT '饮品' AS category, DATE_FORMAT(purchase_date, '%Y-%m') AS ym, SUM(price) AS total
    FROM drink_records $whereClause
    GROUP BY DATE_FORMAT(purchase_date, '%Y-%m')
    UNION ALL
    SELECT '外卖', DATE_FORMAT(purchase_date, '%Y-%m'), SUM(price)
    FROM takeout_records $whereClause
    GROUP BY DATE_FORMAT(purchase_date, '%Y-%m')
    UNION ALL
    SELECT '日常', DATE_FORMAT(purchase_date, '%Y-%m'), SUM(price)
    FROM daily_records $whereClause
    GROUP BY DATE_FORMAT(purchase_date, '%Y-%m')
";
$rows = $pdo->query($query)->fetchAll();

$monthly = [];
foreach ($rows as $row) {
    $ym = $row['ym'];
    $category = $row['category'];
    $total = (float)$row['total'];
    if (!isset($monthly[$ym])) {
        $monthly[$ym] = ['饮品' => 0, '外卖' => 0, '日常' => 0];
    }
    $monthly[$ym][$category] = $total;
}
krsort($monthly);

// 日报与月报模块
function getStats($pdo, $table, $type, $value) {
    $field = $type === 'date' ? "DATE(purchase_date)" : "DATE_FORMAT(purchase_date, '%Y-%m')";
    $stmt = $pdo->prepare("SELECT COUNT(*) AS count, SUM(price) AS total, AVG(price) AS avg_price 
                           FROM $table WHERE $field = ?");
    $stmt->execute([$value]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$thisMonth = date('Y-m');
$lastMonth = date('Y-m', strtotime('first day of last month'));
$tables = [
    ['drink_records', '饮品', true],
    ['takeout_records', '外卖', true],
    ['daily_records', '日常消费', false]
];
$summary = [
    '今日' => ['key' => $today, 'type' => 'date'],
    '昨日' => ['key' => $yesterday, 'type' => 'date'],
    '本月' => ['key' => $thisMonth, 'type' => 'month'],
    '上月' => ['key' => $lastMonth, 'type' => 'month'],
];

// ——预算与本月支出
$budget = ['drink'=>0,'takeout'=>0,'daily'=>0,'total'=>0];
try {
    $b = $pdo->query("SELECT total_budget, drink_budget, takeout_budget, daily_budget FROM budgets WHERE id = 1")->fetch();
    if ($b) {
        $budget['drink']   = (float)$b['drink_budget'];
        $budget['takeout'] = (float)$b['takeout_budget'];
        $budget['daily']   = (float)$b['daily_budget'];
        $budget['total']   = round($budget['drink']+$budget['takeout']+$budget['daily'],2);
    }
} catch(Throwable $e){}

function getMonthSum($pdo,$table,$ym){
    $stmt=$pdo->prepare("SELECT SUM(price) FROM $table WHERE DATE_FORMAT(purchase_date,'%Y-%m')=?");
    $stmt->execute([$ym]);
    return (float)$stmt->fetchColumn();
}
$spent = [
  'drink'=>getMonthSum($pdo,'drink_records',$thisMonth),
  'takeout'=>getMonthSum($pdo,'takeout_records',$thisMonth),
  'daily'=>getMonthSum($pdo,'daily_records',$thisMonth)
];
$spent['total']=round($spent['drink']+$spent['takeout']+$spent['daily'],2);

function budgetRow($label,$bgt,$use){
    $bgt=(float)$bgt;$use=(float)$use;
    $isOver=false;$remainText='';$cls='';$progress=null;$percent=null;
    if($bgt<=0){
        if($use>0){$isOver=true;$remainText='超出 '.number_format($use,2).' 元';$cls='text-danger';$progress=100;}
        else{$remainText='—';$cls='text-muted';}
    }else{
        $remain=$bgt-$use;
        $ratioUsed=max(0.0,min(1.0,$use/$bgt));
        $progress=round($ratioUsed*100);
        if($remain<0){$isOver=true;$remainAbs=abs($remain);
            $remainText='超出 '.number_format($remainAbs,2).' 元';$cls='text-danger';$progress=100;$percent=($remainAbs/$bgt)*100;}
        else{$remainPct=$remain/$bgt;
            if($remainPct>0.5)$cls='text-success';elseif($remainPct<=0.2)$cls='text-warning';
            $remainText='剩余 '.number_format($remain,2).' 元';$percent=$remainPct*100;}
    }
    return ['label'=>$label,'budget'=>number_format($bgt,2),'used'=>number_format($use,2),
            'remainText'=>$remainText,'cls'=>$cls,'progress'=>$progress,'isOver'=>$isOver,'percent'=>$percent];
}
$rowsBudget=[budgetRow('饮品',$budget['drink'],$spent['drink']),
             budgetRow('外卖',$budget['takeout'],$spent['takeout']),
             budgetRow('日常',$budget['daily'],$spent['daily']),
             budgetRow('合计',$budget['total'],$spent['total'])];
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
<meta charset="UTF-8">
<title>记账首页</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/style/tabler.min.css">
<link rel="stylesheet" href="theme.css">
<style>
.container-tight{max-width:1100px;margin:0 auto;}
.table-responsive{overflow-x:auto;-webkit-overflow-scrolling:touch;}
.budget-card thead th{position:sticky;top:0;z-index:1;background:var(--tblr-bg-surface,#fff);}
html[data-bs-theme="dark"] .budget-card thead th{background:rgba(255,255,255,.04);}
html[data-bs-theme="dark"] .table,
html[data-bs-theme="dark"] .table-striped,
html[data-bs-theme="dark"] .card-table{
  --tblr-table-bg-type:none !important;
  --tblr-table-striped-bg:transparent !important;
}
html[data-bs-theme="dark"] .table-hover>tbody>tr:hover{
  --tblr-table-hover-bg:rgba(255,255,255,.06);--tblr-table-hover-color:inherit;
}
html[data-bs-theme="dark"] .table{--tblr-border-color:rgba(255,255,255,.12);}
.progress-thin{height:6px;}
</style>
</head>
<body>
<div class="page">
<header class="navbar navbar-expand-md d-print-none">
  <div class="container-tight d-flex align-items-center">
    <a class="navbar-brand" href="index.php"><span class="navbar-brand-text">记账首页</span></a>
    <div class="navbar-nav flex-row ms-auto"><?php include 'header_user.php'; ?></div>
  </div>
</header>

<div class="page-wrapper">
<div class="page-header">
  <div class="container-tight">
    <h2 class="page-title">账单汇总</h2>
    <div class="text-secondary">快速查看预算使用与日/月度统计，支持按年份筛选。</div>
  </div>
</div>

<div class="page-body"><div class="container-tight">

<!-- 快捷入口 -->
<div class="mb-2 d-flex flex-wrap gap-2">
  <a href="drink_index.php" class="btn btn-primary">☕饮品</a>
  <a href="takeout_index.php" class="btn btn-success">🍱外卖</a>
  <a href="daily_index.php" class="btn btn-warning">🛒日常</a>
  <a href="budget_settings.php" class="btn btn-info">💰预算设置</a>
</div>
<div class="mb-2 d-flex flex-wrap gap-2">
  <a href="chart_selector.php" class="btn btn-info">📊柱形图</a>
  <a href="brand_pie_chart.php" class="btn btn-info">⭕饼图</a>
  <a href="benford_analysis.php" class="btn btn-info">🔢本福特定律</a>

</div>
<div class="mb-2 d-flex flex-wrap gap-2">

  <a href="daily_report.php" class="btn btn-info">📆日报</a>
  <a href="monthly_report.php" class="btn btn-info">📅月报</a>
    <a href="daily_credit_statement.php" class="btn btn-info">💳信用卡账单预估</a>
</div>

<!-- 本月预算 -->
<div class="card mb-3 budget-card">
  <div class="card-body p-2">
    <h6 class="mb-2 text-center"" >本月预算与剩余（<?=htmlspecialchars($thisMonth)?>）</h6>
    <div class="table-responsive">
      <table class="table table-sm table-bordered text-center align-middle mb-2">
        <thead class="table-light">
          <tr><th>类目</th><th>预算</th><th>已用</th><th>剩余 / 超出</th></tr>
        </thead>
        <tbody>
          <?php foreach($rowsBudget as $rb): ?>
          <tr>
            <td><?=$rb['label']?></td>
            <td>￥<?=$rb['budget']?></td>
            <td>￥<?=$rb['used']?></td>
            <td class="text-start">
              <span class="<?=$rb['cls']?> fw-semibold"><?=$rb['remainText']?>
                <?php if($rb['percent']!==null): $pct=rtrim(rtrim(number_format($rb['percent'],1),'0'),'.');?>
                  <small class="ms-1">（<?=$pct?>%）</small><?php endif;?>
              </span>
              <?php if($rb['label']!=='合计' && $rb['progress']!==null && $budget[str_replace(['饮品','外卖','日常'],['drink','takeout','daily'],$rb['label'])]>0): 
                $prog=$rb['progress'];$barClass='bg-info';
                if($rb['isOver']){$barClass='bg-danger';$prog=100;}
                else if($prog>=80)$barClass='bg-warning';else if($prog<50)$barClass='bg-success';?>
                <div class="progress progress-thin mt-1">
                  <div class="progress-bar <?=$barClass?>" style="width:<?=$prog?>%"></div>
                </div>
              <?php endif;?>
            </td>
          </tr>
          <?php endforeach;?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- 日报与月报 -->
<div class="row gx-3 gy-3 mb-3">
<?php foreach($summary as $title=>$info): ?>
<div class="col-12 col-md-6">
  <div class="card summary-card h-100">
    <div class="card-body p-2">
      <h6 class="text-center mb-2"><?=$title?>（<?=$info['key']?>）</h6>
      <div class="table-responsive">
      <table class="table table-sm table-bordered text-center mb-0">
        <thead class="table-light"><tr><th>模块</th><th>次数</th><th>总金额</th><th>均价</th></tr></thead>
        <tbody>
        <?php $sumCount=0;$sumTotal=0;
        foreach($tables as [$table,$label,$hasAvg]):
          $row=getStats($pdo,$table,$info['type'],$info['key']);
          $count=(int)($row['count']??0);$total=(float)($row['total']??0);$avg=(float)($row['avg_price']??0);
          $sumCount+=$count;$sumTotal+=$total;?>
          <tr><td><?=$label?></td><td><?=$count?></td><td><?=number_format($total,2)?></td><td><?=$hasAvg?number_format($avg,2):'-'?></td></tr>
        <?php endforeach;?>
        <tr class="table-secondary fw-bold"><td>合计</td><td><?=$sumCount?></td><td><?=number_format($sumTotal,2)?></td><td>-</td></tr>
        </tbody>
      </table>
      </div>
    </div>
  </div>
</div>
<?php endforeach;?>
</div>

<!-- 年份筛选 -->
<form method="get" class="mb-3">
  <label class="form-label me-2">筛选年份：</label>
  <select name="year" class="form-select" style="width:auto;display:inline-block" onchange="this.form.submit()">
    <?php foreach($yearRows as $y): ?><option value="<?=$y?>" <?=$selectedYear==$y?'selected':''?>><?=$y?> 年</option><?php endforeach;?>
    <option value="all" <?=$selectedYear==='all'?'selected':''?>>全部年份</option>
  </select>
</form>

<!-- 月度汇总 -->
<div class="table-responsive">
<table class="table table-bordered table-striped text-center align-middle">
  <thead class="table-secondary"><tr><th>月份</th><th>饮品</th><th>外卖</th><th>日常</th><th>总计</th></tr></thead>
  <tbody>
  <?php foreach($monthly as $ym=>$data): ?>
  <tr>
    <td><?=$ym?></td>
    <td><?=number_format($data['饮品'],2)?></td>
    <td><?=number_format($data['外卖'],2)?></td>
    <td><?=number_format($data['日常'],2)?></td>
    <td class="fw-bold"><?=number_format($data['饮品']+$data['外卖']+$data['日常'],2)?></td>
  </tr>
  <?php endforeach;?>
  </tbody>
</table>
</div>

</div></div><!-- page-body -->
</div><!-- page-wrapper -->
</div><!-- page -->
<script src="/style/tabler.min.js"></script>
</body>
</html>
