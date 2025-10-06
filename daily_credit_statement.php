<?php
// daily_credit_statement.php  — 信用卡账单统计（按名称包含“信用卡”识别）
declare(strict_types=1);
session_start();
require __DIR__.'/auth.php';
require __DIR__.'/db.php';
date_default_timezone_set('Asia/Shanghai');

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// ---- 自动探测列名：从候选里选第一个存在的 ----
function pickCol(PDO $pdo, string $table, array $candidates): ?string {
  $in  = implode("','", array_map(fn($x)=>strtolower($x), $candidates));
  $sql = "
    SELECT LOWER(COLUMN_NAME) AS c
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = :t
      AND LOWER(COLUMN_NAME) IN ('$in')
    LIMIT 1
  ";
  $st = $pdo->prepare($sql);
  $st->execute([':t'=>$table]);
  $c = $st->fetchColumn();
  return $c ? $c : null;
}

// 你的真实表名
$TABLE_RECORDS = 'daily_records';
$TABLE_METHODS = 'daily_methods';

// 探测关键字段（记录表）
$COL_AMOUNT    = pickCol($pdo, $TABLE_RECORDS, ['amount','money','price','total','amt','cost']);
$COL_DATE      = pickCol($pdo, $TABLE_RECORDS, ['spend_date','purchase_date','record_date','date','created_at']);
$COL_METHOD_FK = pickCol($pdo, $TABLE_RECORDS, ['method_id','payment_method_id','pay_method_id','daily_method_id']);

$missing = [];
if (!$COL_AMOUNT)    $missing[] = '金额列（如 amount/money/price/total/cost）';
if (!$COL_DATE)      $missing[] = '日期列（如 purchase_date/spend_date/record_date）';
if (!$COL_METHOD_FK) $missing[] = '支付方式外键列（如 method_id/payment_method_id）';
if ($missing) {
  http_response_code(500);
  echo '字段探测失败：缺少 '.implode('、', $missing).'。请在文件顶部把候选名补充完整或手动指定。';
  exit;
}

// —— 取“信用卡”付款方式（名称包含“信用卡”）——
$likeCC = '%信用卡%';
$stCards = $pdo->prepare("SELECT id, name, billing_day FROM $TABLE_METHODS WHERE name LIKE :k ORDER BY name ASC, id ASC");
$stCards->execute([':k'=>$likeCC]);
$cards = $stCards->fetchAll(PDO::FETCH_ASSOC);

// 账单周期函数（半开区间 [start, nextStart)）
function credit_cycle_bounds(string $ymd, int $billDay): array {
  $d = new DateTimeImmutable($ymd);
  $y = (int)$d->format('Y'); $m = (int)$d->format('m');
  $start = (new DateTimeImmutable("$y-$m-01"))
    ->setDate($y,$m, min($billDay,(int)$d->format('t')))->setTime(0,0,0);
  if ($d < $start) {
    $p = $start->modify('-1 month');
    $start = $p->setDate((int)$p->format('Y'), (int)$p->format('m'), min($billDay,(int)$p->format('t')))->setTime(0,0,0);
  }
  $next = $start->modify('+1 month');
  $next = $next->setDate((int)$next->format('Y'),(int)$next->format('m'),min($billDay,(int)$next->format('t')))->setTime(0,0,0);
  return [$start->format('Y-m-d'), $next->format('Y-m-d')];
}
function credit_cycle_bounds_by_label(string $billMonth, int $billDay): array {
  $d = DateTimeImmutable::createFromFormat('Y-m-d', $billMonth.'-01') ?: new DateTimeImmutable('first day of this month');
  $y=(int)$d->format('Y'); $m=(int)$d->format('m');
  $start=(new DateTimeImmutable("$y-$m-01"))->setDate($y,$m,min($billDay,(int)$d->format('t')))->setTime(0,0,0);
  $next=$start->modify('+1 month'); $next=$next->setDate((int)$next->format('Y'),(int)$next->format('m'),min($billDay,(int)$next->format('t')))->setTime(0,0,0);
  return [$start->format('Y-m-d'), $next->format('Y-m-d')];
}

// 读取筛选
$cardId    = isset($_GET['card_id']) && $_GET['card_id']!=='' ? (int)$_GET['card_id'] : null;
$billMonth = trim($_GET['bill_month'] ?? '');
$export    = isset($_GET['export']) && $_GET['export']==='csv';

// 默认账单月
if ($billMonth === '') {
  $today = (new DateTimeImmutable('today'))->format('Y-m-d');
  $billDayForGuess = 15;
  if ($cardId) {
    $st = $pdo->prepare("SELECT billing_day FROM $TABLE_METHODS WHERE id = :id");
    $st->execute([':id'=>$cardId]);
    $billDayForGuess = (int)($st->fetchColumn() ?: 15);
  }
  [$s,$e] = credit_cycle_bounds($today, $billDayForGuess);
  $billMonth = substr($s,0,7);
}

$rangeStart = $rangeEndEx = null;

if ($cardId) {
  // 单卡
  $st = $pdo->prepare("SELECT name, billing_day FROM $TABLE_METHODS WHERE id = :id AND name LIKE :k");
  $st->execute([':id'=>$cardId, ':k'=>$likeCC]);
  $card = $st->fetch(PDO::FETCH_ASSOC);
  if (!$card) { http_response_code(404); exit('未找到该信用卡付款方式（名称需包含“信用卡”）'); }
  $billDay = (int)($card['billing_day'] ?? 0);
  if ($billDay <= 0) exit('该信用卡未设置账单日，请先在“信用卡账单日管理”中设置。');

  [$rangeStart,$rangeEndEx] = credit_cycle_bounds_by_label($billMonth, $billDay);

  // 明细
  $sql = "
    SELECT *
    FROM $TABLE_RECORDS
    WHERE $COL_METHOD_FK = :pm
      AND $COL_DATE >= :s
      AND $COL_DATE <  :e
    ORDER BY $COL_DATE ASC, id ASC
  ";
  $st = $pdo->prepare($sql);
  $st->execute([':pm'=>$cardId, ':s'=>$rangeStart, ':e'=>$rangeEndEx]);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  // 汇总
  $sumSql = "SELECT SUM($COL_AMOUNT) FROM $TABLE_RECORDS WHERE $COL_METHOD_FK=:pm AND $COL_DATE>=:s AND $COL_DATE<:e";
  $sumSt = $pdo->prepare($sumSql);
  $sumSt->execute([':pm'=>$cardId, ':s'=>$rangeStart, ':e'=>$rangeEndEx]);
  $total = (float)($sumSt->fetchColumn() ?: 0);

  if ($export) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="credit_statement_'.$cardId.'_'.$billMonth.'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['日期','金额','备注','渠道','平台','支付方式ID','记录ID']);
    foreach ($rows as $r) {
      fputcsv($out, [
        $r[$COL_DATE],
        $r[$COL_AMOUNT],
        $r['remark']      ?? '',
        $r['channel_id']  ?? '',
        $r['platform_id'] ?? '',
        $r[$COL_METHOD_FK],
        $r['id']          ?? '',
      ]);
    }
    fclose($out); exit;
  }
} else {
  // 全部信用卡汇总
  $cardsWithCycle = [];
  foreach ($cards as $c) {
    $bd = (int)($c['billing_day'] ?? 0);
    if ($bd <= 0) continue;
    [$s,$e] = credit_cycle_bounds_by_label($billMonth, $bd);
    $sumSql = "SELECT SUM($COL_AMOUNT) FROM $TABLE_RECORDS WHERE $COL_METHOD_FK=:pm AND $COL_DATE>=:s AND $COL_DATE<:e";
    $sumSt = $pdo->prepare($sumSql);
    $sumSt->execute([':pm'=>$c['id'], ':s'=>$s, ':e'=>$e]);
    $sum = (float)($sumSt->fetchColumn() ?: 0);
    $cardsWithCycle[] = ['id'=>$c['id'],'name'=>$c['name'],'start'=>$s,'end'=>$e,'total'=>$sum];
  }
  if ($export) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="credit_statement_all_'.$billMonth.'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['付款方式','账单周期开始','下期开始(区间上界)','周期合计']);
    foreach ($cardsWithCycle as $c) fputcsv($out, [$c['name'],$c['start'],$c['end'],$c['total']]);
    fclose($out); exit;
  }
}
?>
<!doctype html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>信用卡账单统计</title>
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight{max-width:1100px;margin:0 auto;}
    .table th,.table td{vertical-align:middle;}
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航 -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">信用卡账单统计</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php if (is_file(__DIR__ . '/header_user.php')) include __DIR__ . '/header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper">
      <div class="page-header">
        <div class="container-tight">
          <h2 class="page-title">信用卡账单统计</h2>
          <div class="text-secondary">按账单周期（月）对齐银行账单；支持单卡明细与全部信用卡汇总，CSV 导出。</div>
        </div>
      </div>

      <div class="page-body">
        <div class="container-tight">
          <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-4">
              <label class="form-label">信用卡（付款方式）</label>
              <select name="card_id" class="form-select">
                <option value="">全部信用卡（汇总）</option>
                <?php foreach($cards as $c): ?>
                  <option value="<?= (int)$c['id'] ?>" <?= ($cardId!==null && $cardId===(int)$c['id'])?'selected':'' ?>>
                    <?= h($c['name']) ?><?= $c['billing_day']?('（账单日'.$c['billing_day'].'日）'):'' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">账单月（YYYY-MM）</label>
              <input type="month" name="bill_month" class="form-control" value="<?= h($billMonth) ?>">
            </div>
            <div class="col-md-7 d-flex flex-wrap gap-2">
              <button class="btn btn-primary">查询</button>
              <a class="btn btn-outline-secondary" href="?">重置</a>
              <button class="btn btn-outline-primary" name="export" value="csv">导出 CSV</button>
              <a href="daily_cc_billing_manage.php" class="btn btn-secondary">账单日管理</a>
              <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
            </div>
          </form>

          <?php if ($cardId !== null): ?>
            <div class="card">
              <div class="card-header">
                <div class="card-title">单卡明细 · 周期：<?= h($rangeStart) ?> 至 <?= h($rangeEndEx) ?>（不含右边界）</div>
              </div>
              <div class="card-body">
                <div class="mb-2">本周期合计：<strong><?= number_format($total ?? 0, 2) ?></strong></div>
                <div class="table-responsive">
                  <table class="table table-striped">
                    <thead><tr>
                      <th>日期</th><th>金额</th><th>备注</th><th>渠道</th><th>平台</th><th>ID</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach(($rows ?? []) as $r): ?>
                      <tr>
                        <td><?= h($r[$COL_DATE]) ?></td>
                        <td><?= number_format((float)$r[$COL_AMOUNT], 2) ?></td>
                        <td><?= h($r['remark'] ?? '') ?></td>
                        <td><?= h((string)($r['channel_id']  ?? '')) ?></td>
                        <td><?= h((string)($r['platform_id'] ?? '')) ?></td>
                        <td class="text-muted"><?= (int)($r['id'] ?? 0) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (empty($rows ?? [])): ?>
                      <tr><td colspan="6" class="text-center text-muted">本周期无记录。</td></tr>
                    <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          <?php else: ?>
            <div class="card">
              <div class="card-header">
                <div class="card-title">全部信用卡 · 账单月：<?= h($billMonth) ?></div>
              </div>
              <div class="card-body">
                <div class="table-responsive">
                  <table class="table table-striped">
                    <thead><tr>
                      <th>信用卡</th><th>账单周期开始</th><th>下期开始(区间上界)</th><th class="text-end">周期合计</th>
                    </tr></thead>
                    <tbody>
                    <?php $grand = 0.0; foreach(($cardsWithCycle ?? []) as $c): $grand += (float)$c['total']; ?>
                      <tr>
                        <td><?= h($c['name']) ?></td>
                        <td><?= h($c['start']) ?></td>
                        <td><?= h($c['end']) ?></td>
                        <td class="text-end"><?= number_format((float)$c['total'], 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (empty($cardsWithCycle ?? [])): ?>
                      <tr><td colspan="4" class="text-center text-muted">没有已设置账单日的信用卡付款方式。</td></tr>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                      <tr>
                        <th colspan="3" class="text-end">全部信用卡合计</th>
                        <th class="text-end"><?= number_format($grand ?? 0, 2) ?></th>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </div>
            </div>
          <?php endif; ?>

        </div>
      </div>
    </div>
  </div>
  <script src="/style/tabler.min.js"></script>
</body>
</html>
