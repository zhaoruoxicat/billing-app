<?php
// daily_cc_billing_manage.php  — 信用卡账单日管理（按名称包含“信用卡”识别）
declare(strict_types=1);
session_start();
require __DIR__ . '/auth.php'; // 如不需登录可移除
require __DIR__ . '/db.php';
date_default_timezone_set('Asia/Shanghai');

/** HTML 转义 */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** 1~31 日下拉 */
function dayOptions(?int $v): string {
  $html = '<option value="">（未设置）</option>';
  for ($i=1;$i<=31;$i++) {
    $sel = ($v === $i) ? ' selected' : '';
    $html .= "<option value=\"$i\"$sel>$i 日</option>";
  }
  return $html;
}

/** 表/列检测 */
function tableExists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
  $st->execute([$table]);
  return (bool)$st->fetchColumn();
}
function colExists(PDO $pdo, string $table, string $col): bool {
  $st = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
  $st->execute([$table, $col]);
  return (bool)$st->fetchColumn();
}

$msg = $err = '';
$tbl = 'daily_methods';

try {
  if (!tableExists($pdo, $tbl)) {
    throw new RuntimeException('数据表 daily_methods 不存在，请检查数据库结构或修改为你的实际表名。');
  }

  // 侦测可编辑列（存在才显示/保存）
  $hasBill  = colExists($pdo, $tbl, 'billing_day');
  $hasDue   = colExists($pdo, $tbl, 'due_day');
  $hasLimit = colExists($pdo, $tbl, 'credit_limit');
  $hasLast4 = colExists($pdo, $tbl, 'last4');

  // ====== 保存（仅更新当前页展示的记录，且只更新存在的列） ======
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_save') {
    $ids         = $_POST['id'] ?? [];
    $billingDays = $_POST['billing_day'] ?? [];
    $dueDays     = $_POST['due_day'] ?? [];
    $limits      = $_POST['credit_limit'] ?? [];
    $last4s      = $_POST['last4'] ?? [];

    $sets = [];
    if ($hasBill)  $sets[] = 'billing_day = :bill';
    if ($hasDue)   $sets[] = 'due_day = :due';
    if ($hasLimit) $sets[] = 'credit_limit = :lim';
    if ($hasLast4) $sets[] = 'last4 = :last4';

    if (!$sets) throw new RuntimeException('当前表结构不包含可更新的列（billing_day / due_day / credit_limit / last4）。');

    // 不再加 is_credit_card 限制：只更新表单回传的 id
    $sql = "UPDATE {$tbl} SET " . implode(', ', $sets) . " WHERE id = :id";
    $st = $pdo->prepare($sql);

    $cnt = 0;
    foreach ((array)$ids as $i => $id) {
      $id = (int)$id; if ($id <= 0) continue;

      $params = [':id' => $id];
      if ($hasBill)  $params[':bill']  = ($billingDays[$i] === '' ? null : max(1, min(31, (int)$billingDays[$i])));
      if ($hasDue)   $params[':due']   = ($dueDays[$i]     === '' ? null : max(1, min(31, (int)$dueDays[$i])));
      if ($hasLimit) $params[':lim']   = ($limits[$i]      === '' ? null : (float)$limits[$i]);
      if ($hasLast4) $params[':last4'] = (($last4s[$i] ?? '') === '' ? null : trim((string)$last4s[$i]));

      $st->execute($params);
      $cnt++;
    }
    $msg = "成功保存 {$cnt} 条记录";
  }

  // ====== 查询（名称包含“信用卡”即为信用卡） ======
  // 注意：MySQL 大多中文不区分大小写；此处直接使用 LIKE
  $where  = "name LIKE :like_zh";
  $params = [':like_zh' => '%信用卡%'];

  // 不存在的列用 NULL as 别名，避免 SELECT 报错
  $selBill  = $hasBill  ? 'billing_day'  : 'NULL AS billing_day';
  $selDue   = $hasDue   ? 'due_day'      : 'NULL AS due_day';
  $selLimit = $hasLimit ? 'credit_limit' : 'NULL AS credit_limit';
  $selLast4 = $hasLast4 ? 'last4'        : 'NULL AS last4';

  $sql = "SELECT id, name, {$selBill}, {$selDue}, {$selLimit}, {$selLast4}
          FROM {$tbl}
          WHERE {$where}
          ORDER BY name ASC, id ASC";
  $st = $pdo->prepare($sql);
  $st->execute($params);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
  $rows = [];
  $err  = $e->getMessage();
}
?>
<!doctype html>
<html lang="zh-CN" data-bs-theme="auto">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title>信用卡账单日管理</title>
  <link rel="stylesheet" href="/style/tabler.min.css">
  <link rel="stylesheet" href="theme.css">
  <style>
    .container-tight{max-width:1100px;margin:0 auto;}
    .table td,.table th{vertical-align:middle;}
    .w-120{width:120px;}
  </style>
</head>
<body>
  <div class="page">
    <!-- 顶部导航（与其他页面一致） -->
    <header class="navbar navbar-expand-md d-print-none">
      <div class="container-tight d-flex align-items-center">
        <a class="navbar-brand" href="index.php">
          <span class="navbar-brand-text">信用卡账单日管理</span>
        </a>
        <div class="navbar-nav flex-row ms-auto">
          <?php if (is_file(__DIR__ . '/header_user.php')) include __DIR__ . '/header_user.php'; ?>
        </div>
      </div>
    </header>

    <div class="page-wrapper">
      <div class="page-header">
        <div class="container-tight">
          <div class="row g-2 align-items-center">
            <div class="col">
              <h2 class="page-title">信用卡账单日管理</h2>
              <div class="text-secondary">
                识别规则：<strong>支付方式名称包含“信用卡”即视为信用卡</strong>。<br>
                支持批量修改 <span class="mx-1">账单日</span>、<span class="mx-1">还款日</span>、<span class="mx-1">额度</span>、<span class="mx-1">卡号后四位</span>。
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="page-body">
        <div class="container-tight">

          <?php if($msg):?><div class="alert alert-success"><?= h($msg)?></div><?php endif;?>
          <?php if($err):?><div class="alert alert-danger"><?= h($err)?></div><?php endif;?>

          <form method="post">
            <input type="hidden" name="action" value="bulk_save">
            <div class="card">
              <div class="table-responsive">
                <table class="table table-striped table-vcenter card-table">
                  <thead>
                    <tr>
                      <th class="w-1">ID</th>
                      <th>名称</th>
                      <th class="w-120">账单日</th>
                      <th class="w-120">还款日</th>
                      <th class="w-120">额度</th>
                      <th class="w-120">卡号后四位</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php foreach($rows as $r): ?>
                    <tr>
                      <td>
                        <?= (int)$r['id'];?>
                        <input type="hidden" name="id[]" value="<?= (int)$r['id'];?>">
                      </td>
                      <td><?= h($r['name']);?></td>
                      <td>
                        <select class="form-select" name="billing_day[]">
                          <?= dayOptions($r['billing_day']===null?null:(int)$r['billing_day']);?>
                        </select>
                      </td>
                      <td>
                        <select class="form-select" name="due_day[]">
                          <?= dayOptions($r['due_day']===null?null:(int)$r['due_day']);?>
                        </select>
                      </td>
                      <td>
                        <input type="number" step="0.01" name="credit_limit[]" class="form-control"
                               value="<?= h((string)($r['credit_limit'] ?? ''));?>">
                      </td>
                      <td>
                        <input type="text" name="last4[]" class="form-control"
                               value="<?= h((string)($r['last4'] ?? ''));?>" maxlength="8" placeholder="例：1234">
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if(empty($rows)):?>
                    <tr><td colspan="6" class="text-center text-muted">没有包含“信用卡”字样的支付方式</td></tr>
                  <?php endif;?>
                  </tbody>
                </table>
              </div>
              <div class="card-footer d-flex justify-content-between">
                <a href="daily_credit_statement.php" class="btn btn-outline-secondary">返回账单日统计</a>
                <button class="btn btn-primary" type="submit">保存修改</button>
              </div>
            </div>
          </form>

        </div>
      </div>

      <footer class="footer footer-transparent d-print-none">
        <div class="container-tight">
          <div class="text-secondary"><!-- 页脚 --></div>
        </div>
      </footer>
    </div>
  </div>
  <script src="/style/tabler.min.js"></script>
</body>
</html>
