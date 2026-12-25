<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$filter = $_GET['status'] ?? 'all';

$sql = "
    SELECT r.*, d.name as department_name, e.full_name as employee_name,
           COUNT(ri.id) as items_count
    FROM requests r
    JOIN departments d ON r.department_id = d.id
    JOIN employees e ON r.employee_id = e.id
    LEFT JOIN request_items ri ON r.id = ri.request_id
";

$where = [];
$params = [];
if ($filter !== 'all') {
    $where[] = "r.status = :status";
    $params['status'] = $filter;
}
if ($current_user['role'] === 'department_staff') {
    $where[] = "r.department_id = :dep";
    $params['dep'] = (int)$current_user['department_id'];
}
if ($where) {
    $sql .= " WHERE " . implode(' AND ', $where);
}

$sql .= " GROUP BY r.id ORDER BY r.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$status_labels = [
    'new' => 'Новая',
    'approved' => 'Одобрена',
    'rejected' => 'Отклонена',
    'partially_completed' => 'Выполнена частично',
    'completed' => 'Выполнена'
];
$status_colors = [
    'new' => '#006CDC',
    'approved' => '#28a745',
    'rejected' => '#E54032',
    'partially_completed' => '#e0a800',
    'completed' => '#6c757d'
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=3">
    <title>Заявки отделений</title>
    <style>
        .filter-nav { margin-bottom: 15px; display: flex; gap: 10px; flex-wrap: wrap; }
        .filter-btn {
            padding: 6px 14px; border-radius: 15px; text-decoration: none;
            font-size: 13px; font-weight: bold; background: #fff; color: #006CDC;
            border: 1px solid #c9dff0; transition: 0.2s;
        }
        .filter-btn.active { background: #006CDC; color: #fff; }
        .filter-btn:hover { background: #E1EFFA; }
        .filter-btn.active:hover { background: #003AAA; }
        
        .req-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .req-table th, .req-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .req-table th { background-color: #006CDC; color: #fff; font-weight: bold; }
        .req-table tr:nth-child(even) { background-color: #f7fbfe; }
        .status-badge {
            display: inline-block; padding: 3px 10px; border-radius: 12px;
            font-size: 12px; font-weight: bold; color: #fff;
        }
        .btn-action {
            display: inline-block; padding: 6px 12px; border-radius: 4px;
            text-decoration: none; font-size: 13px; font-weight: bold; color: #fff;
        }
        .btn-process { background-color: #006CDC; }
        .btn-process:hover { background-color: #003AAA; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Заявки отделений</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="dispatch.php" class="btn-nav">Отпуск</a>
                <a href="add_request.php" class="btn-nav">Создать заявку</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="card full-width">
            <h2>Реестр заявок</h2>
            
            <div class="filter-nav">
                <a href="requests.php?status=all" class="filter-btn <?= $filter === 'all' ? 'active' : '' ?>">Все</a>
                <a href="requests.php?status=new" class="filter-btn <?= $filter === 'new' ? 'active' : '' ?>">Новые</a>
                <a href="requests.php?status=approved" class="filter-btn <?= $filter === 'approved' ? 'active' : '' ?>">Одобренные</a>
                <a href="requests.php?status=partially_completed" class="filter-btn <?= $filter === 'partially_completed' ? 'active' : '' ?>">Частично выполненные</a>
                <a href="requests.php?status=rejected" class="filter-btn <?= $filter === 'rejected' ? 'active' : '' ?>">Отклоненные</a>
                <a href="requests.php?status=completed" class="filter-btn <?= $filter === 'completed' ? 'active' : '' ?>">Выполненные</a>
            </div>

            <?php if (empty($requests)): ?>
                <p class="empty-table">Заявки не найдены.</p>
            <?php else: ?>
                <table class="req-table">
                    <thead>
                        <tr>
                            <th>№</th>
                            <th>Дата</th>
                            <th>Отделение</th>
                            <th>Инициатор</th>
                            <th>Позиций</th>
                            <th>Статус</th>
                            <th>Действие</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $req): ?>
                            <tr>
                                <td><?= $req['id'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($req['created_at'])) ?></td>
                                <td><?= htmlspecialchars($req['department_name']) ?></td>
                                <td><?= htmlspecialchars($req['employee_name']) ?></td>
                                <td><?= $req['items_count'] ?></td>
                                <td>
                                    <span class="status-badge" style="background-color: <?= $status_colors[$req['status']] ?? '#6c757d' ?>">
                                        <?= $status_labels[$req['status']] ?? htmlspecialchars($req['status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($req['status'] === 'new' && $current_user['role'] !== 'department_staff'): ?>
                                        <a href="request_process.php?id=<?= $req['id'] ?>" class="btn-action btn-process">Обработать</a>
                                    <?php else: ?>
                                        <a href="request_process.php?id=<?= $req['id'] ?>" class="btn-action" style="background:#6c757d;">Просмотр</a>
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