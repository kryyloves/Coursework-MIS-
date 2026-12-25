<?php
require_once 'includes/auth_check.php';
/** @var array $current_user */
require_role(['manager', 'pharmacist']);


$medications = $pdo->query("SELECT id, mnn_name, trade_name FROM medications ORDER BY mnn_name")->fetchAll(PDO::FETCH_ASSOC);
$suppliers   = $pdo->query("SELECT id, name FROM suppliers ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$locations   = $pdo->query("SELECT id, name, location_type, attested_until FROM storage_locations ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

$success = '';
$error = '';
$form = [
    'supplier_id' => '', 'medication_id' => '', 'batch_number' => '', 'expiry_date' => '',
    'total_quantity' => 10, 'location_id' => '', 'codes' => '', 'comment' => '',
];

// Имитация считывания кода сканером: 01 + GTIN(14) + 21 + серийный номер(13)
function generate_datamatrix(int $medication_id): string
{
    $gtin = '0460' . str_pad((string)($medication_id * 1000 + 17), 10, '0', STR_PAD_LEFT);
    return '01' . $gtin . '21' . strtoupper(substr(bin2hex(random_bytes(8)), 0, 13));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $v) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $supplier_id   = (int)$form['supplier_id'];
    $medication_id = (int)$form['medication_id'];
    $location_id   = (int)$form['location_id'];
    $quantity      = (int)$form['total_quantity'];

    // Коды из сканера (по одному в строке). Если не заданы — генерируем.
    $codes = array_values(array_filter(array_map('trim', preg_split('/\R/', $form['codes']))));
    if ($codes) {
        $quantity = count($codes);
    }

    $location = null;
    foreach ($locations as $loc) {
        if ((int)$loc['id'] === $location_id) { $location = $loc; }
    }

    if (!$supplier_id || !$medication_id || !$location ||  $form['batch_number'] === '' || $form['expiry_date'] === '') {
        $error = 'Заполните все обязательные поля.';
    } elseif ($form['expiry_date'] <= date('Y-m-d')) {
        $error = 'Нельзя принять партию с истёкшим сроком годности.';
    } elseif ($quantity < 1 || $quantity > 500) {
        $error = 'Количество упаковок должно быть от 1 до 500.';
    } elseif (count($codes) !== count(array_unique($codes))) {
        $error = 'В списке кодов DataMatrix есть повторы.';
    } elseif (in_array($location['location_type'], ['fridge', 'freezer'], true)
              && ($location['attested_until'] === null || $location['attested_until'] < date('Y-m-d'))) {
        $error = 'Аттестация места хранения «' . $location['name'] . '» истекла — размещать в нём ЛС нельзя.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO batches (medication_id, supplier_id, batch_number, expiry_date, total_quantity) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$medication_id, $supplier_id, $form['batch_number'], $form['expiry_date'], $quantity]);
            $batch_id = (int)$pdo->lastInsertId();

            $comment = 'Приёмка партии ' . $form['batch_number'] . ($form['comment'] !== '' ? '. ' . $form['comment'] : '');
            $stmt = $pdo->prepare("INSERT INTO documents (doc_type, employee_id, supplier_id, comment) VALUES ('reception', ?, ?, ?)");
            $stmt->execute([$current_user['id'], $supplier_id, $comment]);
            $doc_id = (int)$pdo->lastInsertId();

            $stmt_unit = $pdo->prepare("INSERT INTO units (batch_id, location_id, data_matrix_code, status) VALUES (?, ?, ?, 'available')");
            $stmt_item = $pdo->prepare("INSERT INTO document_items (document_id, unit_id) VALUES (?, ?)");
            for ($i = 0; $i < $quantity; $i++) {
                $code = $codes[$i] ?? generate_datamatrix($medication_id);
                $stmt_unit->execute([$batch_id, $location_id, $code]);
                $stmt_item->execute([$doc_id, (int)$pdo->lastInsertId()]);
            }

            $pdo->commit();
            $success = "Партия «{$form['batch_number']}» принята: {$quantity} уп. размещено в «{$location['name']}». "
                     . "Документ приёмки №{$doc_id} поставлен в очередь отправки в «Честный ЗНАК».";
            $form = array_merge($form, ['batch_number' => '', 'expiry_date' => '', 'total_quantity' => 10, 'codes' => '', 'comment' => '']);
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() === '23000') {
                $error = 'Такая серия этого препарата уже есть или код DataMatrix уже зарегистрирован.';
            } else {
                $error = 'Ошибка при приёмке: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css">
    <title>Приёмка партии — Склад медикаментов</title>
    <style>
        .form-container { max-width: 700px; margin: 20px auto; background: #fff; padding: 25px; border-radius: 8px; border: 1px solid #c9dff0; }
        .form-container h2 { color: #006CDC; margin-bottom: 20px; text-align: center; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; color: #1A1A10; }
        .form-group select, .form-group input, .form-group textarea {
            width: 100%; padding: 10px; border: 2px solid #c9dff0; border-radius: 6px; font-size: 14px;
        }
        .form-group textarea { font-family: Consolas, monospace; font-size: 12px; }
        .form-group select:focus, .form-group input:focus, .form-group textarea:focus { outline: none; border-color: #006CDC; }
        .hint { font-size: 12px; color: #666; margin-top: 4px; }
        .btn-primary { width: 100%; padding: 12px; background-color: #006CDC; color: #fff; border: none; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; }
        .btn-primary:hover { background-color: #003AAA; }
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; font-size: 14px; }
        .alert-success { background-color: #e8f5e9; color: #28a745; border: 1px solid #28a745; }
        .alert-error { background-color: #fde8e6; color: #E54032; border: 1px solid #E54032; }
    </style>
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Приёмка партии медикаментов</h1>
            <p>Пользователь: <?= htmlspecialchars($current_user['full_name']) ?></p>
        </div>

        <nav class="top-nav">
            <span class="role-badge"><?= htmlspecialchars($current_user['role']) ?></span>
            <div>
                <a href="dashboard.php" class="btn-nav">Дашборд</a>
                <a href="batches.php" class="btn-nav">Журнал партий</a>
                <a href="suppliers.php" class="btn-nav">Поставщики</a>
                <a href="logout.php" class="btn-logout">Выйти</a>
            </div>
        </nav>

        <div class="form-container">
            <h2>Приходная накладная</h2>

            <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="supplier_id">Поставщик:</label>
                    <select id="supplier_id" name="supplier_id" required>
                        <option value="">-- Выберите поставщика --</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= $form['supplier_id'] == $s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="medication_id">Лекарственное средство:</label>
                    <select id="medication_id" name="medication_id" required>
                        <option value="">-- Выберите препарат --</option>
                        <?php foreach ($medications as $med): ?>
                            <option value="<?= $med['id'] ?>" <?= $form['medication_id'] == $med['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($med['mnn_name']) ?><?= $med['trade_name'] ? ' (' . htmlspecialchars($med['trade_name']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="batch_number">Номер серии:</label>
                        <input type="text" id="batch_number" name="batch_number" value="<?= htmlspecialchars($form['batch_number']) ?>" placeholder="AMX-2612-001" required>
                    </div>
                    <div class="form-group">
                        <label for="expiry_date">Срок годности:</label>
                        <input type="date" id="expiry_date" name="expiry_date" value="<?= htmlspecialchars($form['expiry_date']) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="location_id">Место хранения:</label>
                        <select id="location_id" name="location_id" required>
                            <option value="">-- Выберите --</option>
                            <?php foreach ($locations as $loc):
                                $expired = in_array($loc['location_type'], ['fridge', 'freezer'], true)
                                    && ($loc['attested_until'] === null || $loc['attested_until'] < date('Y-m-d'));
                            ?>
                                <option value="<?= $loc['id'] ?>" <?= $form['location_id'] == $loc['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($loc['name']) ?><?= $expired ? ' — аттестация истекла' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="total_quantity">Количество упаковок:</label>
                        <input type="number" id="total_quantity" name="total_quantity" value="<?= (int)$form['total_quantity'] ?>" min="1" max="500" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="codes">Коды DataMatrix (необязательно):</label>
                    <textarea id="codes" name="codes" rows="4" placeholder="По одному коду в строке — как их выдаёт сканер"><?= htmlspecialchars($form['codes']) ?></textarea>
                    <div class="hint">Если поле пустое, коды будут сгенерированы (имитация сканирования). Если заполнено — количество упаковок берётся по числу строк.</div>
                </div>

                <div class="form-group">
                    <label for="comment">Комментарий (№ накладной поставщика и т.п.):</label>
                    <input type="text" id="comment" name="comment" value="<?= htmlspecialchars($form['comment']) ?>">
                </div>

                <button type="submit" class="btn-primary">Принять партию</button>
            </form>
        </div>
    </div>
</body>
</html>
