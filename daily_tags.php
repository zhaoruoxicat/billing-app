<?php
require 'auth.php';
require 'db.php';

// 新增标签
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $name = trim($_POST['name'] ?? '');
    $visible = isset($_POST['visible']) ? 1 : 0;
    if ($name) {
        $add = $pdo->prepare("INSERT INTO daily_tags (name, visible) VALUES (?, ?)");
        $add->execute([$name, $visible]);
        header("Location: daily_tags.php");
        exit;
    }
}

// 更新标签名称和显示状态
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $visible = isset($_POST['visible']) ? 1 : 0;
    if ($id > 0 && $name) {
        $upd = $pdo->prepare("UPDATE daily_tags SET name = ?, visible = ? WHERE id = ?");
        $upd->execute([$name, $visible, $id]);
        header("Location: daily_tags.php");
        exit;
    }
}

// 删除标签
if (isset($_GET['delete'])) {
    $del = $pdo->prepare("DELETE FROM daily_tags WHERE id = ?");
    $del->execute([(int)$_GET['delete']]);
    header("Location: daily_tags.php");
    exit;
}

// 查询所有标签
$stmt = $pdo->query("SELECT * FROM daily_tags ORDER BY id DESC");
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>用途标签管理</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="theme.css">

</head>
<body>
<div class="container py-4">
  <h3 class="mb-3">用途标签管理</h3>

  <!-- 添加标签表单 -->
  <form method="post" class="mb-4 row g-2 align-items-center">
    <input type="hidden" name="action" value="add">
    <div class="col-md-5">
      <input type="text" name="name" class="form-control" placeholder="例如：2025年7月北京旅行" required>
    </div>
    <div class="col-auto">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" name="visible" id="visibleAdd" checked>
        <label class="form-check-label" for="visibleAdd">前台可见</label>
      </div>
    </div>
    <div class="col-auto">
      <button class="btn btn-primary">添加标签</button>
      <a href="daily_index.php" class="btn btn-outline-secondary">返回</a>
    </div>
  </form>

  <table class="table table-bordered align-middle">
    <thead>
      <tr>
        <th style="width:80px">ID</th>
        <th style="width:40%">标签名称</th>
        <th style="width:100px">显示</th>
        <th style="width:180px">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($stmt as $row): ?>
        <tr>
          <td><?= $row['id'] ?></td>
          <td>
            <form method="post" class="d-flex align-items-center">
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="id" value="<?= $row['id'] ?>">
              <input type="text" name="name" value="<?= htmlspecialchars($row['name']) ?>" class="form-control me-2" required>
          </td>
          <td>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="visible" value="1" <?= $row['visible'] ? 'checked' : '' ?>>
              </div>
          </td>
          <td class="d-flex gap-2">
              <button class="btn btn-sm btn-success">保存</button>
              <a href="?delete=<?= $row['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('确定删除该标签？')">删除</a>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
</body>
</html>
