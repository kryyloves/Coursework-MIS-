<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$success = '';
$error = '';
$form = ['name' => '', 'inn' => '', 'contact' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['manager']);
    foreach ($form as $k => $v) {
        $form[$k] = trim($_POST[$k] ?? '');
    }

    if ($form['name'] === '') {
        $error = 'Укажите наименование поставщика.';
    } elseif ($form['inn'] !== '' && !preg_match('/^\d{10}(\d{2})?$/', $form['inn'])) {
        $error = 'ИНН должен состоять из 10 или 12 цифр.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO suppliers (name, inn, contact) VALUES (?, ?, ?)");
            $stmt->execute([$form['name'], $form['inn'] ?: null, $form['contact'] ?: null]);
            $success = "Поставщик «{$form['name']}» добавлен.";
            $form = ['name' => '', 'inn' => '', 'contact' => ''];
        } catch (PDOException $e) {
            $error = $e->getCode() === '23000' ? 'Поставщик с таким ИНН уже есть.' : 'Ошибка: ' . $e->getMessage();
        }
    }
}

$suppliers = $pdo->query("
    SELECT s.*,
           (SELECT COUNT(*) FROM batches b WHERE b.supplier_id = s.id) AS batches_count,
           (SELECT COUNT(*) FROM documents d WHERE d.supplier_id = s.id AND d.doc_type = 'return') AS returns_count,
           (SELECT MAX(d.created_at) FROM documents d WHERE d.supplier_id = s.id AND d.doc_type = 'reception') AS last_delivery
    FROM suppliers s
    ORDER BY s.name
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Поставщики — Склад медикаментов</title>
    <style>
        .sup-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .sup-table th, .sup-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .sup-table th { background-color: #006CDC; color: #fff; }
        .sup-table tr:nth-child(even) { background-color: #f7fbfe; }
        .form-row { display: grid; grid-template-columns: 2fr 1fr 2fr auto; gap: 10px; align-items: end; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input { width: 100%; padding: 10px; border: 2px solid #c9dff0; border-radius: 6px; font-size: 14px; }
        .btn-add { padding: 11px 18px; background: #28a745; color: #fff; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-add:hover { background: #218838; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; font-size: 14px; }
        .alert-success { background: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Поставщики</h1>
            <p>Всего: <b><?= count($suppliers) ?></b></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="add_batch.php" class="btn-nav">Приёмка</a>
                <a href="returns.php" class="btn-nav">Возвраты</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card full-width">
            <h2>Справочник поставщиков</h2>
            <table class="sup-table">
                <thead><tr><th>Наименование</th><th>ИНН</th><th>Контакты</th><th>Партий</th><th>Возвратов</th><th>Последняя поставка</th></tr></thead>
                <tbody>
                    <?php foreach ($suppliers as $s): ?>
                        <tr>
                            <td><?= htmlspecialchars($s['name']) ?></td>
                            <td class="mono"><?= htmlspecialchars($s['inn'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($s['contact'] ?? '—') ?></td>
                            <td><?= $s['batches_count'] ?></td>
                            <td><?= $s['returns_count'] ?></td>
                            <td><?= $s['last_delivery'] ? date('d.m.Y', strtotime($s['last_delivery'])) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($current_user['role'] === 'manager'): ?>
        <div class="card full-width" style="margin-top: 20px;">
            <h2>Добавить поставщика</h2>
            <form method="POST" class="form-row">
                <div class="form-group"><label for="name">Наименование:</label><input id="name" name="name" value="<?= htmlspecialchars($form['name']) ?>" required></div>
                <div class="form-group"><label for="inn">ИНН:</label><input id="inn" name="inn" value="<?= htmlspecialchars($form['inn']) ?>" maxlength="12"></div>
                <div class="form-group"><label for="contact">Контакты:</label><input id="contact" name="contact" value="<?= htmlspecialchars($form['contact']) ?>"></div>
                <button type="submit" class="btn-add">Добавить</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
