<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

$stmt = $pdo->query("
    SELECT d.id, d.created_at, d.comment, dep.name as department_name,
           r.id as request_id, r.status as request_status,
           COUNT(di.id) as packed_count,
           (SELECT COALESCE(SUM(quantity), 0) FROM request_items WHERE request_id = r.id) as total_items
    FROM documents d
    JOIN departments dep ON d.department_id = dep.id
    JOIN requests r ON d.request_id = r.id
    LEFT JOIN document_items di ON d.id = di.document_id
    WHERE d.doc_type = 'dispense'
    GROUP BY d.id, d.created_at, d.comment, dep.name, r.id, r.status
    ORDER BY d.created_at DESC
");
$dispatches = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=5">
    <title>Отпуск медикаментов</title>
    <style>
        .dispatch-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .dispatch-table th, .dispatch-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .dispatch-table th { background-color: #006CDC; color: #fff; }
        .dispatch-table tr:nth-child(even) { background-color: #f7fbfe; }
        .status-ready { color: #28a745; font-weight: bold; }
        .status-pending { color: #ffc107; font-weight: bold; }
        .btn-dispatch {
            display: inline-block; padding: 6px 12px; border-radius: 4px;
            text-decoration: none; font-size: 13px; font-weight: bold; color: #fff;
            background-color: #006CDC;
        }
        .btn-dispatch:hover { background-color: #003AAA; }
        .btn-completed {
            display: inline-block; padding: 6px 12px; border-radius: 4px;
            font-size: 13px; font-weight: bold; color: #6c757d;
            background-color: #e9ecef; cursor: default;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Отпуск медикаментов</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="requests.php" class="btn-nav">Заявки</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="card full-width">
            <h2>Накладные на отпуск</h2>
            <?php if (empty($dispatches)): ?>
                <p class="empty-table">Накладные не найдены.</p>
            <?php else: ?>
                <table class="dispatch-table">
                    <thead>
                        <tr>
                            <th>№ накладной</th>
                            <th>Дата</th>
                            <th>Отделение</th>
                            <th>Заявка</th>
                            <th>Комплектация</th>
                            <th>Статус</th>
                            <th>Действие</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dispatches as $d):
                            $is_complete = $d['request_status'] === 'completed';
                            $is_partial  = $d['request_status'] === 'partially_completed';
                        ?>
                            <tr>
                                <td><?= $d['id'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($d['created_at'])) ?></td>
                                <td><?= htmlspecialchars($d['department_name']) ?></td>
                                <td>№<?= $d['request_id'] ?></td>
                                <td><?= $d['packed_count'] ?> / <?= $d['total_items'] ?></td>
                                <td class="<?= $is_complete ? 'status-ready' : 'status-pending' ?>">
                                    <?= $is_complete ? 'Укомплектована' : ($is_partial ? 'Частично' : 'В работе') ?>
                                </td>
                                <td>
                                    <?php if ($is_complete): ?>
                                        <a href="dispatch_process.php?id=<?= $d['id'] ?>" class="btn-completed" style="text-decoration:none;">Просмотр</a>
                                    <?php else: ?>
                                        <a href="dispatch_process.php?id=<?= $d['id'] ?>" class="btn-dispatch"><?= $is_partial ? 'Докомплектовать' : 'Укомплектовать' ?></a>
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