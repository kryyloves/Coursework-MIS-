<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$success = '';
$error = '';

// ОБРАБОТКА ФОРМЫ СПИСАНИЯ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'write_off') {
    $selected_units = $_POST['selected_units'] ?? [];
    $reason = trim($_POST['reason'] ?? '');
    $comment = trim($_POST['comment'] ?? '');
    
    if (empty($selected_units)) {
        $error = 'Выберите хотя бы одну упаковку для списания';
    } elseif (empty($reason)) {
        $error = 'Укажите причину списания';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Создаём документ списания
            $stmt = $pdo->prepare("
                INSERT INTO documents (doc_type, employee_id, department_id, comment) 
                VALUES ('write_off', ?, NULL, ?)
            ");
            $stmt->execute([$current_user['id'], $reason . ': ' . $comment]);
            $doc_id = $pdo->lastInsertId();
            
            // 2. Для каждой выбранной упаковки: меняем статус и добавляем в позиции документа
            $stmt_update = $pdo->prepare("UPDATE units SET status = 'written_off' WHERE id = ? AND status IN ('available', 'quarantine')");
            $selected_units = array_unique(array_map('intval', $selected_units));
            $stmt_insert = $pdo->prepare("INSERT INTO document_items (document_id, unit_id) VALUES (?, ?)");
            
            $count = 0;
            foreach ($selected_units as $unit_id) {
                $stmt_update->execute([$unit_id]);
                if ($stmt_update->rowCount() > 0) {
                    $stmt_insert->execute([$doc_id, $unit_id]);
                    $count++;
                }
            }
            
            $pdo->commit();
            
            if ($count > 0) {
                $success = "Успешно списано упаковок: {$count}. Документ №{$doc_id} создан и поставлен в очередь отправки в «Честный ЗНАК».";
            } else {
                $error = 'Не удалось списать выбранные упаковки (возможно, они уже не доступны)';
            }
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Ошибка при списании: ' . $e->getMessage();
        }
    }
}

// ПОЛУЧЕНИЕ УПАКОВОК, ПОДЛЕЖАЩИХ СПИСАНИЮ

// Упаковки с истекшим сроком годности
$stmt = $pdo->query("
    SELECT u.id, u.data_matrix_code, u.received_at,
           m.mnn_name, m.trade_name,
           b.batch_number, b.expiry_date,
           sl.name as location_name,
           'expired' as write_off_reason
    FROM units u
    JOIN batches b ON u.batch_id = b.id
    JOIN medications m ON b.medication_id = m.id
    JOIN storage_locations sl ON u.location_id = sl.id
    WHERE u.status = 'available' AND b.expiry_date < CURDATE()
    ORDER BY b.expiry_date ASC
");
$expired_units = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Упаковки с нарушением температурного режима (за последние 24 часа)
$stmt = $pdo->query("
    SELECT u.id, u.data_matrix_code,
           m.mnn_name, m.trade_name,
           b.batch_number,
           sl.name as location_name,
           CASE WHEN MAX(ml.temperature) > sl.max_temp THEN MAX(ml.temperature)
                ELSE MIN(ml.temperature) END as violation_temp,
           sl.min_temp, sl.max_temp,
           MAX(ml.recorded_at) as last_violation
    FROM units u
    JOIN batches b ON u.batch_id = b.id
    JOIN medications m ON b.medication_id = m.id
    JOIN storage_locations sl ON u.location_id = sl.id
    JOIN sensors s ON sl.id = s.location_id
    JOIN measurement_logs ml ON s.id = ml.sensor_id
    WHERE u.status IN ('available', 'quarantine')
    AND (ml.temperature < sl.min_temp OR ml.temperature > sl.max_temp)
    AND ml.recorded_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    GROUP BY u.id, u.data_matrix_code, m.mnn_name, m.trade_name, b.batch_number,
             sl.name, sl.min_temp, sl.max_temp
    ORDER BY last_violation DESC, u.id
");
$temperature_violation_units = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Упаковки в карантине (запрет на отпуск)
$stmt = $pdo->query("
    SELECT u.id, u.data_matrix_code, m.mnn_name, m.trade_name,
           b.batch_number, b.expiry_date, sl.name as location_name
    FROM units u
    JOIN batches b ON u.batch_id = b.id
    JOIN medications m ON b.medication_id = m.id
    LEFT JOIN storage_locations sl ON u.location_id = sl.id
    WHERE u.status = 'quarantine'
    ORDER BY m.mnn_name, u.id
");
$quarantine_units = $stmt->fetchAll(PDO::FETCH_ASSOC);

// История списаний (последние 10 документов)
$stmt = $pdo->query("
    SELECT d.id, d.created_at, d.comment, e.full_name as employee_name,
           COUNT(di.id) as units_count,
           GROUP_CONCAT(DISTINCT m.mnn_name SEPARATOR ', ') as medications
    FROM documents d
    JOIN employees e ON d.employee_id = e.id
    LEFT JOIN document_items di ON d.id = di.document_id
    LEFT JOIN units u ON di.unit_id = u.id
    LEFT JOIN batches b ON u.batch_id = b.id
    LEFT JOIN medications m ON b.medication_id = m.id
    WHERE d.doc_type = 'write_off'
    GROUP BY d.id, d.created_at, d.comment, e.full_name
    ORDER BY d.created_at DESC
    LIMIT 10
");
$write_off_history = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Списания — Склад медикаментов</title>
    <style>
        .write-off-section {
            margin-bottom: 25px;
        }
        .write-off-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .write-off-table th, .write-off-table td {
            border: 1px solid #c9dff0;
            padding: 8px 10px;
            text-align: left;
        }
        .write-off-table th {
            background-color: #006CDC;
            color: #ffffff;
            font-weight: bold;
        }
        .write-off-table tr:nth-child(even) {
            background-color: #f7fbfe;
        }
        .checkbox-cell {
            width: 40px;
            text-align: center;
        }
        .reason-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
        }
        .reason-expired {
            background-color: #fde8e6;
            color: #E54032;
        }
        .reason-temperature {
            background-color: #fff3cd;
            color: #856404;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #1A1A10;
        }
        .form-group select,
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 2px solid #c9dff0;
            border-radius: 6px;
            font-size: 14px;
        }
        .form-group select:focus,
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #006CDC;
        }
        .btn-primary {
            width: 100%;
            padding: 12px;
            background-color: #E54032;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s ease;
        }
        .btn-primary:hover {
            background-color: #c0352a;
        }
        .alert {
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .alert-success {
            background-color: #e8f5e9;
            color: #28a745;
            border: 1px solid #28a745;
        }
        .alert-error {
            background-color: #fde8e6;
            color: #E54032;
            border: 1px solid #E54032;
        }
        .history-item {
            padding: 12px;
            border: 1px solid #c9dff0;
            border-radius: 6px;
            margin-bottom: 10px;
            background-color: #f7fbfe;
        }
        .history-item strong {
            color: #006CDC;
        }
        .empty-section {
            color: #888888;
            font-style: italic;
            padding: 15px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Управление списаниями медикаментов</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="batches.php" class="btn-nav">Партии</a>
                <a href="temperatures.php" class="btn-nav">Температуры</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="action" value="write_off">

            <!-- УПАКОВКИ С ИСТЕКШИМ СРОКОМ -->
            <div class="card write-off-section">
                <h2>Упаковки с истекшим сроком годности</h2>
                <?php if (empty($expired_units)): ?>
                    <p class="empty-section">Упаковок с истекшим сроком не найдено</p>
                <?php else: ?>
                    <table class="write-off-table">
                        <thead>
                            <tr>
                                <th class="checkbox-cell"><input type="checkbox" id="select_all_expired" onclick="toggleCheckboxes('expired', this.checked)"></th>
                                <th>Препарат</th>
                                <th>Серия</th>
                                <th>Срок годности</th>
                                <th>Место хранения</th>
                                <th>DataMatrix</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expired_units as $unit): ?>
                                <tr>
                                    <td class="checkbox-cell">
                                        <input type="checkbox" name="selected_units[]" value="<?= $unit['id'] ?>" class="checkbox-expired">
                                    </td>
                                    <td><?= htmlspecialchars($unit['mnn_name']) ?> <?= $unit['trade_name'] ? '(' . htmlspecialchars($unit['trade_name']) . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($unit['batch_number']) ?></td>
                                    <td><span class="reason-badge reason-expired"><?= date('d.m.Y', strtotime($unit['expiry_date'])) ?></span></td>
                                    <td><?= htmlspecialchars($unit['location_name']) ?></td>
                                    <td class="mono"><?= htmlspecialchars($unit['data_matrix_code']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- УПАКОВКИ С НАРУШЕНИЕМ ТЕМПЕРАТУРЫ -->
            <div class="card write-off-section">
                <h2>Упаковки с нарушением условий хранения</h2>
                <?php if (empty($temperature_violation_units)): ?>
                    <p class="empty-section">Упаковок с нарушениями температуры не найдено</p>
                <?php else: ?>
                    <table class="write-off-table">
                        <thead>
                            <tr>
                                <th class="checkbox-cell"><input type="checkbox" id="select_all_temp" onclick="toggleCheckboxes('temp', this.checked)"></th>
                                <th>Препарат</th>
                                <th>Серия</th>
                                <th>Нарушение</th>
                                <th>Место хранения</th>
                                <th>DataMatrix</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($temperature_violation_units as $unit): ?>
                                <tr>
                                    <td class="checkbox-cell">
                                        <input type="checkbox" name="selected_units[]" value="<?= $unit['id'] ?>" class="checkbox-temp">
                                    </td>
                                    <td><?= htmlspecialchars($unit['mnn_name']) ?> <?= $unit['trade_name'] ? '(' . htmlspecialchars($unit['trade_name']) . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($unit['batch_number']) ?></td>
                                    <td>
                                        <span class="reason-badge reason-temperature">
                                            <?= $unit['violation_temp'] ?>°C (норма: <?= $unit['min_temp'] ?>–<?= $unit['max_temp'] ?>°C)
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($unit['location_name']) ?></td>
                                    <td class="mono"><?= htmlspecialchars($unit['data_matrix_code']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- УПАКОВКИ В КАРАНТИНЕ -->
            <div class="card write-off-section">
                <h2>Упаковки в карантине (запрет на отпуск)</h2>
                <?php if (empty($quarantine_units)): ?>
                    <p class="empty-section">Упаковок в карантине нет</p>
                <?php else: ?>
                    <table class="write-off-table">
                        <thead>
                            <tr>
                                <th class="checkbox-cell"><input type="checkbox" onclick="toggleCheckboxes('quar', this.checked)"></th>
                                <th>Препарат</th>
                                <th>Серия</th>
                                <th>Срок годности</th>
                                <th>Место хранения</th>
                                <th>DataMatrix</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quarantine_units as $unit): ?>
                                <tr>
                                    <td class="checkbox-cell">
                                        <input type="checkbox" name="selected_units[]" value="<?= $unit['id'] ?>" class="checkbox-quar">
                                    </td>
                                    <td><?= htmlspecialchars($unit['mnn_name']) ?> <?= $unit['trade_name'] ? '(' . htmlspecialchars($unit['trade_name']) . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($unit['batch_number']) ?></td>
                                    <td><?= date('d.m.Y', strtotime($unit['expiry_date'])) ?></td>
                                    <td><?= htmlspecialchars($unit['location_name'] ?? '—') ?></td>
                                    <td class="mono"><?= htmlspecialchars($unit['data_matrix_code']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- ФОРМА СПИСАНИЯ -->
            <?php if (!empty($expired_units) || !empty($temperature_violation_units) || !empty($quarantine_units)): ?>
            <div class="card write-off-section">
                <h2>Оформление списания</h2>

                <div class="form-group">
                    <label for="reason">Причина списания:</label>
                    <select id="reason" name="reason" required>
                        <option value="">-- Выберите причину --</option>
                        <option value="Истек срок годности">Истек срок годности</option>
                        <option value="Нарушение условий хранения">Нарушение условий хранения</option>
                        <option value="Повреждение упаковки">Повреждение упаковки</option>
                        <option value="Утрата препарата">Утрата препарата</option>
                        <option value="Другое">Другое</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="comment">Комментарий:</label>
                    <textarea id="comment" name="comment" rows="3" placeholder="Дополнительная информация о списании..."></textarea>
                </div>

                <button type="submit" class="btn-primary">Списать выбранные упаковки</button>

                <p style="margin-top: 15px; font-size: 12px; color: #666;">
                    После списания документ попадёт в очередь отправки в систему «Честный ЗНАК» (раздел <a href="mdlp.php">Честный ЗНАК</a>)
                </p>
            </div>
            <?php endif; ?>
        </form>

        <!-- ИСТОРИЯ СПИСАНИЙ -->
        <div class="card full-width">
            <h2>История списаний</h2>
            <?php if (empty($write_off_history)): ?>
                <p class="empty-section">История списаний пуста</p>
            <?php else: ?>
                <?php foreach ($write_off_history as $doc): ?>
                    <div class="history-item">
                        <strong>Документ №<?= $doc['id'] ?></strong> от <?= date('d.m.Y H:i', strtotime($doc['created_at'])) ?><br>
                        <b>Оформил:</b> <?= htmlspecialchars($doc['employee_name']) ?><br>
                        <b>Причина:</b> <?= htmlspecialchars($doc['comment']) ?><br>
                        <b>Упаковок списано:</b> <?= $doc['units_count'] ?><br>
                        <b>Препараты:</b> <?= htmlspecialchars($doc['medications']) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function toggleCheckboxes(type, checked) {
            const checkboxes = document.querySelectorAll('.checkbox-' + type);
            checkboxes.forEach(cb => cb.checked = checked);
        }
    </script>
</body>
</html>
