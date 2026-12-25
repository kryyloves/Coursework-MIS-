<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$stats = [];

$stmt = $pdo->query("SELECT COUNT(*) FROM medications");
$stats['total_medications'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM batches");
$stats['total_batches'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM units WHERE status = 'available'");
$stats['available_units'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM batches WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)");
$stats['expiring_batches'] = $stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*) 
    FROM measurement_logs ml
    JOIN sensors s ON ml.sensor_id = s.id
    JOIN storage_locations sl ON s.location_id = sl.id
    WHERE ml.recorded_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    AND (ml.temperature < sl.min_temp OR ml.temperature > sl.max_temp)
");
$stats['temperature_violations'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM documents WHERE doc_type = 'write_off'");
$stats['write_off_docs'] = $stmt->fetchColumn();

$stats['open_alerts']    = $pdo->query("SELECT COUNT(*) FROM alerts WHERE resolved_at IS NULL")->fetchColumn();
$stats['mdlp_queue']     = $pdo->query("SELECT COUNT(*) FROM documents WHERE mdlp_status IN ('pending','error')")->fetchColumn();
$stats['quarantine']     = $pdo->query("SELECT COUNT(*) FROM units WHERE status = 'quarantine'")->fetchColumn();
$stats['suppliers']      = $pdo->query("SELECT COUNT(*) FROM suppliers")->fetchColumn();
$is_staff = $current_user['role'] === 'department_staff';

$stmt = $pdo->query("
    SELECT d.*, e.full_name as employee_name, dep.name as department_name
    FROM documents d
    LEFT JOIN employees e ON d.employee_id = e.id
    LEFT JOIN departments dep ON d.department_id = dep.id
    ORDER BY d.created_at DESC
    LIMIT 5
");
$recent_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Дашборд — Склад медикаментов</title>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Система управления складом медикаментов</h1>
            <p>Добро пожаловать, <?= htmlspecialchars($current_user['full_name']) ?>!</p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="layout">
            <aside class="sidebar">
                <h2>Навигация</h2>
                <div class="sidebar-nav">
                    <a href="dashboard.php" class="sidebar-link active">
                        <span>Дашборд</span>
                    </a>
                    <?php if (!$is_staff): ?>
                    <span class="sidebar-section-title">Склад</span>
                    <a href="medications.php" class="sidebar-link">
                        <span>Медикаменты</span>
                        <span class="sidebar-badge"><?= $stats['total_medications'] ?></span>
                    </a>
                    <a href="batches.php" class="sidebar-link">
                        <span>Партии</span>
                        <span class="sidebar-badge"><?= $stats['total_batches'] ?></span>
                    </a>
                    <a href="add_batch.php" class="sidebar-link">
                        <span>Приёмка</span>
                    </a>
                    <a href="suppliers.php" class="sidebar-link">
                        <span>Поставщики</span>
                        <span class="sidebar-badge"><?= $stats['suppliers'] ?></span>
                    </a>
                    <a href="returns.php" class="sidebar-link">
                        <span>Возвраты</span>
                    </a>

                    <span class="sidebar-section-title">Контроль</span>
                    <a href="temperatures.php" class="sidebar-link">
                        <span>Температуры</span>
                        <?php if ($stats['temperature_violations'] > 0): ?>
                            <span class="sidebar-badge danger"><?= $stats['temperature_violations'] ?></span>
                        <?php else: ?>
                            <span class="sidebar-badge">0</span>
                        <?php endif; ?>
                    </a>
                    <a href="alerts.php" class="sidebar-link">
                        <span>Уведомления</span>
                        <span class="sidebar-badge <?= $stats['open_alerts'] > 0 ? 'danger' : '' ?>"><?= $stats['open_alerts'] ?></span>
                    </a>
                    <a href="write_offs.php" class="sidebar-link">
                        <span>Списания</span>
                        <span class="sidebar-badge"><?= $stats['write_off_docs'] ?></span>
                    </a>
                    <?php endif; ?>

                    <span class="sidebar-section-title">Движение</span>
                    <a href="requests.php" class="sidebar-link">
                        <span>Заявки</span>
                        <?php
                        $stmt = $pdo->query("SELECT COUNT(*) FROM requests WHERE status = 'new'");
                        $new_requests = $stmt->fetchColumn();
                        ?>
                        <?php if ($new_requests > 0): ?>
                            <span class="sidebar-badge danger"><?= $new_requests ?></span>
                        <?php else: ?>
                            <span class="sidebar-badge">0</span>
                        <?php endif; ?>
                    </a>

                    <?php if ($is_staff): ?>
                    <a href="add_request.php" class="sidebar-link">
                        <span>Новая заявка</span>
                    </a>
                    <?php else: ?>
                    <a href="dispatch.php" class="sidebar-link">
                        <span>Отпуск</span>
                        <?php
                        $stmt = $pdo->query("
                            SELECT COUNT(DISTINCT d.id)
                            FROM documents d
                            JOIN requests r ON d.request_id = r.id
                            WHERE d.doc_type = 'dispense' AND r.status IN ('approved', 'partially_completed')
                        ");
                        $pending_dispatches = $stmt->fetchColumn();
                        ?>
                        <?php if ($pending_dispatches > 0): ?>
                            <span class="sidebar-badge danger"><?= $pending_dispatches ?></span>
                        <?php else: ?>
                            <span class="sidebar-badge">0</span>
                        <?php endif; ?>
                    </a>

                    <a href="inventory.php" class="sidebar-link">
                        <span>Инвентаризация</span>
                        <?php
                        $stmt = $pdo->query("SELECT COUNT(*) FROM inventories WHERE status = 'draft'");
                        $draft_inventories = $stmt->fetchColumn();
                        ?>
                        <?php if ($draft_inventories > 0): ?>
                            <span class="sidebar-badge danger"><?= $draft_inventories ?></span>
                        <?php else: ?>
                            <span class="sidebar-badge">0</span>
                        <?php endif; ?>
                    </a>

                    <a href="mdlp.php" class="sidebar-link">
                        <span>Честный ЗНАК</span>
                        <span class="sidebar-badge <?= $stats['mdlp_queue'] > 0 ? 'danger' : '' ?>"><?= $stats['mdlp_queue'] ?></span>
                    </a>

                    <?php endif; ?>
                    
                </div>
            </aside>

            <div class="main-content">
                <div class="dashboard-grid">
                    <div class="card">
                        <h2>Сводка по складу</h2>
                        <table class="info-table">
                            <tr><td>Всего ЛС в каталоге:</td><td><b><?= $stats['total_medications'] ?></b></td></tr>
                            <tr><td>Доступных упаковок:</td><td><b><?= $stats['available_units'] ?></b></td></tr>
                            <tr><td>Партий с истекающим сроком:</td><td><b style="color: <?= $stats['expiring_batches'] > 0 ? '#E54032' : '#006CDC' ?>"><?= $stats['expiring_batches'] ?></b></td></tr>
                            <tr><td>Упаковок в карантине:</td><td><b style="color: <?= $stats['quarantine'] > 0 ? '#E54032' : '#006CDC' ?>"><?= $stats['quarantine'] ?></b></td></tr>
                            <tr><td>Нарушений температуры (24ч):</td><td><b style="color: <?= $stats['temperature_violations'] > 0 ? '#E54032' : '#006CDC' ?>"><?= $stats['temperature_violations'] ?></b></td></tr>
                        </table>
                    </div>

                    <div class="card">
                        <h2>Информация о пользователе</h2>
                        <table class="info-table">
                            <tr><td>ID:</td><td><?= $current_user['id'] ?></td></tr>
                            <tr><td>Логин:</td><td><?= htmlspecialchars($current_user['login']) ?></td></tr>
                            <tr><td>Роль:</td><td><?= htmlspecialchars($ROLE_LABELS[$current_user['role']] ?? $current_user['role']) ?></td></tr>
                            <tr><td>Последний вход:</td><td><?= $current_user['last_login'] ?? '—' ?></td></tr>
                        </table>
                    </div>
                </div>

                <div class="card" style="margin-top: -20px;">
                    <h2>Последние документы</h2>
                    <?php if (empty($recent_documents)): ?>
                        <p class="empty-table">Документы не найдены.</p>
                    <?php else: ?>
                        <table class="stock-table">
                            <thead>
                                <tr>
                                    <th>Дата</th>
                                    <th>Тип</th>
                                    <th>Сотрудник</th>
                                    <th>Отделение</th>
                                    <th>Комментарий</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_documents as $doc): ?>
                                    <tr>
                                        <td><?= date('d.m.Y H:i', strtotime($doc['created_at'])) ?></td>
                                        <td>
                                            <?php
                                            $doc_types = [
                                                'reception' => 'Приёмка',
                                                'dispense' => 'Отпуск',
                                                'write_off' => 'Списание',
                                                'return' => 'Возврат поставщику'
                                            ];
                                            echo $doc_types[$doc['doc_type']] ?? $doc['doc_type'];
                                            ?>
                                        </td>
                                        <td><?= htmlspecialchars($doc['employee_name'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($doc['department_name'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($doc['comment'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>