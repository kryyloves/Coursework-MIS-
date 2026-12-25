<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$inv_id = (int)($_GET['id'] ?? 0);
$success = '';
$error = '';

// Создание новой инвентаризации
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['save_items'])) {
    $location_id = (int)($_POST['location_id'] ?? 0);
    if ($location_id > 0) {
        $stmt = $pdo->prepare("INSERT INTO inventories (employee_id, location_id) VALUES (?, ?)");
        $stmt->execute([$current_user['id'], $location_id]);
        $inv_id = $pdo->lastInsertId();
        header("Location: inventory_create.php?id=$inv_id");
        exit;
    }
}

// Сохранение результатов сканирования
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_items'])) {
    if (!$inv_id) { header('Location: inventory.php'); exit; }
    
    $found_units = $_POST['found_units'] ?? [];
    
    try {
        $pdo->beginTransaction();
        
        // Сбрасываем старые отметки
        $pdo->prepare("UPDATE inventory_items SET is_found = 0, scanned_at = NULL WHERE inventory_id = ?")->execute([$inv_id]);
        
        // Применяем новые
        $stmt = $pdo->prepare("UPDATE inventory_items SET is_found = 1, scanned_at = NOW() WHERE inventory_id = ? AND unit_id = ?");
        foreach ($found_units as $unit_id) {
            $stmt->execute([$inv_id, $unit_id]);
        }
        
        // Завершаем инвентаризацию
        $pdo->prepare("UPDATE inventories SET status = 'completed', completed_at = NOW() WHERE id = ?")->execute([$inv_id]);
        
        $pdo->commit();
        $success = 'Инвентаризация завершена. Отчет сформирован.';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = 'Ошибка: ' . $e->getMessage();
    }
}

// Получение данных инвентаризации
$inventory = null;
$units = [];
$locations = [];

if ($inv_id > 0) {
    $stmt = $pdo->prepare("
        SELECT i.*, sl.name as location_name 
        FROM inventories i 
        JOIN storage_locations sl ON i.location_id = sl.id 
        WHERE i.id = ?
    ");
    $stmt->execute([$inv_id]);
    $inventory = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$inventory) { header('Location: inventory.php'); exit; }
    
    // Получаем все упаковки в этом месте хранения
    if ($inventory['status'] === 'completed') {
        // Для завершенной инвентаризации показываем упаковки из inventory_items
        $stmt = $pdo->prepare("
            SELECT u.id, u.data_matrix_code, u.status,
                m.mnn_name, m.trade_name, b.batch_number, b.expiry_date
            FROM inventory_items ii
            JOIN units u ON ii.unit_id = u.id
            JOIN batches b ON u.batch_id = b.id
            JOIN medications m ON b.medication_id = m.id
            WHERE ii.inventory_id = ?
            ORDER BY m.mnn_name, b.expiry_date
        ");
        $stmt->execute([$inv_id]);
    } else {
        // Для инвентаризации в процессе показываем текущие доступные упаковки
        $stmt = $pdo->prepare("
            SELECT u.id, u.data_matrix_code, u.status,
                m.mnn_name, m.trade_name, b.batch_number, b.expiry_date
            FROM units u
            JOIN batches b ON u.batch_id = b.id
            JOIN medications m ON b.medication_id = m.id
            WHERE u.location_id = ? AND u.status = 'available'
            ORDER BY m.mnn_name, b.expiry_date
        ");
        $stmt->execute([$inventory['location_id']]);
    }
    $units = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Получаем текущие отметки
    $stmt = $pdo->prepare("SELECT unit_id, is_found FROM inventory_items WHERE inventory_id = ?");
    $stmt->execute([$inv_id]);
    $marks = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $marks[$row['unit_id']] = $row['is_found'];
    }
    
    // Если инвентаризация только создана, добавляем позиции
    if (empty($marks) && !empty($units)) {
        $stmt = $pdo->prepare("INSERT INTO inventory_items (inventory_id, unit_id, is_found) VALUES (?, ?, 0)");
        foreach ($units as $u) {
            $stmt->execute([$inv_id, $u['id']]);
        }
    }
} else {
    // Выбор места хранения для новой инвентаризации
    $stmt = $pdo->query("SELECT id, name FROM storage_locations ORDER BY name");
    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=6">
    <title><?= $inv_id ? 'Инвентаризация №' . $inv_id : 'Новая инвентаризация' ?></title>
    <style>
        .form-container { max-width: 600px; margin: 20px auto; background: #fff; padding: 25px; border-radius: 8px; border: 1px solid #c9dff0; }
        .form-container h2 { color: #006CDC; margin-bottom: 20px; text-align: center; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group select { width: 100%; padding: 10px; border: 2px solid #c9dff0; border-radius: 6px; font-size: 14px; }
        .btn-primary { width: 100%; padding: 12px; background: #006CDC; color: #fff; border: none; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; }
        .btn-primary:hover { background: #003AAA; }
        
        .units-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .units-table th, .units-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .units-table th { background-color: #006CDC; color: #fff; }
        .units-table tr:nth-child(even) { background-color: #f7fbfe; }
        .checkbox-cell { width: 40px; text-align: center; }
        .missing-row { background-color: #fde8e6 !important; }
        .missing-text { color: #E54032; font-weight: bold; }
        
        .summary { margin-top: 20px; padding: 15px; background: #f7fbfe; border-radius: 6px; border: 1px solid #c9dff0; }
        .summary p { margin: 5px 0; font-size: 14px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1><?= $inv_id ? 'Инвентаризация №' . $inv_id : 'Новая инвентаризация' ?></h1>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="inventory.php" class="btn-nav">Журнал</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success" style="padding:12px 15px;border-radius:6px;margin-bottom:15px;background:#e8f5e9;color:#28a745;border:1px solid #28a745;"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error" style="padding:12px 15px;border-radius:6px;margin-bottom:15px;background:#fde8e6;color:#E54032;border:1px solid #E54032;"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <?php if (!$inv_id): ?>
            <div class="form-container">
                <h2>Выберите место хранения</h2>
                <form method="POST">
                    <div class="form-group">
                        <label>Место хранения:</label>
                        <select name="location_id" required>
                            <option value="">-- Выберите --</option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-primary">Начать инвентаризацию</button>
                </form>
            </div>
        <?php else: ?>
            <div class="card full-width">
                <h2>Место хранения: <?= htmlspecialchars($inventory['location_name']) ?></h2>
                <p style="color:#555; margin-bottom:15px;">Отметьте упаковки, которые физически найдены на месте (имитация сканирования DataMatrix).</p>
                
                <form method="POST">
                    <table class="units-table">
                        <thead>
                            <tr>
                                <th class="checkbox-cell"><input type="checkbox" id="select_all" <?= $inventory['status'] === 'completed' ? 'disabled' : '' ?> onclick="toggleAll(this.checked)"></th>
                                <th>Препарат</th>
                                <th>Серия</th>
                                <th>Срок годности</th>
                                <th>DataMatrix</th>
                                <th>Статус</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($units as $u): 
                                $is_found = $marks[$u['id']] ?? 0;
                                $is_missing = !$is_found && $inventory['status'] === 'completed';
                            ?>
                                <tr class="<?= $is_missing ? 'missing-row' : '' ?>">
                                    <td class="checkbox-cell">
                                        <input type="checkbox" name="found_units[]" value="<?= $u['id'] ?>" 
                                            <?= $is_found ? 'checked' : '' ?> 
                                            <?= $inventory['status'] === 'completed' ? 'disabled' : '' ?>>
                                    </td>
                                    <td><?= htmlspecialchars($u['mnn_name']) ?> <?= $u['trade_name'] ? '('.$u['trade_name'].')' : '' ?></td>
                                    <td><?= htmlspecialchars($u['batch_number']) ?></td>
                                    <td><?= date('d.m.Y', strtotime($u['expiry_date'])) ?></td>
                                    <td class="mono"><?= htmlspecialchars($u['data_matrix_code']) ?></td>
                                    <td class="<?= $is_missing ? 'missing-text' : '' ?>">
                                        <?= $is_missing ? 'Не найдено' : ($is_found ? 'Найдено' : '—') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($inventory['status'] === 'draft'): ?>
                        <button type="submit" name="save_items" class="btn-primary" style="margin-top:20px; max-width:300px;">Завершить инвентаризацию</button>
                    <?php endif; ?>
                </form>

                <?php if ($inventory['status'] === 'completed'): 
                    $total = count($units);
                    $found = array_sum($marks);
                    $missing = $total - $found;
                ?>
                    <div class="summary">
                        <h3 style="color:#006CDC; margin-bottom:10px;">Итоги инвентаризации</h3>
                        <p><b>Всего учтено:</b> <?= $total ?></p>
                        <p><b>Найдено:</b> <span style="color:#28a745; font-weight:bold;"><?= $found ?></span></p>
                        <p><b>Не найдено (расхождение):</b> <span style="color:#E54032; font-weight:bold;"><?= $missing ?></span></p>
                        <p style="margin-top:10px; font-size:12px; color:#666;">Завершена: <?= date('d.m.Y H:i', strtotime($inventory['completed_at'])) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function toggleAll(checked) {
            document.querySelectorAll('input[name="found_units[]"]').forEach(cb => cb.checked = checked);
        }
    </script>
</body>
</html>