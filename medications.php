<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$stmt = $pdo->query("
    SELECT m.*, COUNT(b.id) as batch_count 
    FROM medications m 
    LEFT JOIN batches b ON m.id = b.medication_id 
    GROUP BY m.id 
    ORDER BY m.mnn_name
");
$medications = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Медикаменты — Склад медикаментов</title>
    <style>
        .med-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .med-table th, .med-table td {
            border: 1px solid #c9dff0;
            padding: 8px 10px;
            text-align: left;
        }
        .med-table th {
            background-color: #006CDC;
            color: #ffffff;
            font-weight: bold;
        }
        .med-table tr:nth-child(even) {
            background-color: #f7fbfe;
        }
        .batch-count {
            font-weight: bold;
            color: #006CDC;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Каталог медикаментов</h1>
            <p>Всего препаратов: <b><?= count($medications) ?></b></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="card full-width">
            <h2>Список лекарственных средств</h2>
            <?php if (empty($medications)): ?>
                <p class="empty-table">Медикаменты не найдены.</p>
            <?php else: ?>
                <table class="med-table">
                    <thead>
                        <tr>
                            <th>МНН</th>
                            <th>Торговое название</th>
                            <th>Код АТХ</th>
                            <th>Форма</th>
                            <th>Дозировка</th>
                            <th>Кол-во партий</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($medications as $med): ?>
                            <tr>
                                <td><?= htmlspecialchars($med['mnn_name']) ?></td>
                                <td><?= htmlspecialchars($med['trade_name'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($med['atx_code'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($med['form']) ?></td>
                                <td><?= htmlspecialchars($med['dosage']) ?></td>
                                <td class="batch-count"><?= $med['batch_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
