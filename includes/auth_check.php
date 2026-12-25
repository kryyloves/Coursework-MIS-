<?php
require_once 'session_config.php';
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] == null) {
    header('Location: login.php');
    exit;
}

// [FIX] добавлено department_id — нужно сотрудникам отделений (роль department_staff)
$stmt = $pdo->prepare("SELECT id, login, full_name, role, department_id, last_login FROM employees WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$current_user) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

// [NEW] Названия ролей для отображения
$ROLE_LABELS = [
    'manager'          => 'Заведующий складом',
    'pharmacist'       => 'Фармацевт',
    'department_staff' => 'Сотрудник отделения',
];

// [NEW] Ограничение доступа к странице по ролям.
// Пример: require_role(['manager', 'pharmacist']);
function require_role(array $roles): void
{
    global $current_user;
    if (in_array($current_user['role'], $roles, true)) {
        return;
    }
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8">'
       . '<link rel="stylesheet" href="assets/styles.css"><title>Доступ запрещён</title></head><body>'
       . '<div class="container"><div class="page-header"><h1>Доступ запрещён</h1>'
       . '<p>У вашей роли нет прав на эту операцию.</p></div>'
       . '<nav class="top-nav"><span class="role-badge">' . htmlspecialchars($current_user['role']) . '</span>'
       . '<div><a href="dashboard.php" class="btn-nav">Дашборд</a>'
       . '<a href="logout.php" class="btn-logout">Выйти</a></div></nav></div></body></html>';
    exit;
}
