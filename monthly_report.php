<?php
// ----------------------------------------------------
// 月报查看 + 一键发送邮件（无邮件预览，修复支付方式 Top5 报错）
// 保存为 monthly_report.php
// ----------------------------------------------------
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require __DIR__ . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

date_default_timezone_set('Asia/Shanghai');

// ---------------- 邮件配置 ----------------
$config = $pdo->query("SELECT * FROM email_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

// ---------------- 获取所有“有记录的年月” ----------------
$ymRows = $pdo->query("
  SELECT ym FROM (
    SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS ym FROM drink_records
    UNION
    SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS ym FROM takeout_records
    UNION
    SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS ym FROM daily_records
  ) t
  WHERE ym IS NOT NULL AND ym <> ''
  GROUP BY ym
  ORDER BY ym DESC
")->fetchAll(PDO::FETCH_COLUMN);

if (!$ymRows) {
  // 无数据时也允许打开页面，但提供一个占位月份
  $ymRows = [date('Y-m')];
}

// --- 从 ymRows 生成“可选年份 -> 可选月份”映射 ---
$years = []; // ['2025' => ['08','07',...], ...]
foreach ($ymRows as $ym) {
  [$y, $m] = explode('-', $ym);
  if (!isset($years[$y])) $years[$y] = [];
  if (!in_array($m, $years[$y], true)) $years[$y][] = $m;
}
// 月份倒序、年份倒序
foreach ($years as $y => $ms) { rsort($ms, SORT_STRING); }
$yearKeysDesc = array_keys($years);
rsort($yearKeysDesc, SORT_STRING);

// --- 默认年 / 月：当前月份（若无数据则取最新有数据的月份） ---
$defaultYm = date('Y-m');
if (!in_array($defaultYm, $ymRows, true)) {
  $defaultYear  = $yearKeysDesc[0];
  $defaultMonth = $years[$defaultYear][0];
} else {
  [$defaultYear, $defaultMonth] = explode('-', $defaultYm);
}

// --- 读取请求选项（GET 用于切换；POST 用于发送后回显） ---
$reqYear  = $_GET['year']  ?? $_POST['year']  ?? $defaultYear;
$reqMonth = $_GET['month'] ?? $_POST['month'] ?? $defaultMonth;

if (!isset($years[$reqYear])) { $reqYear = $defaultYear; }
$monthsForYear = $years[$reqYear] ?? [$defaultMonth];
if (!in_array($reqMonth, $monthsForYear, true)) { $reqMonth = $monthsForYear[0] ?? $defaultMonth; }

$selectedYm = sprintf('%04d-%02d', (int)$reqYear, (int)$reqMonth);

// ---------------- 公用工具 ----------------
function monthRange(string $ym): array {
  $start = $ym . '-01';
  $end   = date('Y-m-t', strtotime($start));
  return [$start, $end];
}
function monthSum(PDO $pdo, string $table, string $start, string $end): float {
  $stmt = $pdo->prepare("SELECT SUM(price) FROM {$table} WHERE purchase_date BETWEEN ? AND ?");
  $stmt->execute([$start, $end]);
  return (float)$stmt->fetchColumn();
}

/**
 * 预算元信息（用于邮件里的预算块）
 */
function calcRemainMeta(float $budget, float $used): array {
  $remain = round($budget - $used, 2);

  if ($budget <= 0) {
    if ($used > 0) {
      return [
        'status'     => 'over_nobudget',
        'chip_text'  => '超出 100%+',
        'remain_text'=> '超出 ' . number_format($used, 2) . ' 元',
        'bar_width'  => 0,
        'color'      => '#dc3545',
      ];
    }
    return [
      'status'     => 'none',
      'chip_text'  => '—',
      'remain_text'=> '—',
      'bar_width'  => 0,
      'color'      => '#6c757d',
    ];
  }

  if ($remain < 0) {
    $overPct = min(999, round(abs($remain) / $budget * 100, 1));
    $overPctTxt = rtrim(rtrim(number_format($overPct, 1), '0'), '.');
    return [
      'status'     => 'over',
      'chip_text'  => '超出 ' . $overPctTxt . '%',
      'remain_text'=> '超出 ' . number_format(abs($remain), 2) . ' 元',
      'bar_width'  => 0,
      'color'      => '#dc3545',
    ];
  }

  $remainPct = round($remain / $budget * 100, 1);
  $remainPctTxt = rtrim(rtrim(number_format($remainPct, 1), '0'), '.');
  $color = ($remainPct > 50) ? '#198754' : (($remainPct <= 20) ? '#ffc107' : '#0d6efd');

  return [
    'status'     => 'ok',
    'chip_text'  => '剩余 ' . $remainPctTxt . '%',
    'remain_text'=> '剩余 ' . number_format($remain, 2) . ' 元',
    'bar_width'  => (int)round(max(0, min(100, $remainPct))),
    'color'      => $color,
  ];
}
function budgetRowHtml(string $label, float $budgetVal, float $usedVal, array $meta): string {
  $budgetFmt = number_format($budgetVal, 2);
  $usedFmt   = number_format($usedVal, 2);
  $chipTxt   = htmlspecialchars($meta['chip_text']);
  $barW      = max(0, min(100, (int)$meta['bar_width']));
  $barColor  = $meta['color'];
  $remainTxt = htmlspecialchars($meta['remain_text']);

  return
    "<tr>" .
      "<td>{$label}</td>" .
      "<td>￥{$budgetFmt}</td>" .
      "<td>￥{$usedFmt}</td>" .
      "<td class='text-center'>" .
        "<span class='badge rounded-pill' style='background:#f1f3f5;color:#000;'>{$chipTxt}</span>" .
        "<div class='bar-bg mt-1'><span class='bar-fill' style='width: {$barW}%; background: {$barColor};'></span></div>" .
        "<div class='mt-1 fw-semibold' style='color: {$barColor};'>{$remainTxt}</div>" .
      "</td>" .
    "</tr>";
}

// ---------------- 读取预算（budgets 表 id=1） ----------------
$budget = ['drink'=>0.0,'takeout'=>0.0,'daily'=>0.0,'total'=>0.0];
try {
  $b = $pdo->query("SELECT total_budget, drink_budget, takeout_budget, daily_budget FROM budgets WHERE id = 1")->fetch();
  if ($b) {
    $budget['drink']   = (float)$b['drink_budget'];
    $budget['takeout'] = (float)$b['takeout_budget'];
    $budget['daily']   = (float)$b['daily_budget'];
    $budget['total']   = round($budget['drink'] + $budget['takeout'] + $budget['daily'], 2);
  }
} catch (Throwable $e) { /* 忽略无表 */ }

// ---------------- 构建邮件 HTML（复用你现有的风格） ----------------
function buildEmailHtml(PDO $pdo, string $ym, array $budget): string {
  [$monthStart, $monthEnd] = monthRange($ym);

  $modules = [
    ['table'=>'drink_records','label'=>'饮品','include_avg'=>true],
    ['table'=>'takeout_records','label'=>'外卖','include_avg'=>true],
    ['table'=>'daily_records','label'=>'日常消费','include_avg'=>false],
  ];
  $results = []; $totalSum = 0.0;
  foreach ($modules as $mod) {
    $stmt = $pdo->prepare("
      SELECT COUNT(*) AS count, SUM(price) AS total, AVG(price) AS avg_price
      FROM {$mod['table']}
      WHERE purchase_date BETWEEN ? AND ?
    ");
    $stmt->execute([$monthStart, $monthEnd]);
    $row = $stmt->fetch();
    $count = (int)($row['count'] ?? 0);
    $sum   = (float)($row['total'] ?? 0);
    $avg   = (float)($row['avg_price'] ?? 0);
    $totalSum += $sum;

    $results[] = ['模块'=>$mod['label'],'次数'=>$count,'总额_f'=>number_format($sum,2),'均价_f'=>$mod['include_avg']?number_format($avg,2):null];
  }

  // 饮品品牌
  $stmt = $pdo->prepare("
    SELECT b.name AS brand, COUNT(*) AS count, SUM(r.price) AS total
    FROM drink_records r
    JOIN drink_brands b ON r.brand_id = b.id
    WHERE r.purchase_date BETWEEN ? AND ?
    GROUP BY r.brand_id ORDER BY total DESC
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $drinkBrands = $stmt->fetchAll();
  $drinkTotalCount  = $drinkBrands ? array_sum(array_column($drinkBrands,'count')) : 0;
  $drinkTotalAmount = $drinkBrands ? array_sum(array_column($drinkBrands,'total')) : 0.0;

  // 外卖店铺
  $stmt = $pdo->prepare("
    SELECT s.name AS shop, COUNT(*) AS count, SUM(r.price) AS total
    FROM takeout_records r
    JOIN takeout_shops s ON r.shop_id = s.id
    WHERE r.purchase_date BETWEEN ? AND ?
    GROUP BY r.shop_id ORDER BY total DESC
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $takeoutShops = $stmt->fetchAll();
  $shopTotalCount  = $takeoutShops ? array_sum(array_column($takeoutShops,'count')) : 0;
  $shopTotalAmount = $takeoutShops ? array_sum(array_column($takeoutShops,'total')) : 0.0;

  // 平台 Top5
  $stmt = $pdo->prepare("
    SELECT p.name AS name, COUNT(*) AS count, SUM(r.price) AS total
    FROM daily_records r
    LEFT JOIN daily_platforms p ON r.platform_id = p.id
    WHERE r.purchase_date BETWEEN ? AND ?
    GROUP BY r.platform_id ORDER BY total DESC LIMIT 5
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $platforms = $stmt->fetchAll();
  $platformTotalCount  = $platforms ? array_sum(array_column($platforms,'count')) : 0;
  $platformTotalAmount = $platforms ? array_sum(array_column($platforms,'total')) : 0.0;

  // 方式 Top5
  $stmt = $pdo->prepare("
    SELECT m.name AS name, COUNT(*) AS count, SUM(r.price) AS total
    FROM daily_records r
    LEFT JOIN daily_methods m ON r.method_id = m.id
    WHERE r.purchase_date BETWEEN ? AND ?
    GROUP BY r.method_id ORDER BY total DESC LIMIT 5
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $methods = $stmt->fetchAll();

  // Top10 & 明细
  $stmt = $pdo->prepare("
    SELECT r.purchase_date, c.name AS channel, p.name AS platform, m.name AS method, r.remark, r.price
    FROM daily_records r
    LEFT JOIN daily_channels  c ON r.channel_id  = c.id
    LEFT JOIN daily_platforms p ON r.platform_id = p.id
    LEFT JOIN daily_methods   m ON r.method_id   = m.id
    WHERE r.purchase_date BETWEEN ? AND ?
    ORDER BY r.price DESC LIMIT 10
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $top10 = $stmt->fetchAll();

  $stmt = $pdo->prepare("
    SELECT r.purchase_date, c.name AS channel, p.name AS platform, m.name AS method, r.remark, r.price
    FROM daily_records r
    LEFT JOIN daily_channels  c ON r.channel_id  = c.id
    LEFT JOIN daily_platforms p ON r.platform_id = p.id
    LEFT JOIN daily_methods   m ON r.method_id   = m.id
    WHERE r.purchase_date BETWEEN ? AND ?
    ORDER BY r.purchase_date ASC
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $details = $stmt->fetchAll();

  // 预算执行
  $used = [
    'drink'   => monthSum($pdo,'drink_records',  $monthStart,$monthEnd),
    'takeout' => monthSum($pdo,'takeout_records',$monthStart,$monthEnd),
    'daily'   => monthSum($pdo,'daily_records',  $monthStart,$monthEnd),
  ];
  $used['total'] = round($used['drink'] + $used['takeout'] + $used['daily'], 2);

  $blocks = [
    '饮品' => calcRemainMeta($budget['drink'],   $used['drink']),
    '外卖' => calcRemainMeta($budget['takeout'], $used['takeout']),
    '日常' => calcRemainMeta($budget['daily'],   $used['daily']),
    '合计' => calcRemainMeta($budget['total'],   $used['total']),
  ];

  $style = <<<CSS
  <style>
    body{margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,"Noto Sans",sans-serif;color:#212529;line-height:1.35;}
    .wrap{max-width:820px;margin:0 auto;padding:16px}
    table.tbl{width:100%;border-collapse:collapse;table-layout:fixed;border:1px solid #dee2e6}
    .tbl th,.tbl td{border:1px solid #dee2e6;padding:8px 10px;font-size:14px;text-align:center;vertical-align:middle;white-space:nowrap;overflow:hidden}
    .tbl th{background:#f8f9fa;font-weight:600}
    .muted{color:#6c757d;font-size:13px}
    .bar-bg{width:100%;height:8px;background:#e9ecef;border-radius:4px;overflow:hidden;display:block}
    .bar-fill{height:100%;display:block}
    @media (max-width:480px){.wrap{padding:12px}.tbl th,.tbl td{padding:6px 8px;font-size:13px}h2{font-size:18px;margin:0 0 8px}h3{font-size:16px;margin:12px 0 8px}}
  </style>
  CSS;

  $headMeta = "<meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1'>";
  $html  = "<html><head>{$headMeta}{$style}</head><body><div class='wrap'>";
  $html .= "<h2>📆 {$ym} 消费月报</h2><div class='muted'>统计区间：{$monthStart} ～ {$monthEnd}</div><hr>";

  $budgetRowsHtml =
    budgetRowHtml('饮品', $budget['drink'],   $used['drink'],   $blocks['饮品']) .
    budgetRowHtml('外卖', $budget['takeout'], $used['takeout'], $blocks['外卖']) .
    budgetRowHtml('日常', $budget['daily'],   $used['daily'],   $blocks['日常']) .
    budgetRowHtml('合计', $budget['total'],   $used['total'],   $blocks['合计']);

  $html .= "<h3>📊 预算执行概览</h3>";
  $html .= "<table class='tbl'><thead><tr><th>模块</th><th>本月预算</th><th>本月已用</th><th>剩余/超出 百分比 &amp; 说明</th></tr></thead><tbody>{$budgetRowsHtml}</tbody></table><br>";

  foreach ($results as $r) {
    $mod=$r['模块']; $cnt=(int)$r['次数']; $sum_f=$r['总额_f']; $avg_f=$r['均价_f'];
    $html .= "<p><strong>【{$mod}】</strong> 共 {$cnt} 笔，合计：￥{$sum_f}".($avg_f!==null?"，均价：￥{$avg_f}":"")."</p>";
  }
  $html .= "<p><strong>💰 总计消费：</strong>￥".number_format($totalSum,2)."</p><hr>";

  // 饮品品牌
  $html .= "<h3>🍹 饮品品牌消费统计</h3>";
  $html .= "<table class='tbl'><thead><tr><th>品牌</th><th>次数</th><th>次数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
  foreach ($drinkBrands as $b) {
    $brand=htmlspecialchars($b['brand']); $c=(int)$b['count']; $t=(float)$b['total'];
    $pctC=$drinkTotalCount?round($c/$drinkTotalCount*100,1):0; $pctT=$drinkTotalAmount?round($t/$drinkTotalAmount*100,1):0;
    $html .= "<tr><td>{$brand}</td><td>{$c}</td><td>{$pctC}%</td><td>￥".number_format($t,2)."</td><td>{$pctT}%</td></tr>";
  }
  $html .= "</tbody></table><br>";

  // 外卖店铺
  $html .= "<h3>🍱 外卖店铺消费统计</h3>";
  $html .= "<table class='tbl'><thead><tr><th>店铺</th><th>次数</th><th>次数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
  foreach ($takeoutShops as $s) {
    $shop=htmlspecialchars($s['shop']); $c=(int)$s['count']; $t=(float)$s['total'];
    $pctC=$shopTotalCount?round($c/$shopTotalCount*100,1):0; $pctT=$shopTotalAmount?round($t/$shopTotalAmount*100,1):0;
    $html .= "<tr><td>{$shop}</td><td>{$c}</td><td>{$pctC}%</td><td>￥".number_format($t,2)."</td><td>{$pctT}%</td></tr>";
  }
  $html .= "</tbody></table><br>";

  // 平台 Top5
  $html .= "<h3>💳 支付平台 Top 5</h3>";
  $html .= "<table class='tbl'><thead><tr><th>平台</th><th>笔数</th><th>笔数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
  foreach ($platforms as $p) {
    $name=htmlspecialchars($p['name']); $c=(int)$p['count']; $t=(float)$p['total'];
    $pctC=$platformTotalCount?round($c/$platformTotalCount*100,1):0; $pctT=$platformTotalAmount?round($t/$platformTotalAmount*100,1):0;
    $html .= "<tr><td>{$name}</td><td>{$c}</td><td>{$pctC}%</td><td>￥".number_format($t,2)."</td><td>{$pctT}%</td></tr>";
  }
  $html .= "</tbody></table><br>";

  // 方式 Top5
  $html .= "<h3>💰 支付方式 Top 5</h3>";
  $html .= "<table class='tbl'><thead><tr><th>方式</th><th>笔数</th><th>笔数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
  foreach ($methods as $m) {
    $name=htmlspecialchars($m['name']); $c=(int)$m['count']; $t=(float)$m['total'];
    // 在邮件中直接就地计算占比，避免依赖外部变量
    $methodTotalCount  = array_sum(array_column($methods, 'count')) ?: 0;
    $methodTotalAmount = array_sum(array_column($methods, 'total')) ?: 0;
    $pctC=$methodTotalCount?round($c/$methodTotalCount*100,1):0;
    $pctT=$methodTotalAmount?round($t/$methodTotalAmount*100,1):0;
    $html .= "<tr><td>{$name}</td><td>{$c}</td><td>{$pctC}%</td><td>￥".number_format($t,2)."</td><td>{$pctT}%</td></tr>";
  }
  $html .= "</tbody></table><br>";

  // Top10
  $html .= "<h3>🏆 日常消费 Top 10</h3>";
  $html .= "<table class='tbl'><thead><tr><th>时间</th><th>渠道</th><th>平台</th><th>方式</th><th>备注</th><th>金额</th></tr></thead><tbody>";
  foreach ($top10 as $row) {
    $html .= "<tr><td>{$row['purchase_date']}</td><td>".htmlspecialchars($row['channel']??'')."</td><td>".htmlspecialchars($row['platform']??'')."</td><td>".htmlspecialchars($row['method']??'')."</td><td>".htmlspecialchars($row['remark']??'')."</td><td>￥".number_format($row['price'],2)."</td></tr>";
  }
  $html .= "</tbody></table><br>";

  // 明细
  $html .= "<h3>📋 全部日常消费明细</h3>";
  $html .= "<table class='tbl'><thead><tr><th>时间</th><th>渠道</th><th>平台</th><th>方式</th><th>备注</th><th>金额</th></tr></thead><tbody>";
  foreach ($details as $row) {
    $html .= "<tr><td>{$row['purchase_date']}</td><td>".htmlspecialchars($row['channel']??'')."</td><td>".htmlspecialchars($row['platform']??'')."</td><td>".htmlspecialchars($row['method']??'')."</td><td>".htmlspecialchars($row['remark']??'')."</td><td>￥".number_format($row['price'],2)."</td></tr>";
  }
  $html .= "</tbody></table>";

  $html .= "</div></body></html>";
  return $html;
}

// ---------------- 是否点击“发送” ----------------
$flash = ['type'=>null,'msg'=>null];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'send') {
  if (!$config) {
    $flash = ['type'=>'danger','msg'=>'❌ 未找到邮件配置信息，请先在 email_settings 配置 SMTP。'];
  } else {
    try {
      $emailHtml = buildEmailHtml($pdo, $selectedYm, $budget);
      $mail = new PHPMailer(true);
      $mail->isSMTP();
      $mail->Host       = $config['smtp_host'];
      $mail->SMTPAuth   = true;
      $mail->Username   = $config['smtp_user'];
      $mail->Password   = $config['smtp_password'];
      $mail->SMTPSecure = $config['smtp_secure'];
      $mail->Port       = (int)$config['smtp_port'];
      $mail->CharSet    = 'UTF-8';
      $mail->setFrom($config['from_email'], $config['from_name'] ?: $config['from_email']);
      $mail->addAddress($config['to_email']);
      $mail->isHTML(true);
      $mail->Subject = "📊 {$selectedYm} 消费月报（含预算执行、各模块统计与明细）";
      $mail->Body    = $emailHtml;
      $mail->send();
      $flash = ['type'=>'success','msg'=>"✅ 月报已发送至 {$config['to_email']}"];
    } catch (Exception $e) {
      $flash = ['type'=>'danger','msg'=>"❌ 邮件发送失败：".htmlspecialchars($mail->ErrorInfo)];
    }
  }
}

// ---------------- 生成“查看用”的数据块（表格渲染） ----------------
[$monthStart, $monthEnd] = monthRange($selectedYm);

// 汇总模块
$modules = [
  ['table' => 'drink_records',  'label' => '饮品',    'include_avg' => true],
  ['table' => 'takeout_records','label' => '外卖',    'include_avg' => true],
  ['table' => 'daily_records',  'label' => '日常消费', 'include_avg' => false],
];
$results = []; $totalSum = 0.0;
foreach ($modules as $mod) {
  $stmt = $pdo->prepare("
    SELECT COUNT(*) AS count, SUM(price) AS total, AVG(price) AS avg_price
    FROM {$mod['table']}
    WHERE purchase_date BETWEEN ? AND ?
  ");
  $stmt->execute([$monthStart, $monthEnd]);
  $row = $stmt->fetch();
  $sum = (float)($row['total'] ?? 0);
  $totalSum += $sum;
  $results[] = [
    '模块' => $mod['label'],
    '次数' => (int)($row['count'] ?? 0),
    '总额' => number_format($sum, 2),
    '均价' => $mod['include_avg'] ? number_format((float)($row['avg_price'] ?? 0), 2) : null
  ];
}

// 饮品品牌
$stmt = $pdo->prepare("
  SELECT b.name AS brand, COUNT(*) AS count, SUM(r.price) AS total
  FROM drink_records r
  JOIN drink_brands b ON r.brand_id = b.id
  WHERE r.purchase_date BETWEEN ? AND ?
  GROUP BY r.brand_id
  ORDER BY total DESC
");
$stmt->execute([$monthStart, $monthEnd]);
$brands = $stmt->fetchAll(PDO::FETCH_ASSOC);
$brandTotalCount  = array_sum(array_column($brands, 'count')) ?: 0;
$brandTotalAmount = array_sum(array_column($brands, 'total')) ?: 0;

// 外卖店铺
$stmt = $pdo->prepare("
  SELECT s.name AS shop, COUNT(*) AS count, SUM(r.price) AS total
  FROM takeout_records r
  JOIN takeout_shops s ON r.shop_id = s.id
  WHERE r.purchase_date BETWEEN ? AND ?
  GROUP BY r.shop_id
  ORDER BY total DESC
");
$stmt->execute([$monthStart, $monthEnd]);
$shops = $stmt->fetchAll(PDO::FETCH_ASSOC);
$shopTotalCount  = array_sum(array_column($shops, 'count')) ?: 0;
$shopTotalAmount = array_sum(array_column($shops, 'total')) ?: 0;

// 支付平台 Top5
$stmt = $pdo->prepare("
  SELECT p.name AS name, COUNT(*) AS count, SUM(r.price) AS total
  FROM daily_records r
  LEFT JOIN daily_platforms p ON r.platform_id = p.id
  WHERE r.purchase_date BETWEEN ? AND ?
  GROUP BY r.platform_id
  ORDER BY total DESC
  LIMIT 5
");
$stmt->execute([$monthStart, $monthEnd]);
$platforms = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 支付方式 Top5
$stmt = $pdo->prepare("
  SELECT m.name AS name, COUNT(*) AS count, SUM(r.price) AS total
  FROM daily_records r
  LEFT JOIN daily_methods m ON r.method_id = m.id
  WHERE r.purchase_date BETWEEN ? AND ?
  GROUP BY r.method_id
  ORDER BY total DESC
  LIMIT 5
");
$stmt->execute([$monthStart, $monthEnd]);
$methods = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Top10（当月）
$stmt = $pdo->prepare("
  SELECT r.purchase_date, c.name AS channel, p.name AS platform, m.name AS method, r.remark, r.price
  FROM daily_records r
  LEFT JOIN daily_channels  c ON r.channel_id  = c.id
  LEFT JOIN daily_platforms p ON r.platform_id = p.id
  LEFT JOIN daily_methods   m ON r.method_id   = m.id
  WHERE r.purchase_date BETWEEN ? AND ?
  ORDER BY r.price DESC
  LIMIT 10
");
$stmt->execute([$monthStart, $monthEnd]);
$top10 = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 明细
$stmt = $pdo->prepare("
  SELECT r.purchase_date, c.name AS channel, p.name AS platform, m.name AS method, r.remark, r.price
  FROM daily_records r
  LEFT JOIN daily_channels  c ON r.channel_id  = c.id
  LEFT JOIN daily_platforms p ON r.platform_id = p.id
  LEFT JOIN daily_methods   m ON r.method_id   = m.id
  WHERE r.purchase_date BETWEEN ? AND ?
  ORDER BY r.purchase_date ASC
");
$stmt->execute([$monthStart, $monthEnd]);
$details = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($selectedYm) ?> 消费月报</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight { max-width: 1100px; margin: 0 auto; }
    .table-tight { table-layout: auto; width: 100%; }
    .table-responsive-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    @media (max-width: 576px){
      .table-tight th, .table-tight td { white-space: nowrap; }
    }
    @media print {
      body * { visibility: hidden !important; }
      #report-container, #report-container * { visibility: visible !important; }
      #report-container {
        position: absolute !important;
        left: 0; top: 0; width: 100% !important;
        padding: 0 !important; margin: 0 !important;
      }
      .card { border: none !important; box-shadow: none !important; }
      body, table, th, td { font-size: 10px !important; }
    }
  </style>
</head>
<body>
  <div class="page">
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text"><?= htmlspecialchars($selectedYm) ?> 消费月报</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php include 'header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper" id="report-container">
      <div class="page-header d-print-none">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">消费月报</h2>
              <div class="text-secondary">选择有数据的年月查看当月报告；点击按钮直接发送该月月报到预设邮箱。</div>
            </div>
            <div class="col-auto">
              <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-secondary">返回首页</a>
                <button onclick="window.print()" class="btn btn-primary">打印</button>
              </div>
            </div>
          </div>

          <?php if ($flash['type']): ?>
            <div class="mt-2 alert alert-<?= $flash['type'] ?>"><?= $flash['msg'] ?></div>
          <?php endif; ?>

          <div class="row g-2 align-items-end mt-2">
            <div class="col">
              <!-- 切换年月（GET 刷新） -->
              <form method="get" class="row g-2">
                <div class="col-auto">
                  <label for="year" class="form-label mb-1">年份</label>
                  <select id="year" name="year" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($yearKeysDesc as $y): ?>
                      <option value="<?= htmlspecialchars($y) ?>" <?= $y == $reqYear ? 'selected' : '' ?>><?= htmlspecialchars($y) ?> 年</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-auto">
                  <label for="month" class="form-label mb-1">月份</label>
                  <select id="month" name="month" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($monthsForYear as $m): ?>
                      <option value="<?= htmlspecialchars($m) ?>" <?= $m == $reqMonth ? 'selected' : '' ?>><?= htmlspecialchars($m) ?> 月</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-auto">
                  <div class="form-text">当前：<?= htmlspecialchars($selectedYm) ?></div>
                </div>
              </form>
            </div>

            <div class="col-auto">
              <!-- 一键发送（POST，不显示预览） -->
              <form method="post" class="d-flex gap-2">
                <input type="hidden" name="do" value="send">
                <input type="hidden" name="year"  value="<?= htmlspecialchars($reqYear) ?>">
                <input type="hidden" name="month" value="<?= htmlspecialchars($reqMonth) ?>">
                <button type="submit" class="btn btn-success" <?= $config ? '' : 'disabled' ?>>
                  ✉️ 发送到邮箱<?= $config ? '（'.htmlspecialchars($config['to_email']).'）' : '' ?>
                </button>
              </form>
            </div>
          </div>

        </div>
      </div>

      <!-- 报告正文 -->
      <div class="page-body">
        <div class="container-tight" id="report">
          <!-- 标题卡片 -->
          <div class="card card-md mb-3">
            <div class="card-body">
              <h2 class="m-0">📊 <?= htmlspecialchars($selectedYm) ?> 消费月报</h2>
              <div class="text-secondary">统计区间：<?= htmlspecialchars($monthStart) ?> ～ <?= htmlspecialchars($monthEnd) ?></div>
            </div>
          </div>

          <!-- 各模块汇总 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">📌 各模块汇总</h3>
            </div>
            <div class="card-body">
              <ul class="mb-2">
                <?php foreach ($results as $r): ?>
                  <li>
                    <strong><?= htmlspecialchars($r['模块']) ?></strong>：
                    <?= (int)$r['次数'] ?> 笔，￥<?= htmlspecialchars($r['总额']) ?>
                    <?= $r['均价'] !== null ? "（均价：￥".htmlspecialchars($r['均价'])."）" : '' ?>
                  </li>
                <?php endforeach; ?>
              </ul>
              <p class="mb-0"><strong>💰 总消费：</strong>￥<?= number_format($totalSum, 2) ?></p>
            </div>
          </div>

          <!-- 饮品品牌 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">🍹 饮品品牌统计</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr><th>品牌</th><th>次数</th><th>次数占比</th><th class="text-end">金额</th><th>金额占比</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($brands as $b): ?>
                      <tr>
                        <td><?= htmlspecialchars($b['brand']) ?></td>
                        <td><?= (int)$b['count'] ?></td>
                        <td><?= $brandTotalCount ? round($b['count'] / $brandTotalCount * 100, 1) . '%' : '0%' ?></td>
                        <td class="text-end">￥<?= number_format((float)$b['total'], 2) ?></td>
                        <td><?= $brandTotalAmount ? round($b['total'] / $brandTotalAmount * 100, 1) . '%' : '0%' ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$brands): ?>
                      <tr><td colspan="5" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- 外卖店铺 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">🍱 外卖店铺统计</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr><th>店铺</th><th>次数</th><th>次数占比</th><th class="text-end">金额</th><th>金额占比</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($shops as $s): ?>
                      <tr>
                        <td><?= htmlspecialchars($s['shop']) ?></td>
                        <td><?= (int)$s['count'] ?></td>
                        <td><?= $shopTotalCount ? round($s['count'] / $shopTotalCount * 100, 1) . '%' : '0%' ?></td>
                        <td class="text-end">￥<?= number_format((float)$s['total'], 2) ?></td>
                        <td><?= $shopTotalAmount ? round($s['total'] / $shopTotalAmount * 100, 1) . '%' : '0%' ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$shops): ?>
                      <tr><td colspan="5" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- 支付平台 Top5 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">💳 支付平台 Top5</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr><th>平台</th><th>笔数</th><th>笔数占比</th><th class="text-end">金额</th><th>金额占比</th></tr>
                  </thead>
                  <tbody>
                    <?php
                      $pCount = array_sum(array_column($platforms, 'count')) ?: 0;
                      $pAmt   = array_sum(array_column($platforms, 'total')) ?: 0;
                      foreach ($platforms as $p):
                    ?>
                      <tr>
                        <td><?= htmlspecialchars($p['name']) ?></td>
                        <td><?= (int)$p['count'] ?></td>
                        <td><?= $pCount ? round($p['count'] / $pCount * 100, 1) . '%' : '0%' ?></td>
                        <td class="text-end">￥<?= number_format((float)$p['total'], 2) ?></td>
                        <td><?= $pAmt ? round($p['total'] / $pAmt * 100, 1) . '%' : '0%' ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$platforms): ?>
                      <tr><td colspan="5" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- 支付方式 Top5（修复变量未定义与语法错误） -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">💰 支付方式 Top5</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr><th>方式</th><th>笔数</th><th>笔数占比</th><th class="text-end">金额</th><th>金额占比</th></tr>
                  </thead>
                  <tbody>
<?php
  // 先在 PHP 中计算汇总（避免使用未定义的 $methodTotalCount/$methodTotalAmount）
  $mCount = array_sum(array_column($methods, 'count')) ?: 0;
  $mAmt   = array_sum(array_column($methods, 'total')) ?: 0;

  foreach ($methods as $m):
?>
                    <tr>
                      <td><?= htmlspecialchars($m['name']) ?></td>
                      <td><?= (int)$m['count'] ?></td>
                      <td><?= $mCount ? round($m['count'] / $mCount * 100, 1) . '%' : '0%' ?></td>
                      <td class="text-end">￥<?= number_format((float)$m['total'], 2) ?></td>
                      <td><?= $mAmt ? round($m['total'] / $mAmt * 100, 1) . '%' : '0%' ?></td>
                    </tr>
<?php endforeach; ?>

<?php if (!$methods): ?>
                    <tr><td colspan="5" class="text-secondary text-center">无记录</td></tr>
<?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- Top10 -->
          <div class="card card-md mb-3">
            <div class="card-header">
              <h3 class="card-title">🏆 Top10 消费记录（当月）</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr><th>时间</th><th>渠道</th><th>平台</th><th>方式</th><th>备注</th><th class="text-end">金额</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($top10 as $row): ?>
                      <tr>
                        <td><?= htmlspecialchars($row['purchase_date']) ?></td>
                        <td><?= htmlspecialchars($row['channel'] ?? '') ?></td>
                        <td><?= htmlspecialchars($row['platform'] ?? '') ?></td>
                        <td><?= htmlspecialchars($row['method'] ?? '') ?></td>
                        <td><?= htmlspecialchars($row['remark'] ?? '') ?></td>
                        <td class="text-end">￥<?= number_format((float)$row['price'], 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$top10): ?>
                      <tr><td colspan="6" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- 全部明细 -->
          <div class="card card-md">
            <div class="card-header">
              <h3 class="card-title">📋 全部日常消费明细（当月）</h3>
            </div>
            <div class="card-body">
              <div class="table-responsive-wrapper">
                <table class="table table-vcenter card-table table-tight">
                  <thead>
                    <tr><th>时间</th><th>渠道</th><th>平台</th><th>方式</th><th>备注</th><th class="text-end">金额</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($details as $row): ?>
                      <tr>
                        <td><?= htmlspecialchars($row['purchase_date']) ?></td>
                        <td><?= htmlspecialchars($row['channel'] ?? '') ?></td>
                        <td><?= htmlspecialchars($row['platform'] ?? '') ?></td>
                        <td><?= htmlspecialchars($row['method'] ?? '') ?></td>
                        <td><?= htmlspecialchars($row['remark'] ?? '') ?></td>
                        <td class="text-end">￥<?= number_format((float)$row['price'], 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$details): ?>
                      <tr><td colspan="6" class="text-secondary text-center">无记录</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

        </div><!-- /.container-tight -->
      </div><!-- /.page-body -->
    </div><!-- /.page-wrapper -->
  </div><!-- /.page -->

  <script src="/style/tabler.min.js"></script>
</body>
</html>
