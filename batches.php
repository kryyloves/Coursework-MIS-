<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$stmt = $pdo->query("
    SELECT b.*, m.mnn_name, m.trade_name,
           DATEDIFF(b.expiry_date, CURDATE()) as days_left,
           COUNT(u.id) as units_count
    FROM batches b
    JOIN medications m ON b.medication_id = m.id
    LEFT JOIN units u ON b.id = u.batch_id
    GROUP BY b.id
    ORDER BY b.expiry_date ASC
");
$batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Партии — Склад медикаментов</title>
    <style>
        .batch-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .batch-table th, .batch-table td {
            border: 1px solid #c9dff0;
            padding: 8px 10px;
            text-align: left;
        }
        .batch-table th {
            background-color: #006CDC;
            color: #ffffff;
            font-weight: bold;
        }
        .batch-table tr:nth-child(even) {
            background-color: #f7fbfe;
        }
        .status-ok { color: #28a745; font-weight: bold; }
        .status-warning { color: #ffc107; font-weight: bold; }
        .status-danger { color: #dc3545; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Журнал партий</h1>
            <p>Всего партий: <b><?= count($batches) ?></b></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="add_batch.php" class="btn-nav">Приёмка партии</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="card full-width">
            <h2>Партии лекарственных средств</h2>
            <?php if (empty($batches)): ?>
                <p class="empty-table">Партии не найдены.</p>
            <?php else: ?>
                <table class="batch-table">
                    <thead>
                        <tr>
                            <th>Медикамент</th>
                            <th>Номер серии</th>
                            <th>Срок годности</th>
                            <th>Дней до истечения</th>
                            <th>Кол-во упаковок</th>
                            <th>Статус</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($batches as $batch): ?>
                            <tr>
                                <td><?= htmlspecialchars($batch['mnn_name']) ?> <?= $batch['trade_name'] ? '(' . htmlspecialchars($batch['trade_name']) . ')' : '' ?></td>
                                <td><?= htmlspecialchars($batch['batch_number']) ?></td>
                                <td><?= date('d.m.Y', strtotime($batch['expiry_date'])) ?></td>
                                <td>
                                    <?php
                                    $days = $batch['days_left'];
                                    if ($days < 0) {
                                        echo '<span class="status-danger">Просрочено (' . $days . ' дн.)</span>';
                                    } elseif ($days < 30) {
                                        echo '<span class="status-danger">' . $days . ' дн.</span>';
                                    } elseif ($days < 90) {
                                        echo '<span class="status-warning">' . $days . ' дн.</span>';
                                    } else {
                                        echo '<span class="status-ok">' . $days . ' дн.</span>';
                                    }
                                    ?>
                                </td>
                                <td><?= $batch['units_count'] ?></td>
                                <td>
                                    <?php
                                    if ($days < 0) echo 'Просрочено';
                                    elseif ($days < 30) echo 'Критично';
                                    elseif ($days < 90) echo 'Внимание';
                                    else echo 'Норма';
                                    ?>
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
