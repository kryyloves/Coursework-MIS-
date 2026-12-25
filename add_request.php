<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */

$stmt = $pdo->query("SELECT id, name FROM departments ORDER BY name");
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$own_department = ($current_user['role'] === 'department_staff') ? (int)$current_user['department_id'] : 0;

$stmt = $pdo->query("SELECT id, mnn_name, trade_name, form, dosage FROM medications ORDER BY mnn_name");
$medications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $department_id = $own_department ?: (int)($_POST['department_id'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    $med_ids = $_POST['med_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];

    if (!$department_id) {
        $error = 'Выберите отделение';
    } elseif (empty($med_ids)) {
        $error = 'Добавьте хотя бы одну позицию';
    } else {
        $lines = [];
        foreach ($med_ids as $index => $med_id) {
            $med_id = (int)$med_id;
            $qty = (int)($quantities[$index] ?? 0);
            if ($med_id > 0 && $qty > 0) {
                $lines[$med_id] = ($lines[$med_id] ?? 0) + $qty;
            }
        }
    }

    if (!$error && empty($lines)) {
        $error = 'Укажите количество хотя бы для одной позиции';
    } elseif (!$error) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO requests (department_id, employee_id, comment) VALUES (?, ?, ?)");
            $stmt->execute([$department_id, $current_user['id'], $comment]);
            $req_id = $pdo->lastInsertId();

            $stmt_item = $pdo->prepare("INSERT INTO request_items (request_id, medication_id, quantity) VALUES (?, ?, ?)");
            foreach ($lines as $med_id => $qty) {
                $stmt_item->execute([$req_id, $med_id, $qty]);
            }

            $pdo->commit();
            header('Location: requests.php?status=new');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Ошибка при создании заявки: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=3">
    <title>Новая заявка</title>
    <style>
        .form-container { max-width: 700px; margin: 20px auto; background: #fff; padding: 25px; border-radius: 8px; border: 1px solid #c9dff0; }
        .form-container h2 { color: #006CDC; margin-bottom: 20px; text-align: center; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group select, .form-group input, .form-group textarea {
            width: 100%; padding: 10px; border: 2px solid #c9dff0; border-radius: 6px; font-size: 14px;
        }
        .form-group select:focus, .form-group input:focus, .form-group textarea:focus { outline: none; border-color: #006CDC; }
        
        .items-list { margin-top: 20px; border-top: 1px solid #c9dff0; padding-top: 15px; }
        .item-row { display: grid; grid-template-columns: 3fr 1fr 30px; gap: 10px; margin-bottom: 10px; align-items: center; }
        .btn-add { background: #28a745; color: #fff; border: none; padding: 8px 15px; border-radius: 6px; cursor: pointer; font-weight: bold; }
        .btn-add:hover { background: #218838; }
        .btn-remove { background: #E54032; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-primary { width: 100%; padding: 12px; background: #006CDC; color: #fff; border: none; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; margin-top: 15px; }
        .btn-primary:hover { background: #003AAA; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; }
        .alert-error { background: #fde8e6; color: #E54032; border: 1px solid #E54032; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Регистрация новой заявки</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="requests.php" class="btn-nav">Список заявок</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="form-container">
            <h2>Форма заявки</h2>
            <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label>Отделение-заявитель:</label>
                    <select name="department_id" required <?= $own_department ? 'disabled' : '' ?>>
                        <option value="">-- Выберите --</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= $d['id'] ?>" <?= $own_department === (int)$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($own_department): ?><input type="hidden" name="department_id" value="<?= $own_department ?>"><?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Комментарий:</label>
                    <textarea name="comment" rows="2" placeholder="Срочность, особенности доставки..."></textarea>
                </div>

                <div class="items-list">
                    <label style="font-weight: bold; margin-bottom: 10px; display: block;">Позиции заявки:</label>
                    <div id="items-container">
                        <div class="item-row">
                            <select name="med_id[]" required>
                                <option value="">-- Препарат --</option>
                                <?php foreach ($medications as $m): ?>
                                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['mnn_name']) ?> <?= $m['trade_name'] ? '('.$m['trade_name'].')' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="quantity[]" min="1" value="1" placeholder="Кол-во" required>
                            <button type="button" class="btn-remove" onclick="this.parentElement.remove()">X</button>
                        </div>
                    </div>
                    <button type="button" class="btn-add" onclick="addItem()">+ Добавить позицию</button>
                </div>

                <button type="submit" class="btn-primary">Зарегистрировать заявку</button>
            </form>
        </div>
    </div>

    <script>
        function addItem() {
            const container = document.getElementById('items-container');
            const row = document.createElement('div');
            row.className = 'item-row';
            row.innerHTML = `
                <select name="med_id[]" required>
                    <option value="">-- Препарат --</option>
                    <?php foreach ($medications as $m): ?>
                        <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['mnn_name']) ?> <?= $m['trade_name'] ? '('.$m['trade_name'].')' : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="quantity[]" min="1" value="1" placeholder="Кол-во" required>
                <button type="button" class="btn-remove" onclick="this.parentElement.remove()">X</button>
            `;
            container.appendChild(row);
        }
    </script>
</body>
</html>