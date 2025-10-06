<?php
require __DIR__ . '/db.php';
require 'auth_app.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require __DIR__ . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

date_default_timezone_set('Asia/Shanghai');

$yesterday = date('Y-m-d', strtotime('-1 day'));
$thisMonth = date('Y-m'); // 本月
$monthStart = date('Y-m-01', strtotime($yesterday)); // 本月起始
$monthEndForReport = $yesterday; // 统计到“昨日”为止

// 获取邮件配置
$stmt = $pdo->query("SELECT * FROM email_settings WHERE id = 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$config) {
    exit("❌ 未找到邮件配置信息，请先在后台配置。\n");
}

/* ===================== 明细查询函数（去掉时间列；外卖新增渠道） ===================== */
// 饮品：品牌、金额
function getDrinkDetails(PDO $pdo, string $ymd): array {
    $sql = "
      SELECT b.name AS brand, r.price
      FROM drink_records r
      LEFT JOIN drink_brands b ON r.brand_id = b.id
      WHERE DATE(r.purchase_date) = ?
      ORDER BY r.purchase_date ASC
    ";
    $st = $pdo->prepare($sql); $st->execute([$ymd]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
// 外卖：店铺、渠道、金额
function getTakeoutDetails(PDO $pdo, string $ymd): array {
    $sql = "
      SELECT s.name AS shop, ch.name AS channel, r.price
      FROM takeout_records r
      LEFT JOIN takeout_shops     s  ON r.shop_id    = s.id
      LEFT JOIN takeout_channels  ch ON r.channel_id = ch.id
      WHERE DATE(r.purchase_date) = ?
      ORDER BY r.purchase_date ASC
    ";
    $st = $pdo->prepare($sql); $st->execute([$ymd]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
// 日常：渠道、平台、方式、备注、金额
function getDailyDetails(PDO $pdo, string $ymd): array {
    $sql = "
      SELECT
        c.name AS channel,
        p.name AS platform,
        m.name AS method,
        r.remark,
        r.price
      FROM daily_records r
      LEFT JOIN daily_channels  c ON r.channel_id  = c.id
      LEFT JOIN daily_platforms p ON r.platform_id = p.id
      LEFT JOIN daily_methods   m ON r.method_id   = m.id
      WHERE DATE(r.purchase_date) = ?
      ORDER BY r.purchase_date ASC
    ";
    $st = $pdo->prepare($sql); $st->execute([$ymd]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ===================== 昨日汇总 ===================== */
$stmt = $pdo->query("
    SELECT '饮品' AS category, COUNT(*) AS count, SUM(price) AS total FROM drink_records WHERE purchase_date = '$yesterday'
    UNION ALL
    SELECT '外卖', COUNT(*), SUM(price) FROM takeout_records WHERE purchase_date = '$yesterday'
    UNION ALL
    SELECT '日常', COUNT(*), SUM(price) FROM daily_records WHERE purchase_date = '$yesterday'
");
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

$summary = [
    '饮品' => ['count' => 0, 'total' => 0],
    '外卖' => ['count' => 0, 'total' => 0],
    '日常' => ['count' => 0, 'total' => 0],
];
foreach ($data as $row) {
    $summary[$row['category']]['count'] = (int)$row['count'];
    $summary[$row['category']]['total'] = round($row['total'] ?? 0, 2);
}
$totalAmount = $summary['饮品']['total'] + $summary['外卖']['total'] + $summary['日常']['total'];
$totalCount  = $summary['饮品']['count'] + $summary['外卖']['count'] + $summary['日常']['count'];

// 预先格式化（避免在 heredoc 中调用函数）
$drinkCount      = $summary['饮品']['count'];
$drinkTotalFmt   = number_format($summary['饮品']['total'], 2);
$takeCount       = $summary['外卖']['count'];
$takeTotalFmt    = number_format($summary['外卖']['total'], 2);
$dailyCount      = $summary['日常']['count'];
$dailyTotalFmt   = number_format($summary['日常']['total'], 2);
$totalCountFmt   = $totalCount;
$totalAmountFmt  = number_format($totalAmount, 2);

/* ===================== 读取预算 ===================== */
$budget = ['drink' => 0.0, 'takeout' => 0.0, 'daily' => 0.0, 'total' => 0.0];
try {
    $b = $pdo->query("SELECT total_budget, drink_budget, takeout_budget, daily_budget FROM budgets WHERE id = 1")->fetch();
    if ($b) {
        $budget['drink']   = (float)$b['drink_budget'];
        $budget['takeout'] = (float)$b['takeout_budget'];
        $budget['daily']   = (float)$b['daily_budget'];
        $budget['total']   = round($budget['drink'] + $budget['takeout'] + $budget['daily'], 2);
    }
} catch (Throwable $e) {
    // budgets 表不存在时，预算视为 0
}

/* ===================== 本月(至昨日)各模块已用 ===================== */
function monthUsed($pdo, $table, $startDate, $endDate) {
    $stmt = $pdo->prepare("SELECT SUM(price) FROM $table WHERE purchase_date >= ? AND purchase_date <= ?");
    $stmt->execute([$startDate, $endDate]);
    return (float)$stmt->fetchColumn();
}
$used = [
    'drink'   => monthUsed($pdo, 'drink_records',   $monthStart, $monthEndForReport),
    'takeout' => monthUsed($pdo, 'takeout_records', $monthStart, $monthEndForReport),
    'daily'   => monthUsed($pdo, 'daily_records',   $monthStart, $monthEndForReport),
];
$used['total'] = round($used['drink'] + $used['takeout'] + $used['daily'], 2);

/* ===================== 进度/颜色计算（剩余百分比） ===================== */
function calcRemainMeta($budget, $used) {
    $remain = round($budget - $used, 2);
    $over = $remain < 0;
    if ($budget <= 0) {
        if ($used > 0) {
            return [
                'remain' => -$used, 'remain_text' => '超出 ' . number_format($used, 2) . ' 元',
                'remain_pct' => 0, 'bar_width' => 0, 'color' => '#dc3545', 'status' => 'over'
            ];
        }
        return ['remain' => 0, 'remain_text' => '—', 'remain_pct' => 0, 'bar_width' => 0, 'color' => '#6c757d', 'status' => 'none'];
    }

    $remainPct = max(0, $remain / $budget); // 0~1
    $barWidth = intval(round($remainPct * 100));

    if ($over) {
        $color = '#dc3545'; // red
        $text  = '超出 ' . number_format(abs($remain), 2) . ' 元';
        $barWidth = 0;
        $remainPctNum = 0;
        $status = 'over';
    } else {
        if ($remainPct > 0.5) {
            $color = '#198754'; // green
        } elseif ($remainPct <= 0.2) {
            $color = '#ffc107'; // yellow
        } else {
            $color = '#0d6efd'; // blue
        }
        $text = '剩余 ' . number_format($remain, 2) . ' 元';
        $remainPctNum = intval(round($remainPct * 100));
        $status = 'ok';
    }
    return [
        'remain' => $remain,
        'remain_text' => $text,
        'remain_pct' => $remainPctNum, // 0~100
        'bar_width' => $barWidth,      // 0~100
        'color' => $color,
        'status' => $status,
    ];
}

$blocks = [
    '饮品' => calcRemainMeta($budget['drink'],   $used['drink']),
    '外卖' => calcRemainMeta($budget['takeout'], $used['takeout']),
    '日常' => calcRemainMeta($budget['daily'],   $used['daily']),
    '合计' => calcRemainMeta($budget['total'],   $used['total']),
];

/* ===================== 样式 ===================== */
$style = <<<CSS
<style>
  html,body{margin:0;padding:0}
  body{
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,"Noto Sans",sans-serif;
    color:#212529; line-height:1.35;
  }
  .wrap{max-width:720px;margin:0 auto;padding:16px;}
  h2{margin:0 0 10px 0;}
  .muted{color:#6c757d;font-size:13px;}
  .card{border:1px solid #e5e7eb;border-radius:8px;margin:16px 0;}
  .card-hd{padding:12px 16px;border-bottom:1px solid #e5e7eb;background:#f8f9fa;}
  .card-bd{padding:12px 16px;}

  /* 统一表格：固定布局 + 不换行 + 居中 */
  table.tbl{
    width:100%;
    border-collapse:collapse;
    table-layout:fixed;
    border:1px solid #dee2e6;
  }
  .tbl th,.tbl td{
    border:1px solid #dee2e6;
    padding:8px 10px;
    font-size:14px;
    text-align:center;
    vertical-align:middle;
    white-space:nowrap;
    overflow:hidden;
  }
  .tbl th{background:#f8f9fa;font-weight:600}

  .left{text-align:left;}
  .right{text-align:right;}
  .num{font-variant-numeric:tabular-nums}

  .bar-bg{width:100%;height:8px;background:#e9ecef;border-radius:4px;overflow:hidden;display:block;margin-top:6px;}
  .bar-fill{height:100%;display:block;}
  .chip{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;background:#f1f3f5;color:#000;}

  /* 单行明细：省略号 */
  .one-line td{white-space:nowrap; overflow:hidden; text-overflow:ellipsis}

  /* 小屏优化 */
  @media only screen and (max-width:480px){
    .wrap{padding:12px}
    .tbl th,.tbl td{padding:6px 8px;font-size:13px}
    h2{font-size:18px;margin:0 0 8px}
    .chip{font-size:11px;padding:1px 6px}
  }

  /* 防止 iOS/Gmail 强制链接样式 */
  a[x-apple-data-detectors]{color:inherit !important;text-decoration:none !important}
  u + #body a{color:inherit !important;text-decoration:none !important}
</style>
CSS;

/* ===================== 昨日汇总表 ===================== */
$yesterdayTable = <<<HTML
<div class="card">
  <div class="card-hd"><strong>📅 昨日消费日报（{$yesterday}）</strong></div>
  <div class="card-bd">
    <table class="tbl">
      <thead><tr><th>模块</th><th>笔数</th><th>金额</th></tr></thead>
      <tbody>
        <tr><td>饮品</td><td>{$drinkCount}</td><td class="right">¥{$drinkTotalFmt}</td></tr>
        <tr><td>外卖</td><td>{$takeCount}</td><td class="right">¥{$takeTotalFmt}</td></tr>
        <tr><td>日常</td><td>{$dailyCount}</td><td class="right">¥{$dailyTotalFmt}</td></tr>
        <tr><th>合计</th><th>{$totalCountFmt}</th><th class="right">¥{$totalAmountFmt}</th></tr>
      </tbody>
    </table>
  </div>
</div>
HTML;

/* ===================== 昨日明细块（去掉时间列；外卖新增渠道） ===================== */
$detailsDrink   = getDrinkDetails($pdo, $yesterday);
$detailsTakeout = getTakeoutDetails($pdo, $yesterday);
$detailsDaily   = getDailyDetails($pdo, $yesterday);

function renderDrinkDetails(array $rows, string $date): string {
    $html = "<div class=\"card\">
      <div class=\"card-hd\"><strong>☕ 饮品明细（{$date}）</strong></div>
      <div class=\"card-bd\">
        <table class=\"tbl one-line\">
          <thead><tr>
            <th style=\"width:70%\">品牌</th>
            <th style=\"width:30%\">金额</th>
          </tr></thead><tbody>";
    if ($rows) {
        foreach ($rows as $r) {
            $brand = htmlspecialchars($r['brand'] ?? '');
            $price = number_format((float)$r['price'], 2);
            $html .= "<tr>
              <td>{$brand}</td>
              <td class=\"right num\">¥{$price}</td>
            </tr>";
        }
    } else {
        $html .= "<tr><td colspan=\"2\" class=\"muted\">无记录</td></tr>";
    }
    $html .= "</tbody></table></div></div>";
    return $html;
}
function renderTakeoutDetails(array $rows, string $date): string {
    $html = "<div class=\"card\">
      <div class=\"card-hd\"><strong>🍱 外卖明细（{$date}）</strong></div>
      <div class=\"card-bd\">
        <table class=\"tbl one-line\">
          <thead><tr>
            <th style=\"width:45%\">店铺</th>
            <th style=\"width:25%\">渠道</th>
            <th style=\"width:30%\">金额</th>
          </tr></thead><tbody>";
    if ($rows) {
        foreach ($rows as $r) {
            $shop    = htmlspecialchars($r['shop'] ?? '');
            $channel = htmlspecialchars($r['channel'] ?? '');
            $price   = number_format((float)$r['price'], 2);
            $html .= "<tr>
              <td>{$shop}</td>
              <td>{$channel}</td>
              <td class=\"right num\">¥{$price}</td>
            </tr>";
        }
    } else {
        $html .= "<tr><td colspan=\"3\" class=\"muted\">无记录</td></tr>";
    }
    $html .= "</tbody></table></div></div>";
    return $html;
}
function renderDailyDetails(array $rows, string $date): string {
    $html = "<div class=\"card\">
      <div class=\"card-hd\"><strong>🛒 日常明细（{$date}）</strong></div>
      <div class=\"card-bd\">
        <table class=\"tbl one-line\">
          <thead><tr>
            <th style=\"width:18%\">渠道</th>
            <th style=\"width:18%\">平台</th>
            <th style=\"width:18%\">方式</th>
            <th style=\"width:36%\">备注</th>
            <th style=\"width:10%\">金额</th>
          </tr></thead><tbody>";
    if ($rows) {
        foreach ($rows as $r) {
            $ch  = htmlspecialchars($r['channel']  ?? '');
            $pf  = htmlspecialchars($r['platform'] ?? '');
            $md  = htmlspecialchars($r['method']   ?? '');
            $rmk = htmlspecialchars($r['remark']   ?? '');
            $price = number_format((float)$r['price'], 2);
            $html .= "<tr>
              <td>{$ch}</td>
              <td>{$pf}</td>
              <td>{$md}</td>
              <td class=\"left\">{$rmk}</td>
              <td class=\"right num\">¥{$price}</td>
            </tr>";
        }
    } else {
        $html .= "<tr><td colspan=\"5\" class=\"muted\">无记录</td></tr>";
    }
    $html .= "</tbody></table></div></div>";
    return $html;
}

$detailsHtml =
    renderDrinkDetails($detailsDrink, $yesterday) .
    renderTakeoutDetails($detailsTakeout, $yesterday) .
    renderDailyDetails($detailsDaily, $yesterday);

/* ===================== 预算块 ===================== */
function blockRowHtml($label, $budgetVal, $usedVal, $meta) {
    $budgetFmt = number_format((float)$budgetVal, 2);
    $usedFmt   = number_format((float)$usedVal, 2);
    $remainTxt = htmlspecialchars($meta['remain_text']);
    $pctTxt    = $meta['remain_pct'] . '%';  // 数字百分比（剩余）
    $barW      = max(0, min(100, (int)$meta['bar_width']));
    $barColor  = $meta['color'];
    return "
      <tr>
        <td>{$label}</td>
        <td class=\"right\">¥{$budgetFmt}</td>
        <td class=\"right\">¥{$usedFmt}</td>
        <td style=\"text-align:center;\">
          <span class=\"chip\">剩余 {$pctTxt}</span>
          <div class=\"bar-bg\"><span class=\"bar-fill\" style=\"width: {$barW}%; background: {$barColor};\"></span></div>
          <div style=\"margin-top:4px; color: {$barColor}; font-weight:600;\">{$remainTxt}</div>
        </td>
      </tr>
    ";
}

$rowsHtml =
    blockRowHtml('饮品', $budget['drink'],   $used['drink'],   $blocks['饮品']) .
    blockRowHtml('外卖', $budget['takeout'], $used['takeout'], $blocks['外卖']) .
    blockRowHtml('日常', $budget['daily'],   $used['daily'],   $blocks['日常']) .
    blockRowHtml('合计', $budget['total'],   $used['total'],   $blocks['合计']);

$monthBudgetCard = <<<HTML
<div class="card">
  <div class="card-hd"><strong>📊 本月预算执行（{$thisMonth}，统计至 {$yesterday}）</strong></div>
  <div class="card-bd">
    <table class="tbl">
      <thead>
        <tr>
          <th>模块</th>
          <th>本月预算</th>
          <th>本月已用</th>
          <th>剩余百分比 &amp; 预算剩余/超出</th>
        </tr>
      </thead>
      <tbody>
        {$rowsHtml}
      </tbody>
    </table>
    <div class="muted" style="margin-top:8px;">
      颜色规则：剩余 &gt; 50% 绿色；剩余 ≤ 20%（含用尽）黄色；超出预算红色；无预算且有支出也视为超出。
    </div>
  </div>
</div>
HTML;

$headMeta = "<meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1'>";

/* ===================== HTML 邮件体 ===================== */
$html = <<<HTML
<!doctype html>
<html>
<head>
{$headMeta}
{$style}
</head>
<body id="body">
  <div class="wrap">
    <h2>每日消费报告</h2>
    <div class="muted">本报告自动生成，请勿直接回复。</div>
    {$yesterdayTable}
    {$detailsHtml}
    {$monthBudgetCard}
  </div>
</body>
</html>
HTML;

/* ===================== 文本版（备用） ===================== */
$text = "📅 昨日消费日报（{$yesterday}）\n"
      . "饮品：{$summary['饮品']['count']} 笔，¥" . number_format($summary['饮品']['total'], 2) . "\n"
      . "外卖：{$summary['外卖']['count']} 笔，¥" . number_format($summary['外卖']['total'], 2) . "\n"
      . "日常：{$summary['日常']['count']} 笔，¥" . number_format($summary['日常']['total'], 2) . "\n"
      . "合计：{$totalCount} 笔，¥" . number_format($totalAmount, 2) . "\n\n"
      . "📊 本月预算执行（{$thisMonth}，至 {$yesterday}）\n"
      . "饮品：预算 ¥" . number_format($budget['drink'],2) . "，已用 ¥" . number_format($used['drink'],2) . "，" . $blocks['饮品']['remain_text'] . "（剩余 " . $blocks['饮品']['remain_pct'] . "%）\n"
      . "外卖：预算 ¥" . number_format($budget['takeout'],2) . "，已用 ¥" . number_format($used['takeout'],2) . "，" . $blocks['外卖']['remain_text'] . "（剩余 " . $blocks['外卖']['remain_pct'] . "%）\n"
      . "日常：预算 ¥" . number_format($budget['daily'],2) . "，已用 ¥" . number_format($used['daily'],2) . "，" . $blocks['日常']['remain_text'] . "（剩余 " . $blocks['日常']['remain_pct'] . "%）\n"
      . "合计：预算 ¥" . number_format($budget['total'],2) . "，已用 ¥" . number_format($used['total'],2) . "，" . $blocks['合计']['remain_text'] . "（剩余 " . $blocks['合计']['remain_pct'] . "%）\n";

/* ===================== 发送邮件 ===================== */
try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['smtp_user'];
    $mail->Password = $config['smtp_password'];
    $mail->SMTPSecure = $config['smtp_secure'];
    $mail->Port = (int)$config['smtp_port'];
    $mail->CharSet = 'UTF-8';

    $mail->setFrom($config['from_email'], $config['from_name'] ?: $config['from_email']);
    $mail->addAddress($config['to_email']);
    $mail->Subject = "📅 昨日消费日报 - {$yesterday}";

    // HTML + 纯文本
    $mail->isHTML(true);
    $mail->Body    = $html;
    $mail->AltBody = $text;

    $mail->send();

    echo "✅ 消费日报发送成功：{$yesterday}\n";
} catch (Exception $e) {
    echo "❌ 发送失败：" . htmlspecialchars($mail->ErrorInfo) . "\n";
}
