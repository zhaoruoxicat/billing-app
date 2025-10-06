<?php
require __DIR__ . '/db.php';
require 'auth_app.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';
require __DIR__ . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

date_default_timezone_set('Asia/Shanghai');

/** 统计月份（上个月整月） */
$month      = date('Y-m', strtotime('first day of last month'));
$monthStart = $month . '-01';
$monthEnd   = date('Y-m-t', strtotime($monthStart)); // 上月最后一天

// 邮箱配置
$stmt = $pdo->query("SELECT * FROM email_settings WHERE id = 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$config) exit("❌ 未找到邮件配置信息。\n");

// --------------------- 模块汇总（上月整月） ---------------------
$modules = [
    ['table' => 'drink_records',   'label' => '饮品',   'include_avg' => true],
    ['table' => 'takeout_records', 'label' => '外卖',   'include_avg' => true],
    ['table' => 'daily_records',   'label' => '日常消费', 'include_avg' => false],
];

$results = [];
$totalSum = 0.0;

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

    $results[] = [
        '模块' => $mod['label'],
        '次数' => $count,
        '总额_f' => number_format($sum, 2),
        '均价_f' => $mod['include_avg'] ? number_format($avg, 2) : null,
    ];
}

// 饮品品牌统计
$stmt = $pdo->prepare("
    SELECT b.name AS brand, COUNT(*) AS count, SUM(r.price) AS total
    FROM drink_records r
    JOIN drink_brands b ON r.brand_id = b.id
    WHERE r.purchase_date BETWEEN ? AND ?
    GROUP BY r.brand_id ORDER BY total DESC
");
$stmt->execute([$monthStart, $monthEnd]);
$drinkBrands = $stmt->fetchAll();
$drinkTotalCount  = $drinkBrands ? array_sum(array_column($drinkBrands, 'count')) : 0;
$drinkTotalAmount = $drinkBrands ? array_sum(array_column($drinkBrands, 'total')) : 0.0;

// 外卖品牌统计
$stmt = $pdo->prepare("
    SELECT s.name AS shop, COUNT(*) AS count, SUM(r.price) AS total
    FROM takeout_records r
    JOIN takeout_shops s ON r.shop_id = s.id
    WHERE r.purchase_date BETWEEN ? AND ?
    GROUP BY r.shop_id ORDER BY total DESC
");
$stmt->execute([$monthStart, $monthEnd]);
$takeoutShops = $stmt->fetchAll();
$shopTotalCount  = $takeoutShops ? array_sum(array_column($takeoutShops, 'count')) : 0;
$shopTotalAmount = $takeoutShops ? array_sum(array_column($takeoutShops, 'total')) : 0.0;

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
$platformTotalCount  = $platforms ? array_sum(array_column($platforms, 'count')) : 0;
$platformTotalAmount = $platforms ? array_sum(array_column($platforms, 'total')) : 0.0;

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
$methodTotalCount  = $methods ? array_sum(array_column($methods, 'count')) : 0;
$methodTotalAmount = $methods ? array_sum(array_column($methods, 'total')) : 0.0;

// 明细 + Top10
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
$top10 = $stmt->fetchAll();

// --------------------- 预算模块（上月整月） ---------------------
/** budgets：id=1；总额 = 三类目之和 */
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
    // budgets 表不存在则保持 0
}

/** 上月各模块已用 */
function monthSum($pdo, $table, $start, $end) {
    $stmt = $pdo->prepare("SELECT SUM(price) FROM $table WHERE purchase_date BETWEEN ? AND ?");
    $stmt->execute([$start, $end]);
    return (float)$stmt->fetchColumn();
}
$used = [
    'drink'   => monthSum($pdo, 'drink_records',   $monthStart, $monthEnd),
    'takeout' => monthSum($pdo, 'takeout_records', $monthStart, $monthEnd),
    'daily'   => monthSum($pdo, 'daily_records',   $monthStart, $monthEnd),
];
$used['total'] = round($used['drink'] + $used['takeout'] + $used['daily'], 2);

/** 计算剩余百分比、颜色与文本（与日报一致） */
function calcRemainMeta($budget, $used) {
    $remain = round($budget - $used, 2);
    $over   = $remain < 0;

    if ($budget <= 0) {
        if ($used > 0) {
            return [
                'remain_text' => '超出 ' . number_format($used, 2) . ' 元',
                'remain_pct'  => 0,
                'bar_width'   => 0,
                'color'       => '#dc3545', // 红
                'status'      => 'over',
            ];
        }
        return [
            'remain_text' => '—',
            'remain_pct'  => 0,
            'bar_width'   => 0,
            'color'       => '#6c757d',  // 灰
            'status'      => 'none',
        ];
    }

    $remainPct = max(0, $remain / $budget); // 0~1
    $barWidth  = intval(round($remainPct * 100));

    if ($over) {
        return [
            'remain_text' => '超出 ' . number_format(abs($remain), 2) . ' 元',
            'remain_pct'  => 0,
            'bar_width'   => 0,
            'color'       => '#dc3545', // 红
            'status'      => 'over',
        ];
    }

    // 绿 / 黄 / 蓝
    $color = ($remainPct > 0.5) ? '#198754' : (($remainPct <= 0.2) ? '#ffc107' : '#0d6efd');
    return [
        'remain_text' => '剩余 ' . number_format($remain, 2) . ' 元',
        'remain_pct'  => intval(round($remainPct * 100)), // 0~100
        'bar_width'   => $barWidth,
        'color'       => $color,
        'status'      => 'ok',
    ];
}

$blocks = [
    '饮品' => calcRemainMeta($budget['drink'],   $used['drink']),
    '外卖' => calcRemainMeta($budget['takeout'], $used['takeout']),
    '日常' => calcRemainMeta($budget['daily'],   $used['daily']),
    '合计' => calcRemainMeta($budget['total'],   $used['total']),
];

// --------------------- 响应式样式（单行居中 + 自适应） ---------------------
$style = <<<CSS
<style>
  html,body{margin:0;padding:0}
  body{
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,"Noto Sans",sans-serif;
    color:#212529; line-height:1.35;
  }
  .wrap{max-width:820px;margin:0 auto;padding:16px}

  /* 表格：固定布局 + 不换行 + 居中 */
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

  .section{margin:18px 0;}
  .muted{color:#6c757d;font-size:13px}

  /* 预算条 */
  .bar-bg{width:100%;height:8px;background:#e9ecef;border-radius:4px;overflow:hidden;display:block;margin-top:6px}
  .bar-fill{height:100%;display:block}
  .chip{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;background:#f1f3f5;color:#000}

  /* 小屏优化 */
  @media only screen and (max-width:480px){
    .wrap{padding:12px}
    .tbl th,.tbl td{padding:6px 8px;font-size:13px}
    h2{font-size:18px;margin:0 0 8px}
    h3{font-size:16px;margin:12px 0 8px}
    .chip{font-size:11px;padding:1px 6px}
  }

  /* 防止 iOS/Gmail 强制链接样式 */
  a[x-apple-data-detectors]{color:inherit !important;text-decoration:none !important}
  u + #body a{color:inherit !important;text-decoration:none !important}
</style>
CSS;

// --------------------- 预算块（行 HTML，先格式化再拼接） ---------------------
function budgetRowHtml($label, $budgetVal, $usedVal, $meta) {
    $budgetFmt = number_format((float)$budgetVal, 2);
    $usedFmt   = number_format((float)$usedVal, 2);
    $pctTxt    = (int)$meta['remain_pct'] . '%';
    $barW      = max(0, min(100, (int)$meta['bar_width']));
    $barColor  = $meta['color'];
    $remainTxt = htmlspecialchars($meta['remain_text']);
    return
      "<tr>" .
        "<td>{$label}</td>" .
        "<td class='right'>￥{$budgetFmt}</td>" .
        "<td class='right'>￥{$usedFmt}</td>" .
        "<td class='left' style='text-align:center;'>" .
          "<span class='chip'>剩余 {$pctTxt}</span>" .
          "<div class='bar-bg'><span class='bar-fill' style='width: {$barW}%; background: {$barColor};'></span></div>" .
          "<div style='margin-top:4px;color: {$barColor}; font-weight:600;'>{$remainTxt}</div>" .
        "</td>" .
      "</tr>";
}

$budgetRowsHtml =
    budgetRowHtml('饮品', $budget['drink'],   $used['drink'],   $blocks['饮品']) .
    budgetRowHtml('外卖', $budget['takeout'], $used['takeout'], $blocks['外卖']) .
    budgetRowHtml('日常', $budget['daily'],   $used['daily'],   $blocks['日常']) .
    budgetRowHtml('合计', $budget['total'],   $used['total'],   $blocks['合计']);

// --------------------- 构建 HTML ---------------------
$headMeta = "<meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1'>";

$body  = "<html><head>{$headMeta}{$style}</head><body id='body'><div class='wrap'>";
$body .= "<h2>📆 {$month} 消费月报</h2><div class='muted'>统计区间：{$monthStart} ～ {$monthEnd}</div><hr>";

// 预算执行模块
$body .= "<div class='section'><h3>📊 预算执行概览</h3>";
$body .= "<table class='tbl'><thead><tr><th>模块</th><th>本月预算</th><th>本月已用</th><th>剩余百分比 &amp; 预算剩余/超出</th></tr></thead><tbody>";
$body .= $budgetRowsHtml;
$body .= "</tbody></table>";
$body .= "<div class='muted' style='margin-top:6px;'>颜色规则：剩余 &gt; 50% 绿色；剩余 ≤ 20%（含用尽）黄色；超出预算红色；无预算且有支出也视为超出。</div>";
$body .= "</div><hr>";

// 模块汇总
foreach ($results as $r) {
    $mod   = htmlspecialchars($r['模块']);
    $cnt   = (int)$r['次数'];
    $sum_f = $r['总额_f'];
    $avg_f = $r['均价_f'];
    $body .= "<p><strong>【{$mod}】</strong> 共 {$cnt} 笔，合计：￥{$sum_f}";
    if ($avg_f !== null) $body .= "，均价：￥{$avg_f}";
    $body .= "</p>";
}
$totalSumFmt = number_format($totalSum, 2);
$body .= "<p><strong>💰 总计消费：</strong>￥{$totalSumFmt}</p><hr>";

// 饮品品牌表
$body .= "<h3>🍹 饮品品牌消费统计</h3>";
$body .= "<table class='tbl'><thead><tr><th>品牌</th><th>次数</th><th>次数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
foreach ($drinkBrands as $b) {
    $brand = htmlspecialchars($b['brand']);
    $c     = (int)$b['count'];
    $t     = (float)$b['total'];
    $pctC  = $drinkTotalCount  ? round($c / $drinkTotalCount * 100, 1) : 0;
    $pctT  = $drinkTotalAmount ? round($t / $drinkTotalAmount * 100, 1) : 0;
    $body .= "<tr><td>{$brand}</td><td>{$c}</td><td>{$pctC}%</td><td class='right'>￥" . number_format($t, 2) . "</td><td>{$pctT}%</td></tr>";
}
$body .= "<tr style='font-weight:bold;background:#fafafa;'><td>合计</td><td>{$drinkTotalCount}</td><td>100%</td><td class='right'>￥" . number_format($drinkTotalAmount, 2) . "</td><td>100%</td></tr>";
$body .= "</tbody></table><br>";

// 外卖品牌表
$body .= "<h3>🍱 外卖品牌消费统计</h3>";
$body .= "<table class='tbl'><thead><tr><th>店铺</th><th>次数</th><th>次数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
foreach ($takeoutShops as $s) {
    $shop  = htmlspecialchars($s['shop']);
    $c     = (int)$s['count'];
    $t     = (float)$s['total'];
    $pctC  = $shopTotalCount  ? round($c / $shopTotalCount * 100, 1) : 0;
    $pctT  = $shopTotalAmount ? round($t / $shopTotalAmount * 100, 1) : 0;
    $body .= "<tr><td>{$shop}</td><td>{$c}</td><td>{$pctC}%</td><td class='right'>￥" . number_format($t, 2) . "</td><td>{$pctT}%</td></tr>";
}
$body .= "<tr style='font-weight:bold;background:#fafafa;'><td>合计</td><td>{$shopTotalCount}</td><td>100%</td><td class='right'>￥" . number_format($shopTotalAmount, 2) . "</td><td>100%</td></tr>";
$body .= "</tbody></table><br>";

// 平台 Top5
$body .= "<h3>💳 支付平台 Top 5</h3>";
$body .= "<table class='tbl'><thead><tr><th>平台</th><th>笔数</th><th>笔数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
foreach ($platforms as $p) {
    $name  = htmlspecialchars($p['name']);
    $c     = (int)$p['count'];
    $t     = (float)$p['total'];
    $pctC  = $platformTotalCount  ? round($c / $platformTotalCount * 100, 1) : 0;
    $pctT  = $platformTotalAmount ? round($t / $platformTotalAmount * 100, 1) : 0;
    $body .= "<tr><td>{$name}</td><td>{$c}</td><td>{$pctC}%</td><td class='right'>￥" . number_format($t, 2) . "</td><td>{$pctT}%</td></tr>";
}
$body .= "</tbody></table><br>";

// 方式 Top5
$body .= "<h3>💰 支付方式 Top 5</h3>";
$body .= "<table class='tbl'><thead><tr><th>方式</th><th>笔数</th><th>笔数占比</th><th>金额</th><th>金额占比</th></tr></thead><tbody>";
foreach ($methods as $m) {
    $name  = htmlspecialchars($m['name']);
    $c     = (int)$m['count'];
    $t     = (float)$m['total'];
    $pctC  = $methodTotalCount  ? round($c / $methodTotalCount * 100, 1) : 0;
    $pctT  = $methodTotalAmount ? round($t / $methodTotalAmount * 100, 1) : 0;
    $body .= "<tr><td>{$name}</td><td>{$c}</td><td>{$pctC}%</td><td class='right'>￥" . number_format($t, 2) . "</td><td>{$pctT}%</td></tr>";
}
$body .= "</tbody></table><br>";

// Top10
$body .= "<h3>🏆 日常消费 Top 10</h3>";
$body .= "<table class='tbl'><thead><tr><th>时间</th><th>渠道</th><th>平台</th><th>方式</th><th>备注</th><th>金额</th></tr></thead><tbody>";
foreach ($top10 as $row) {
    $body .= "<tr><td>{$row['purchase_date']}</td><td>" . htmlspecialchars($row['channel'] ?? '') . "</td><td>" . htmlspecialchars($row['platform'] ?? '') . "</td><td>" . htmlspecialchars($row['method'] ?? '') . "</td><td>" . htmlspecialchars($row['remark'] ?? '') . "</td><td class='right'>￥" . number_format($row['price'], 2) . "</td></tr>";
}
$body .= "</tbody></table><br>";

// 明细
$body .= "<h3>📋 全部日常消费明细</h3>";
$body .= "<table class='tbl'><thead><tr><th>时间</th><th>渠道</th><th>平台</th><th>方式</th><th>备注</th><th>金额</th></tr></thead><tbody>";
foreach ($details as $row) {
    $body .= "<tr><td>{$row['purchase_date']}</td><td>" . htmlspecialchars($row['channel'] ?? '') . "</td><td>" . htmlspecialchars($row['platform'] ?? '') . "</td><td>" . htmlspecialchars($row['method'] ?? '') . "</td><td>" . htmlspecialchars($row['remark'] ?? '') . "</td><td class='right'>￥" . number_format($row['price'], 2) . "</td></tr>";
}
$body .= "</tbody></table>";

$body .= "</div></body></html>";

// 发送邮件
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
    $mail->isHTML(true);
    $mail->Subject = "📊 {$month} 消费月报（含预算执行、各模块统计与明细）";
    $mail->Body = $body;
    $mail->send();
    echo "✅ 月报已发送至 {$config['to_email']}";
} catch (Exception $e) {
    echo "❌ 邮件发送失败：" . htmlspecialchars($mail->ErrorInfo);
}
