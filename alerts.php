<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$success = '';
$error = '';

function scan_alerts(PDO $pdo): int
{
    $created = 0;

    // Температура
    $created += $pdo->exec("
        INSERT INTO alerts (alert_type, location_id, measurement_log_id, message)
        SELECT 'temperature', sl.id, ml.id,
               CONCAT('Температура ', ml.temperature, ' °C вне диапазона ', sl.min_temp, '…', sl.max_temp,
                      ' °C (', sl.name, ', ', DATE_FORMAT(ml.recorded_at, '%d.%m %H:%i'), ')')
        FROM measurement_logs ml
        JOIN sensors s ON s.id = ml.sensor_id
        JOIN storage_locations sl ON sl.id = s.location_id
        WHERE ml.recorded_at >= NOW() - INTERVAL 72 HOUR
          AND (ml.temperature < sl.min_temp OR ml.temperature > sl.max_temp)
          AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.measurement_log_id = ml.id AND a.alert_type = 'temperature')
    ");

    // Влажность
    $created += $pdo->exec("
        INSERT INTO alerts (alert_type, location_id, measurement_log_id, message)
        SELECT 'humidity', sl.id, ml.id,
               CONCAT('Влажность ', ml.humidity, ' % вне диапазона ', sl.min_humidity, '…', sl.max_humidity,
                      ' % (', sl.name, ', ', DATE_FORMAT(ml.recorded_at, '%d.%m %H:%i'), ')')
        FROM measurement_logs ml
        JOIN sensors s ON s.id = ml.sensor_id
        JOIN storage_locations sl ON sl.id = s.location_id
        WHERE ml.recorded_at >= NOW() - INTERVAL 72 HOUR
          AND ml.humidity IS NOT NULL
          AND (ml.humidity < sl.min_humidity OR ml.humidity > sl.max_humidity)
          AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.measurement_log_id = ml.id AND a.alert_type = 'humidity')
    ");

    // Сроки годности (одно открытое уведомление на партию)
    $created += $pdo->exec("
        INSERT INTO alerts (alert_type, batch_id, message)
        SELECT 'expiry', b.id,
               CONCAT('Партия ', b.batch_number, ' (', COALESCE(m.trade_name, m.mnn_name), '): ',
                      IF(b.expiry_date < CURDATE(), 'срок годности истёк',
                         CONCAT('срок годности истекает через ', DATEDIFF(b.expiry_date, CURDATE()), ' дн.')),
                      ', на складе ', COUNT(u.id), ' уп.')
        FROM batches b
        JOIN medications m ON m.id = b.medication_id
        JOIN units u ON u.batch_id = b.id AND u.status IN ('available', 'quarantine')
        WHERE b.expiry_date <= CURDATE() + INTERVAL 30 DAY
          AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.batch_id = b.id AND a.alert_type = 'expiry' AND a.resolved_at IS NULL)
        GROUP BY b.id, b.batch_number, m.trade_name, m.mnn_name, b.expiry_date
    ");

    // Поверка датчиков (одно открытое уведомление на место хранения)
    $created += $pdo->exec("
        INSERT INTO alerts (alert_type, location_id, message)
        SELECT 'calibration', sl.id,
               CONCAT('Датчик ', s.serial_number, ' (', sl.name, '): ',
                      IF(s.calibration_due_date < CURDATE(),
                         CONCAT('срок поверки истёк ', DATEDIFF(CURDATE(), s.calibration_due_date), ' дн. назад'),
                         CONCAT('поверка через ', DATEDIFF(s.calibration_due_date, CURDATE()), ' дн.')))
        FROM sensors s
        JOIN storage_locations sl ON sl.id = s.location_id
        WHERE s.is_active = 1
          AND s.calibration_due_date <= CURDATE() + INTERVAL 14 DAY
          AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.location_id = sl.id AND a.alert_type = 'calibration' AND a.resolved_at IS NULL)
    ");

    return $created;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'] ?? '';
    $alert_id = (int)($_POST['alert_id'] ?? 0);

    try {
        if ($action === 'scan') {
            $n = scan_alerts($pdo);
            $success = $n > 0 ? "Создано новых уведомлений: {$n}." : 'Новых нарушений не найдено.';
        } elseif ($alert_id > 0) {
            $stmt = $pdo->prepare("SELECT * FROM alerts WHERE id = ?");
            $stmt->execute([$alert_id]);
            $alert = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$alert) {
                $error = 'Уведомление не найдено.';
            } elseif ($action === 'resolve') {
                $pdo->prepare("UPDATE alerts SET resolved_at = NOW(), resolved_by = ? WHERE id = ? AND resolved_at IS NULL")
                    ->execute([$current_user['id'], $alert_id]);
                $success = "Уведомление №{$alert_id} закрыто.";
            } elseif ($action === 'quarantine') {
                // Запрет на отпуск: все доступные упаковки места хранения или партии -> карантин
                if (in_array($alert['alert_type'], ['temperature', 'humidity'], true) && $alert['location_id']) {
                    $stmt = $pdo->prepare("UPDATE units SET status = 'quarantine' WHERE location_id = ? AND status = 'available'");
                    $stmt->execute([$alert['location_id']]);
                } elseif ($alert['alert_type'] === 'expiry' && $alert['batch_id']) {
                    $stmt = $pdo->prepare("UPDATE units SET status = 'quarantine' WHERE batch_id = ? AND status = 'available'");
                    $stmt->execute([$alert['batch_id']]);
                } else {
                    $stmt = null;
                }
                $success = $stmt ? "Введён запрет на отпуск: в карантин переведено упаковок — {$stmt->rowCount()}." : 'Для этого уведомления запрет не применяется.';
            }
        }
    } catch (PDOException $e) {
        $error = 'Ошибка: ' . $e->getMessage();
    }
}

$open_alerts = $pdo->query("
    SELECT a.*, sl.name AS location_name, b.batch_number,
           (SELECT COUNT(*) FROM units u
             WHERE u.status = 'available'
               AND ((a.alert_type IN ('temperature','humidity') AND u.location_id = a.location_id)
                 OR (a.alert_type = 'expiry' AND u.batch_id = a.batch_id))) AS available_units
    FROM alerts a
    LEFT JOIN storage_locations sl ON sl.id = a.location_id
    LEFT JOIN batches b ON b.id = a.batch_id
    WHERE a.resolved_at IS NULL
    ORDER BY a.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$resolved_alerts = $pdo->query("
    SELECT a.*, e.full_name AS resolved_by_name
    FROM alerts a
    LEFT JOIN employees e ON e.id = a.resolved_by
    WHERE a.resolved_at IS NOT NULL
    ORDER BY a.resolved_at DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

$type_labels = [
    'temperature' => 'Температура',
    'humidity'    => 'Влажность',
    'expiry'      => 'Срок годности',
    'calibration' => 'Поверка датчика',
];
$type_colors = [
    'temperature' => '#E54032',
    'humidity'    => '#e0a800',
    'expiry'      => '#c0352a',
    'calibration' => '#6c757d',
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Уведомления — Склад медикаментов</title>
    <style>
        .alert-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .alert-table th, .alert-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; vertical-align: top; }
        .alert-table th { background-color: #006CDC; color: #fff; }
        .alert-table tr:nth-child(even) { background-color: #f7fbfe; }
        .type-badge { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; color: #fff; white-space: nowrap; }
        .btn-small { padding: 5px 10px; border: none; border-radius: 4px; font-size: 12px; font-weight: bold; color: #fff; cursor: pointer; margin: 2px 0; }
        .btn-resolve { background: #28a745; }
        .btn-resolve:hover { background: #218838; }
        .btn-quarantine { background: #E54032; }
        .btn-quarantine:hover { background: #c0352a; }
        .btn-scan { padding: 10px 18px; background: #006CDC; color: #fff; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-scan:hover { background: #003AAA; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; font-size: 14px; }
        .alert-success { background: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .muted { color: #777; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Уведомления о нарушениях</h1>
            <p>Открытых уведомлений: <b><?= count($open_alerts) ?></b></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="temperatures.php" class="btn-nav">Температуры</a>
                <a href="write_offs.php" class="btn-nav">Списания</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card full-width">
            <div class="toolbar">
                <h2 style="margin:0;">Открытые уведомления</h2>
                <form method="POST"><input type="hidden" name="action" value="scan"><button type="submit" class="btn-scan">Проверить сейчас</button></form>
            </div>
            <?php if (empty($open_alerts)): ?>
                <p class="empty-table">Открытых уведомлений нет.</p>
            <?php else: ?>
                <table class="alert-table">
                    <thead>
                        <tr><th>№</th><th>Создано</th><th>Тип</th><th>Описание</th><th>Доступно упаковок</th><th>Действия</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($open_alerts as $a): ?>
                            <tr>
                                <td><?= $a['id'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($a['created_at'])) ?></td>
                                <td><span class="type-badge" style="background: <?= $type_colors[$a['alert_type']] ?? '#6c757d' ?>"><?= $type_labels[$a['alert_type']] ?? $a['alert_type'] ?></span></td>
                                <td><?= htmlspecialchars($a['message']) ?></td>
                                <td><?= $a['alert_type'] === 'calibration' ? '—' : $a['available_units'] ?></td>
                                <td>
                                    <?php if ($a['alert_type'] !== 'calibration' && $a['available_units'] > 0): ?>
                                        <form method="POST" onsubmit="return confirm('Перевести <?= (int)$a['available_units'] ?> уп. в карантин (запрет на отпуск)?');">
                                            <input type="hidden" name="action" value="quarantine">
                                            <input type="hidden" name="alert_id" value="<?= $a['id'] ?>">
                                            <button type="submit" class="btn-small btn-quarantine">Запретить отпуск</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="resolve">
                                        <input type="hidden" name="alert_id" value="<?= $a['id'] ?>">
                                        <button type="submit" class="btn-small btn-resolve">Закрыть</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="card full-width" style="margin-top: 20px;">
            <h2>Закрытые уведомления (последние 20)</h2>
            <?php if (empty($resolved_alerts)): ?>
                <p class="empty-table">Закрытых уведомлений нет.</p>
            <?php else: ?>
                <table class="alert-table">
                    <thead><tr><th>№</th><th>Тип</th><th>Описание</th><th>Закрыто</th><th>Кем</th></tr></thead>
                    <tbody>
                        <?php foreach ($resolved_alerts as $a): ?>
                            <tr>
                                <td><?= $a['id'] ?></td>
                                <td><?= $type_labels[$a['alert_type']] ?? $a['alert_type'] ?></td>
                                <td><?= htmlspecialchars($a['message']) ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($a['resolved_at'])) ?></td>
                                <td><?= htmlspecialchars($a['resolved_by_name'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p class="muted" style="margin-top:10px;">Упаковки, переведённые в карантин, списываются на странице «Списания» или возвращаются поставщику на странице «Возвраты».</p>
        </div>
    </div>
</body>
</html>
