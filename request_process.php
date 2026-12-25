<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$req_id = (int)($_GET['id'] ?? 0);
if (!$req_id) { header('Location: requests.php'); exit; }

$stmt = $pdo->prepare("
    SELECT r.*, d.name as department_name, e.full_name as employee_name
    FROM requests r
    JOIN departments d ON r.department_id = d.id
    JOIN employees e ON r.employee_id = e.id
    WHERE r.id = ?
");
$stmt->execute([$req_id]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) { header('Location: requests.php'); exit; }

$stmt = $pdo->prepare("
    SELECT ri.id as ri_id, m.mnn_name, m.trade_name, ri.quantity as requested_qty,
           (SELECT COUNT(*) FROM units u 
            JOIN batches b ON u.batch_id = b.id 
            WHERE b.medication_id = m.id AND u.status = 'available' AND b.expiry_date > CURDATE()) as available_qty
    FROM request_items ri
    JOIN medications m ON ri.medication_id = m.id
    WHERE ri.request_id = ?
");
$stmt->execute([$req_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['manager', 'pharmacist']);
    $action = $_POST['action'] ?? '';

    if ($request['status'] !== 'new') {
        $error = 'Заявка уже обработана.';
    } else
    try {
        $pdo->beginTransaction();
        
        if ($action === 'approve') {
            $stmt_doc = $pdo->prepare("INSERT INTO documents (doc_type, employee_id, department_id, comment, request_id) VALUES ('dispense', ?, ?, ?, ?)");
            $stmt_doc->execute([$current_user['id'], $request['department_id'], 'Накладная по заявке №' . $req_id, $req_id]);
            $doc_id = $pdo->lastInsertId();
            
            $pdo->prepare("UPDATE requests SET status = 'approved' WHERE id = ?")->execute([$req_id]);
            $success = "Заявка одобрена. Сформирована накладная №{$doc_id} (перейдите в модуль Отпуска для комплектации).";
            
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE requests SET status = 'rejected' WHERE id = ?")->execute([$req_id]);
            $success = "Заявка отклонена.";
        }
        
        $pdo->commit();
        $request['status'] = ($action === 'approve') ? 'approved' : (($action === 'reject') ? 'rejected' : $request['status']);
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = 'Ошибка: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=4">
    <title>Обработка заявки №<?= $req_id ?></title>
    <style>
        .req-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .req-table th, .req-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; }
        .req-table th { background-color: #006CDC; color: #fff; }
        .stock-ok { color: #28a745; font-weight: bold; }
        .stock-low { color: #E54032; font-weight: bold; }
        .actions { margin-top: 20px; display: flex; gap: 15px; }
        .btn-approve { background: #28a745; color: #fff; padding: 10px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-reject { background: #E54032; color: #fff; padding: 10px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-approve:hover { background: #218838; }
        .btn-reject:hover { background: #c0352a; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; }
        .alert-success { background: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Заявка №<?= $req_id ?></h1>
            <p>Статус: <?= htmlspecialchars($request['status']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="dispatch.php" class="btn-nav">Отпуск</a>
                <a href="requests.php" class="btn-nav">Список заявок</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card full-width" style="margin-bottom: 20px;">
            <h2>Информация о заявке</h2>
            <table class="info-table">
                <tr><td>Отделение:</td><td><b><?= htmlspecialchars($request['department_name']) ?></b></td></tr>
                <tr><td>Инициатор:</td><td><?= htmlspecialchars($request['employee_name']) ?></td></tr>
                <tr><td>Дата создания:</td><td><?= date('d.m.Y H:i', strtotime($request['created_at'])) ?></td></tr>
                <tr><td>Комментарий:</td><td><?= htmlspecialchars($request['comment'] ?: '—') ?></td></tr>
            </table>
        </div>

        <div class="card full-width">
            <h2>Позиции заявки и наличие на складе</h2>
            <table class="req-table">
                <thead>
                    <tr>
                        <th>Препарат</th>
                        <th>Запрошено</th>
                        <th>Доступно на складе</th>
                        <th>Статус наличия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): 
                        $is_enough = $item['available_qty'] >= $item['requested_qty'];
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($item['mnn_name']) ?> <?= $item['trade_name'] ? '('.$item['trade_name'].')' : '' ?></td>
                            <td><?= $item['requested_qty'] ?></td>
                            <td><?= $item['available_qty'] ?></td>
                            <td class="<?= $is_enough ? 'stock-ok' : 'stock-low' ?>">
                                <?= $is_enough ? 'Достаточно' : 'Недостаточно' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($request['status'] === 'new' && $current_user['role'] !== 'department_staff'): ?>
        <div class="actions">
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="btn-approve">Одобрить и сформировать накладную</button>
            </form>
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="reject">
                <button type="submit" class="btn-reject">Отклонить заявку</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>