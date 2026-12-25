<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$stmt = $pdo->query("
    SELECT i.*, e.full_name as employee_name, sl.name as location_name,
           COUNT(ii.id) as total_units,
           SUM(ii.is_found) as found_units
    FROM inventories i
    JOIN employees e ON i.employee_id = e.id
    JOIN storage_locations sl ON i.location_id = sl.id
    LEFT JOIN inventory_items ii ON i.id = ii.inventory_id
    GROUP BY i.id, e.full_name, sl.name
    ORDER BY i.created_at DESC
");
$inventories = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=6">
    <title>Инвентаризация</title>
    <style>
        .inv-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .inv-table th, .inv-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .inv-table th { background-color: #006CDC; color: #fff; }
        .inv-table tr:nth-child(even) { background-color: #f7fbfe; }
        .btn-inv {
            display: inline-block; padding: 6px 12px; border-radius: 4px;
            text-decoration: none; font-size: 13px; font-weight: bold; color: #fff;
            background-color: #006CDC;
        }
        .btn-inv:hover { background-color: #003AAA; }
        .status-draft { color: #ffc107; font-weight: bold; }
        .status-completed { color: #28a745; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Инвентаризация</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="inventory_create.php" class="btn-nav">Новая инвентаризация</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="card full-width">
            <h2>Журнал инвентаризаций</h2>
            <?php if (empty($inventories)): ?>
                <p class="empty-table">Инвентаризации не проводились.</p>
            <?php else: ?>
                <table class="inv-table">
                    <thead>
                        <tr>
                            <th>№</th>
                            <th>Дата</th>
                            <th>Место хранения</th>
                            <th>Ответственный</th>
                            <th>Прогресс</th>
                            <th>Статус</th>
                            <th>Действие</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventories as $inv): ?>
                            <tr>
                                <td><?= $inv['id'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($inv['created_at'])) ?></td>
                                <td><?= htmlspecialchars($inv['location_name']) ?></td>
                                <td><?= htmlspecialchars($inv['employee_name']) ?></td>
                                <td><?= $inv['found_units'] ?? 0 ?> / <?= $inv['total_units'] ?? 0 ?></td>
                                <td class="<?= $inv['status'] === 'completed' ? 'status-completed' : 'status-draft' ?>">
                                    <?= $inv['status'] === 'completed' ? 'Завершена' : 'В процессе' ?>
                                </td>
                                <td>
                                    <?php if ($inv['status'] === 'draft'): ?>
                                        <a href="inventory_create.php?id=<?= $inv['id'] ?>" class="btn-inv">Продолжить</a>
                                    <?php else: ?>
                                        <a href="inventory_create.php?id=<?= $inv['id'] ?>" class="btn-inv" style="background:#6c757d;">Отчет</a>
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