<?php
require_once 'includes/session_config.php';
require_once 'includes/db_connect.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$login_attempts = $_SESSION['login_attempts'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if ($login_attempts >= 5) {
        $error = 'Превышено количество попыток входа. Подождите 5 минут.';
    } elseif (empty($username) || empty($password)) {
        $error = 'Заполните все обязательные поля.';
    } else {
        $stmt = $pdo->prepare("SELECT id, login, password_hash, full_name, role FROM employees WHERE login = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Соль вычисляется динамически из логина и ФИО
            $salt = hash('sha256', $user['login'] . $user['full_name']);
            $computed_hash = hash('sha256', $salt . $password);

            if ($computed_hash === $user['password_hash']) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['login'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['LAST_ACTIVITY'] = time();
                $_SESSION['login_attempts'] = 0;

                $update_stmt = $pdo->prepare("UPDATE employees SET last_login = NOW() WHERE id = ?");
                $update_stmt->execute([$user['id']]);

                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    setcookie('remember_token', $token, time() + 2592000, '/', '', false, true);
                    $_SESSION['remember_token'] = $token;
                }

                header('Location: dashboard.php');
                exit;
            } else {
                $login_attempts++;
                $_SESSION['login_attempts'] = $login_attempts;
                $error = "Неверный логин или пароль. Попытка $login_attempts из 5.";
            }
        } else {
            $login_attempts++;
            $_SESSION['login_attempts'] = $login_attempts;
            $error = "Неверный логин или пароль. Попытка $login_attempts из 5.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="assets/styles.css?v=8">
    <title>Вход в систему — Склад медикаментов</title>
    <style>
        .login-wrap {
            max-width: 480px;
            margin: 40px auto;
        }
        .login-header {
            background: linear-gradient(135deg, #006CDC 0%, #003AAA 100%);
            color: #ffffff;
            padding: 28px 24px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 20px;
            box-shadow: 0 4px 14px rgba(0, 58, 170, 0.25);
        }
        .login-header h1 {
            color: #ffffff;
            font-size: 22px;
            margin-bottom: 6px;
        }
        .login-header p {
            font-size: 15px;
            color: #d6e8ff;
        }
        .login-wrap .login-form {
            max-width: none;
            margin: 0 0 15px 0;
        }
        .login-wrap .info-block {
            max-width: none;
            margin: 0;
        }
        .login-wrap .alert {
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="login-wrap">
        <div class="login-header">
            <h1>Система управления складом медикаментов</h1>
            <p>Авторизация пользователя</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="login-form">
            <div class="form-group">
                <label for="username">Логин:</label>
                <input type="text" id="username" name="username" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Пароль:</label>
                <input type="password" id="password" name="password" required autocomplete="off">
            </div>
            <div class="form-group checkbox-group">
                <input type="checkbox" id="remember" name="remember">
                <label for="remember">Запомнить меня (30 дней)</label>
            </div>
            <button type="submit" class="btn-primary">Войти</button>
        </form>

        <div class="info-block">
            <h3>Тестовый доступ</h3>
            <p>Заведующий складом: <b>admin</b> / <b>admin123</b></p>
            <p>Фармацевт: <b>pharmacist1</b> / <b>12345</b></p>
        </div>
    </div>
</body>
</html>