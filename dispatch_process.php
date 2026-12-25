<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$doc_id = (int)($_GET['id'] ?? 0);
if (!$doc_id) { header('Location: dispatch.php'); exit; }

$stmt = $pdo->prepare("
    SELECT d.*, dep.name AS department_name, r.id AS request_id, r.status AS request_status
    FROM documents d
    JOIN departments dep ON d.department_id = dep.id
    JOIN requests r ON d.request_id = r.id
    WHERE d.id = ? AND d.doc_type = 'dispense'
");
$stmt->execute([$doc_id]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) { header('Location: dispatch.php'); exit; }

// Позиции заявки: запрошено / уже укомплектовано / осталось
function load_items(PDO $pdo, int $doc_id, int $request_id): array
{
    $stmt = $pdo->prepare("
        SELECT ri.medication_id, m.mnn_name, m.trade_name, ri.quantity AS requested_qty,
               (SELECT COUNT(*)
                  FROM document_items di
                  JOIN units u   ON u.id = di.unit_id
                  JOIN batches b ON b.id = u.batch_id
                 WHERE di.document_id = ? AND b.medication_id = ri.medication_id) AS packed_qty
        FROM request_items ri
        JOIN medications m ON m.id = ri.medication_id
        WHERE ri.request_id = ?
        ORDER BY m.mnn_name
    ");
    $stmt->execute([$doc_id, $request_id]);
    $items = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row['remaining'] = max(0, $row['requested_qty'] - $row['packed_qty']);
        $items[(int)$row['medication_id']] = $row;
    }
    return $items;
}

$items = load_items($pdo, $doc_id, (int)$doc['request_id']);
$can_pack = in_array($doc['request_status'], ['approved', 'partially_completed'], true);

$success = $_GET['ok'] ?? '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_pack) {
    $selected = array_unique(array_map('intval', $_POST['selected_units'] ?? []));

    if (empty($selected)) {
        $error = 'Выберите хотя бы одну упаковку для отпуска';
    } else {
        // Проверяем каждую упаковку: доступна, не просрочена, нужный препарат
        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        $stmt = $pdo->prepare("
            SELECT u.id, b.medication_id
            FROM units u JOIN batches b ON b.id = u.batch_id
            WHERE u.id IN ($placeholders) AND u.status = 'available' AND b.expiry_date > CURDATE()
        ");
        $stmt->execute($selected);
        $valid = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // unit_id => medication_id

        $per_med = [];
        foreach ($valid as $unit_id => $med_id) {
            $per_med[$med_id][] = $unit_id;
        }

        foreach ($per_med as $med_id => $units_of_med) {
            if (!isset($items[$med_id])) {
                $error = 'Выбрана упаковка препарата, которого нет в заявке.';
                break;
            }
            if (count($units_of_med) > $items[$med_id]['remaining']) {
                $error = sprintf('По позиции «%s» выбрано %d упаковок, а осталось отпустить %d.',
                    $items[$med_id]['mnn_name'], count($units_of_med), $items[$med_id]['remaining']);
                break;
            }
        }

        if (!$error && empty($valid)) {
            $error = 'Выбранные упаковки уже недоступны для отпуска.';
        }

        if (!$error) {
            try {
                $pdo->beginTransaction();

                $stmt_update = $pdo->prepare("UPDATE units SET status = 'dispensed' WHERE id = ? AND status = 'available'");
                $stmt_insert = $pdo->prepare("INSERT INTO document_items (document_id, unit_id) VALUES (?, ?)");
                $count = 0;
                foreach (array_keys($valid) as $unit_id) {
                    $stmt_update->execute([$unit_id]);
                    if ($stmt_update->rowCount() > 0) {
                        $stmt_insert->execute([$doc_id, $unit_id]);
                        $count++;
                    }
                }

                // Пересчёт остатка по заявке
                $after = load_items($pdo, $doc_id, (int)$doc['request_id']);
                $left = array_sum(array_column($after, 'remaining'));
                $new_status = $left === 0 ? 'completed' : 'partially_completed';

                $pdo->prepare("UPDATE requests SET status = ? WHERE id = ?")->execute([$new_status, $doc['request_id']]);
                $pdo->prepare("UPDATE documents SET mdlp_status = 'pending', mdlp_error = NULL WHERE id = ?")->execute([$doc_id]);

                $pdo->commit();

                $msg = "Отпущено упаковок: {$count}. "
                     . ($new_status === 'completed'
                        ? "Заявка №{$doc['request_id']} выполнена полностью."
                        : "Заявка №{$doc['request_id']} выполнена частично, осталось {$left} уп.")
                     . " Документ поставлен в очередь отправки в «Честный ЗНАК».";
                header('Location: dispatch_process.php?id=' . $doc_id . '&ok=' . urlencode($msg));
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'Ошибка: ' . $e->getMessage();
            }
        }
    }
}

// Доступные упаковки по позициям, где ещё есть остаток (FEFO)
$available_units = [];
$need = array_filter($items, fn($i) => $i['remaining'] > 0);
if ($can_pack && $need) {
    $med_ids = array_keys($need);
    $placeholders = implode(',', array_fill(0, count($med_ids), '?'));
    $stmt = $pdo->prepare("
        SELECT u.id, u.data_matrix_code, b.batch_number, b.expiry_date, b.medication_id,
               sl.name AS location_name, m.mnn_name, m.trade_name
        FROM units u
        JOIN batches b ON u.batch_id = b.id
        JOIN medications m ON b.medication_id = m.id
        JOIN storage_locations sl ON u.location_id = sl.id
        WHERE u.status = 'available' AND b.expiry_date > CURDATE()
          AND b.medication_id IN ($placeholders)
        ORDER BY m.mnn_name, b.expiry_date ASC, u.id ASC
    ");
    $stmt->execute($med_ids);
    $available_units = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Сколько упаковок каждого препарата отметить по умолчанию
$preselect_left = array_map(fn($i) => $i['remaining'], $items);

$status_labels = [
    'approved' => 'Одобрена', 'partially_completed' => 'Выполнена частично',
    'completed' => 'Выполнена', 'rejected' => 'Отклонена', 'new' => 'Новая',
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=5">
    <title>Укомплектование накладной №<?= $doc_id ?></title>
    <style>
        .units-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .units-table th, .units-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .units-table th { background-color: #006CDC; color: #fff; }
        .units-table tr:nth-child(even) { background-color: #f7fbfe; }
        .checkbox-cell { width: 40px; text-align: center; }
        .btn-complete {
            background-color: #28a745; color: #fff; padding: 12px 24px; border: none;
            border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer;
            margin-top: 20px;
        }
        .btn-complete:hover { background-color: #218838; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; }
        .alert-success { background: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
        .done { color: #28a745; font-weight: bold; }
        .left { color: #E54032; font-weight: bold; }
        .hint { color: #555; font-size: 13px; margin: 6px 0 10px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Накладная №<?= $doc_id ?></h1>
            <p>Отделение: <?= htmlspecialchars($doc['department_name']) ?> ·
               Заявка №<?= $doc['request_id'] ?> (<?= $status_labels[$doc['request_status']] ?? $doc['request_status'] ?>)</p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="dispatch.php" class="btn-nav">Отпуск</a>
                <a href="mdlp.php" class="btn-nav">Честный ЗНАК</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card full-width">
            <h2>Позиции заявки</h2>
            <table class="units-table">
                <thead>
                    <tr><th>Препарат</th><th>Запрошено</th><th>Укомплектовано</th><th>Осталось</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars($item['mnn_name']) ?> <?= $item['trade_name'] ? '(' . htmlspecialchars($item['trade_name']) . ')' : '' ?></td>
                            <td><?= $item['requested_qty'] ?></td>
                            <td><?= $item['packed_qty'] ?></td>
                            <td class="<?= $item['remaining'] ? 'left' : 'done' ?>"><?= $item['remaining'] ?: 'готово' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$can_pack): ?>
            <div class="card full-width"><p class="empty-table">Накладная закрыта: заявка в статусе «<?= $status_labels[$doc['request_status']] ?? $doc['request_status'] ?>».</p></div>
        <?php elseif (!$need): ?>
            <div class="card full-width"><p class="empty-table">Все позиции укомплектованы.</p></div>
        <?php else: ?>
        <form method="POST" action="">
            <div class="card full-width">
                <h2>Доступные упаковки (сначала с ближайшим сроком годности)</h2>
                <p class="hint">Отмечено столько упаковок, сколько осталось отпустить по каждой позиции. Отпустить больше, чем запрошено, система не даст.</p>
                <?php if (empty($available_units)): ?>
                    <p class="empty-table">Нет доступных упаковок по оставшимся позициям — заявку можно выполнить только частично.</p>
                <?php else: ?>
                    <table class="units-table">
                        <thead>
                            <tr>
                                <th class="checkbox-cell"></th>
                                <th>Препарат</th>
                                <th>Серия</th>
                                <th>Срок годности</th>
                                <th>Место хранения</th>
                                <th>DataMatrix</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($available_units as $u):
                                $med = (int)$u['medication_id'];
                                $checked = ($preselect_left[$med] ?? 0) > 0;
                                if ($checked) { $preselect_left[$med]--; }
                            ?>
                                <tr>
                                    <td class="checkbox-cell">
                                        <input type="checkbox" name="selected_units[]" value="<?= $u['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                    </td>
                                    <td><?= htmlspecialchars($u['mnn_name']) ?> <?= $u['trade_name'] ? '(' . htmlspecialchars($u['trade_name']) . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($u['batch_number']) ?></td>
                                    <td><?= date('d.m.Y', strtotime($u['expiry_date'])) ?></td>
                                    <td><?= htmlspecialchars($u['location_name']) ?></td>
                                    <td class="mono"><?= htmlspecialchars($u['data_matrix_code']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <button type="submit" class="btn-complete">Оформить отпуск</button>
                <?php endif; ?>
            </div>
        </form>
        <?php endif; ?>
    </div>
</body>
</html>
