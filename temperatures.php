<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$stmt = $pdo->query("
    SELECT ml.*, s.serial_number, sl.name as location_name, sl.location_type,
           sl.min_temp, sl.max_temp,
           CASE 
               WHEN ml.temperature < sl.min_temp THEN 'violation_low'
               WHEN ml.temperature > sl.max_temp THEN 'violation_high'
               ELSE 'normal'
           END as status
    FROM measurement_logs ml
    JOIN sensors s ON ml.sensor_id = s.id
    JOIN storage_locations sl ON s.location_id = sl.id
    ORDER BY ml.recorded_at DESC
    LIMIT 100
");
$measurements = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Температуры — Склад медикаментов</title>
    <style>
        .temp-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .temp-table th, .temp-table td {
            border: 1px solid #c9dff0;
            padding: 8px 10px;
            text-align: left;
        }
        .temp-table th {
            background-color: #006CDC;
            color: #ffffff;
            font-weight: bold;
        }
        .temp-table tr:nth-child(even) {
            background-color: #f7fbfe;
        }
        .status-normal { color: #28a745; font-weight: bold; }
        .status-violation { color: #dc3545; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Журнал температур</h1>
            <p>Последние 100 измерений</p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="card full-width">
            <h2>Показания датчиков</h2>
            <?php if (empty($measurements)): ?>
                <p class="empty-table">Измерения не найдены.</p>
            <?php else: ?>
                <table class="temp-table">
                    <thead>
                        <tr>
                            <th>Время</th>
                            <th>Датчик</th>
                            <th>Место хранения</th>
                            <th>Температура</th>
                            <th>Допустимый диапазон</th>
                            <th>Статус</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($measurements as $m): ?>
                            <tr>
                                <td><?= date('d.m.Y H:i', strtotime($m['recorded_at'])) ?></td>
                                <td><?= htmlspecialchars($m['serial_number']) ?></td>
                                <td><?= htmlspecialchars($m['location_name']) ?> (<?= $m['location_type'] ?>)</td>
                                <td><?= $m['temperature'] ?>°C</td>
                                <td><?= $m['min_temp'] ?>°C ... <?= $m['max_temp'] ?>°C</td>
                                <td>
                                    <?php if ($m['status'] === 'normal'): ?>
                                        <span class="status-normal">Норма</span>
                                    <?php else: ?>
                                        <span class="status-violation">
                                            Нарушение (<?= $m['status'] === 'violation_low' ? 'ниже' : 'выше' ?> нормы)
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
