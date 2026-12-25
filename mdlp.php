<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);

const MDLP_SUCCESS_RATE = 80;

$success = '';
$error = '';

$doc_types = [
    'reception' => 'Приёмка',
    'dispense'  => 'Отпуск',
    'write_off' => 'Списание',
    'return'    => 'Возврат поставщику',
];

function send_document(PDO $pdo, int $doc_id): string
{
    $stmt = $pdo->prepare("
        SELECT d.id, d.mdlp_status, COUNT(di.id) AS items
        FROM documents d LEFT JOIN document_items di ON di.document_id = d.id
        WHERE d.id = ? GROUP BY d.id, d.mdlp_status
    ");
    $stmt->execute([$doc_id]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doc || $doc['mdlp_status'] === 'sent') {
        return 'skip';
    }
    if ((int)$doc['items'] === 0) {
        return 'empty';
    }

    if (random_int(1, 100) <= MDLP_SUCCESS_RATE) {
        $pdo->prepare("UPDATE documents SET mdlp_status = 'sent', mdlp_sent_at = NOW(),
                       mdlp_attempts = mdlp_attempts + 1, mdlp_error = NULL WHERE id = ?")
            ->execute([$doc_id]);
        return 'sent';
    }

    $pdo->prepare("UPDATE documents SET mdlp_status = 'error', mdlp_attempts = mdlp_attempts + 1,
                   mdlp_error = 'ГИС МТ не ответила за 30 с (имитация). Документ оставлен в очереди.' WHERE id = ?")
        ->execute([$doc_id]);
    return 'error';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'send_one') {
            $doc_id = (int)($_POST['doc_id'] ?? 0);
            $result = send_document($pdo, $doc_id);
            if ($result === 'sent') {
                $success = "Документ №{$doc_id} принят системой «Честный ЗНАК».";
            } elseif ($result === 'error') {
                $error = "Документ №{$doc_id}: ошибка отправки, документ остался в очереди. Повторите отправку.";
            } elseif ($result === 'empty') {
                $error = "Документ №{$doc_id} без позиций — отправлять нечего (сначала укомплектуйте накладную).";
            }
        } elseif ($action === 'send_all') {
            $ids = $pdo->query("SELECT id FROM documents WHERE mdlp_status IN ('pending','error') ORDER BY created_at")
                       ->fetchAll(PDO::FETCH_COLUMN);
            $stat = ['sent' => 0, 'error' => 0, 'empty' => 0, 'skip' => 0];
            foreach ($ids as $id) {
                $stat[send_document($pdo, (int)$id)]++;
            }
            $success = "Отправлено: {$stat['sent']}, ошибок: {$stat['error']}, пропущено без позиций: {$stat['empty']}.";
        }
    } catch (PDOException $e) {
        $error = 'Ошибка: ' . $e->getMessage();
    }
}

$queue = $pdo->query("
    SELECT d.*, e.full_name AS employee_name, dep.name AS department_name, s.name AS supplier_name,
           COUNT(di.id) AS items
    FROM documents d
    JOIN employees e ON e.id = d.employee_id
    LEFT JOIN departments dep ON dep.id = d.department_id
    LEFT JOIN suppliers s ON s.id = d.supplier_id
    LEFT JOIN document_items di ON di.document_id = d.id
    WHERE d.mdlp_status IN ('pending', 'error')
    GROUP BY d.id
    ORDER BY d.created_at
")->fetchAll(PDO::FETCH_ASSOC);

$sent = $pdo->query("
    SELECT d.id, d.doc_type, d.created_at, d.mdlp_sent_at, d.mdlp_attempts, COUNT(di.id) AS items
    FROM documents d
    LEFT JOIN document_items di ON di.document_id = d.id
    WHERE d.mdlp_status = 'sent'
    GROUP BY d.id, d.doc_type, d.created_at, d.mdlp_sent_at, d.mdlp_attempts
    ORDER BY d.mdlp_sent_at DESC
    LIMIT 15
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Честный ЗНАК — Склад медикаментов</title>
    <style>
        .mdlp-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .mdlp-table th, .mdlp-table td { border: 1px solid #c9dff0; padding: 8px 10px; text-align: left; vertical-align: top; }
        .mdlp-table th { background-color: #006CDC; color: #fff; }
        .mdlp-table tr:nth-child(even) { background-color: #f7fbfe; }
        .st { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; color: #fff; }
        .st-pending { background: #e0a800; }
        .st-error { background: #E54032; }
        .st-sent { background: #28a745; }
        .err-text { color: #E54032; font-size: 12px; margin-top: 4px; }
        .btn-small { padding: 5px 10px; border: none; border-radius: 4px; font-size: 12px; font-weight: bold; color: #fff; cursor: pointer; background: #006CDC; }
        .btn-small:hover { background: #003AAA; }
        .btn-big { padding: 10px 18px; background: #006CDC; color: #fff; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-big:hover { background: #003AAA; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; font-size: 14px; }
        .alert-success { background: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
        .muted { color: #777; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Обмен с системой «Честный ЗНАК»</h1>
            <p>В очереди на отправку: <b><?= count($queue) ?></b> · режим имитации</p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="dispatch.php" class="btn-nav">Отпуск</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card full-width">
            <div class="toolbar">
                <h2 style="margin:0;">Очередь отправки</h2>
                <?php if ($queue): ?>
                    <form method="POST"><input type="hidden" name="action" value="send_all"><button type="submit" class="btn-big">Отправить все</button></form>
                <?php endif; ?>
            </div>
            <?php if (empty($queue)): ?>
                <p class="empty-table">Очередь пуста — все документы переданы.</p>
            <?php else: ?>
                <table class="mdlp-table">
                    <thead>
                        <tr><th>№</th><th>Дата</th><th>Тип</th><th>Контрагент</th><th>Упаковок</th><th>Попыток</th><th>Статус</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($queue as $d): ?>
                            <tr>
                                <td><?= $d['id'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($d['created_at'])) ?></td>
                                <td><?= $doc_types[$d['doc_type']] ?? $d['doc_type'] ?></td>
                                <td><?= htmlspecialchars($d['department_name'] ?? $d['supplier_name'] ?? '—') ?></td>
                                <td><?= $d['items'] ?></td>
                                <td><?= $d['mdlp_attempts'] ?></td>
                                <td>
                                    <span class="st st-<?= $d['mdlp_status'] ?>"><?= $d['mdlp_status'] === 'error' ? 'Ошибка' : 'Ожидает' ?></span>
                                    <?php if ($d['mdlp_error']): ?><div class="err-text"><?= htmlspecialchars($d['mdlp_error']) ?></div><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int)$d['items'] > 0): ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="send_one">
                                            <input type="hidden" name="doc_id" value="<?= $d['id'] ?>">
                                            <button type="submit" class="btn-small"><?= $d['mdlp_status'] === 'error' ? 'Повторить' : 'Отправить' ?></button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">нет позиций</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="card full-width" style="margin-top: 20px;">
            <h2>Переданные документы (последние 15)</h2>
            <?php if (empty($sent)): ?>
                <p class="empty-table">Переданных документов нет.</p>
            <?php else: ?>
                <table class="mdlp-table">
                    <thead><tr><th>№</th><th>Тип</th><th>Создан</th><th>Передан</th><th>Упаковок</th><th>Попыток</th></tr></thead>
                    <tbody>
                        <?php foreach ($sent as $d): ?>
                            <tr>
                                <td><?= $d['id'] ?></td>
                                <td><?= $doc_types[$d['doc_type']] ?? $d['doc_type'] ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($d['created_at'])) ?></td>
                                <td><?= $d['mdlp_sent_at'] ? date('d.m.Y H:i', strtotime($d['mdlp_sent_at'])) : '—' ?></td>
                                <td><?= $d['items'] ?></td>
                                <td><?= $d['mdlp_attempts'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p class="muted" style="margin-top:10px;">Реальная интеграция с ГИС МТ здесь не выполняется: отправка имитируется, чтобы показать очередь и повторную отправку.</p>
        </div>
    </div>
</body>
</html>
