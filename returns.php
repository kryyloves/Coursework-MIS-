<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$success = '';
$error = '';
$batch_id = (int)($_GET['batch_id'] ?? $_POST['batch_id'] ?? 0);

$reasons = [
    'Невалидный код DataMatrix',
    'Повреждение упаковки',
    'Несоответствие накладной',
    'Отзыв серии производителем',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $batch_id > 0) {
    $selected = array_unique(array_map('intval', $_POST['selected_units'] ?? []));
    $reason   = trim($_POST['reason'] ?? '');
    $comment  = trim($_POST['comment'] ?? '');

    $stmt = $pdo->prepare("SELECT supplier_id, batch_number FROM batches WHERE id = ?");
    $stmt->execute([$batch_id]);
    $batch_row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$batch_row || !$batch_row['supplier_id']) {
        $error = 'У партии не указан поставщик — возврат оформить нельзя.';
    } elseif (empty($selected)) {
        $error = 'Выберите хотя бы одну упаковку.';
    } elseif (!in_array($reason, $reasons, true)) {
        $error = 'Укажите причину возврата.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO documents (doc_type, employee_id, supplier_id, comment) VALUES ('return', ?, ?, ?)");
            $stmt->execute([$current_user['id'], $batch_row['supplier_id'],
                            'Возврат партии ' . $batch_row['batch_number'] . ': ' . $reason . ($comment !== '' ? '. ' . $comment : '')]);
            $doc_id = (int)$pdo->lastInsertId();

            $stmt_update = $pdo->prepare("UPDATE units SET status = 'returned', location_id = NULL
                                          WHERE id = ? AND batch_id = ? AND status IN ('available', 'quarantine')");
            $stmt_insert = $pdo->prepare("INSERT INTO document_items (document_id, unit_id) VALUES (?, ?)");
            $count = 0;
            foreach ($selected as $unit_id) {
                $stmt_update->execute([$unit_id, $batch_id]);
                if ($stmt_update->rowCount() > 0) {
                    $stmt_insert->execute([$doc_id, $unit_id]);
                    $count++;
                }
            }

            if ($count === 0) {
                $pdo->rollBack();
                $error = 'Выбранные упаковки уже недоступны.';
            } else {
                $pdo->commit();
                $success = "Оформлен возврат №{$doc_id}: {$count} уп. Документ поставлен в очередь отправки в «Честный ЗНАК».";
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Ошибка: ' . $e->getMessage();
        }
    }
}

// Партии, по которым есть что возвращать
$batches = $pdo->query("
    SELECT b.id, b.batch_number, b.expiry_date, m.mnn_name, m.trade_name, s.name AS supplier_name,
           SUM(u.status = 'available') AS available_cnt, SUM(u.status = 'quarantine') AS quarantine_cnt
    FROM batches b
    JOIN medications m ON m.id = b.medication_id
    LEFT JOIN suppliers s ON s.id = b.supplier_id
    JOIN units u ON u.batch_id = b.id AND u.status IN ('available', 'quarantine')
    GROUP BY b.id, b.batch_number, b.expiry_date, m.mnn_name, m.trade_name, s.name
    ORDER BY m.mnn_name, b.expiry_date
")->fetchAll(PDO::FETCH_ASSOC);

$units = [];
$batch = null;
if ($batch_id > 0) {
    foreach ($batches as $b) {
        if ((int)$b['id'] === $batch_id) { $batch = $b; }
    }
    $stmt = $pdo->prepare("
        SELECT u.id, u.data_matrix_code, u.status, sl.name AS location_name
        FROM units u LEFT JOIN storage_locations sl ON sl.id = u.location_id
        WHERE u.batch_id = ? AND u.status IN ('available', 'quarantine')
        ORDER BY u.status DESC, u.id
    ");
    $stmt->execute([$batch_id]);
    $units = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$history = $pdo->query("
    SELECT d.id, d.created_at, d.comment, d.mdlp_status, s.name AS supplier_name, e.full_name AS employee_name,
           COUNT(di.id) AS units_count
    FROM documents d
    JOIN employees e ON e.id = d.employee_id
    LEFT JOIN suppliers s ON s.id = d.supplier_id
    LEFT JOIN document_items di ON di.document_id = d.id
    WHERE d.doc_type = 'return'
    GROUP BY d.id, d.created_at, d.comment, d.mdlp_status, s.name, e.full_name
    ORDER BY d.created_at DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Возврат поставщику — Склад медикаментов</title>
    <style>
        .ret-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .ret-table th, .ret-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .ret-table th { background-color: #006CDC; color: #fff; }
        .ret-table tr:nth-child(even) { background-color: #f7fbfe; }
        .ret-table tr.selected-row { background-color: #E1EFFA; }
        .checkbox-cell { width: 40px; text-align: center; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group select, .form-group input { width: 100%; padding: 10px; border: 2px solid #c9dff0; border-radius: 6px; font-size: 14px; }
        .btn-return { padding: 12px 24px; background: #E54032; color: #fff; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-return:hover { background: #c0352a; }
        .link-btn { display: inline-block; padding: 5px 10px; border-radius: 4px; background: #006CDC; color: #fff; text-decoration: none; font-size: 12px; font-weight: bold; }
        .link-btn:hover { background: #003AAA; }
        .q { color: #E54032; font-weight: bold; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; font-size: 14px; }
        .alert-success { background: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Возврат поставщику</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="batches.php" class="btn-nav">Партии</a>
                <a href="suppliers.php" class="btn-nav">Поставщики</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <?php if (!$batch): ?>
            <div class="card full-width">
                <h2>Выберите партию</h2>
                <?php if (empty($batches)): ?>
                    <p class="empty-table">Нет партий с упаковками на складе.</p>
                <?php else: ?>
                    <table class="ret-table">
                        <thead><tr><th>Препарат</th><th>Серия</th><th>Срок годности</th><th>Поставщик</th><th>Доступно</th><th>В карантине</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($batches as $b): ?>
                                <tr>
                                    <td><?= htmlspecialchars($b['mnn_name']) ?><?= $b['trade_name'] ? ' (' . htmlspecialchars($b['trade_name']) . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($b['batch_number']) ?></td>
                                    <td><?= date('d.m.Y', strtotime($b['expiry_date'])) ?></td>
                                    <td><?= htmlspecialchars($b['supplier_name'] ?? '—') ?></td>
                                    <td><?= (int)$b['available_cnt'] ?></td>
                                    <td class="<?= $b['quarantine_cnt'] > 0 ? 'q' : '' ?>"><?= (int)$b['quarantine_cnt'] ?></td>
                                    <td><?php if ($b['supplier_name']): ?><a class="link-btn" href="returns.php?batch_id=<?= $b['id'] ?>">Оформить возврат</a><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <form method="POST" action="returns.php?batch_id=<?= $batch_id ?>">
                <input type="hidden" name="batch_id" value="<?= $batch_id ?>">
                <div class="card full-width">
                    <h2>Партия <?= htmlspecialchars($batch['batch_number']) ?> — <?= htmlspecialchars($batch['mnn_name']) ?>, поставщик: <?= htmlspecialchars($batch['supplier_name']) ?></h2>
                    <table class="ret-table">
                        <thead>
                            <tr>
                                <th class="checkbox-cell"><input type="checkbox" onclick="document.querySelectorAll('input[name=&quot;selected_units[]&quot;]').forEach(c => c.checked = this.checked)"></th>
                                <th>DataMatrix</th><th>Статус</th><th>Место хранения</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($units as $u): ?>
                                <tr>
                                    <td class="checkbox-cell"><input type="checkbox" name="selected_units[]" value="<?= $u['id'] ?>" <?= $u['status'] === 'quarantine' ? 'checked' : '' ?>></td>
                                    <td class="mono"><?= htmlspecialchars($u['data_matrix_code']) ?></td>
                                    <td class="<?= $u['status'] === 'quarantine' ? 'q' : '' ?>"><?= $u['status'] === 'quarantine' ? 'Карантин' : 'Доступна' ?></td>
                                    <td><?= htmlspecialchars($u['location_name'] ?? '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div style="margin-top:20px; max-width:500px;">
                        <div class="form-group">
                            <label for="reason">Причина возврата:</label>
                            <select id="reason" name="reason" required>
                                <option value="">-- Выберите --</option>
                                <?php foreach ($reasons as $r): ?><option value="<?= htmlspecialchars($r) ?>"><?= htmlspecialchars($r) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="comment">Комментарий:</label>
                            <input type="text" id="comment" name="comment" placeholder="№ претензии, акт расхождений…">
                        </div>
                        <button type="submit" class="btn-return">Оформить возврат</button>
                        <a href="returns.php" class="btn-nav" style="margin-left:10px;">К списку партий</a>
                    </div>
                </div>
            </form>
        <?php endif; ?>

        <div class="card full-width" style="margin-top: 20px;">
            <h2>Последние возвраты</h2>
            <?php if (empty($history)): ?>
                <p class="empty-table">Возвратов не было.</p>
            <?php else: ?>
                <table class="ret-table">
                    <thead><tr><th>№</th><th>Дата</th><th>Поставщик</th><th>Упаковок</th><th>Основание</th><th>Оформил</th><th>«Честный ЗНАК»</th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td><?= $h['id'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($h['created_at'])) ?></td>
                                <td><?= htmlspecialchars($h['supplier_name'] ?? '—') ?></td>
                                <td><?= $h['units_count'] ?></td>
                                <td><?= htmlspecialchars($h['comment'] ?? '') ?></td>
                                <td><?= htmlspecialchars($h['employee_name']) ?></td>
                                <td><?= ['sent' => 'передан', 'pending' => 'в очереди', 'error' => 'ошибка'][$h['mdlp_status']] ?? $h['mdlp_status'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
