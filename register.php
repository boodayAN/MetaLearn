<?php
session_start();
include 'dbconnect.php';
$error_message = '';

// Если пользователь уже вошел, перенаправляем его
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Обработка POST-запроса
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $display_name = trim($_POST['display_name']);
    $surname = trim($_POST['surname']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password']; // Пароль в открытом виде
    $password_confirm = $_POST['password_confirm'];

    // Валидация
    if (empty($display_name) || empty($surname) || empty($username) || empty($email) || empty($password) || empty($password_confirm)) {
        $error_message = "Пожалуйста, заполните все обязательные поля.";
    } elseif ($password !== $password_confirm) {
        $error_message = "Пароли не совпадают!";
    } elseif (strlen($password) < 6) {
         $error_message = "Пароль должен содержать не менее 6 символов.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Неверный формат электронной почты.";
    } else {
        // Проверка уникальности username
        $sql_check_username = "SELECT user_id FROM Users WHERE username = ?";
        $stmt_check_username = $conn->prepare($sql_check_username);
        if ($stmt_check_username) {
            $stmt_check_username->bind_param("s", $username);
            $stmt_check_username->execute();
            $stmt_check_username->store_result();
            if ($stmt_check_username->num_rows > 0) {
                $error_message = "Этот логин уже занят.";
            }
            $stmt_check_username->close();
        } else { $error_message = "Ошибка БД (проверка логина)."; }

        // Проверка уникальности email (если логин свободен)
        if (empty($error_message)) {
            $sql_check_email = "SELECT user_id FROM Users WHERE email = ?";
            $stmt_check_email = $conn->prepare($sql_check_email);
             if ($stmt_check_email) {
                $stmt_check_email->bind_param("s", $email);
                $stmt_check_email->execute();
                $stmt_check_email->store_result();
                if ($stmt_check_email->num_rows > 0) {
                    $error_message = "Этот email уже зарегистрирован.";
                }
                $stmt_check_email->close();
             } else { $error_message = "Ошибка БД (проверка email)."; }
        }

        // Вставка данных, если нет ошибок
        if (empty($error_message)) {
            $plain_password = $password; // Без хеширования
            $default_avatar = 'images/log.png';
            $is_admin = 0;
            $sql_insert = "INSERT INTO Users (display_name, surname, username, email, password, avatar, is_admin) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt_insert = $conn->prepare($sql_insert);
             if ($stmt_insert) {
                // Используем $plain_password
                $stmt_insert->bind_param("ssssssi", $display_name, $surname, $username, $email, $plain_password, $default_avatar, $is_admin);
                if ($stmt_insert->execute()) {
                    header("Location: login.php?registered=success"); // Перенаправляем на login.php
                    exit();
                } else {
                    $error_message = "Ошибка регистрации. Попробуйте позже.";
                    // error_log("SQL Error: " . $stmt_insert->error);
                }
                $stmt_insert->close();
             } else { $error_message = "Ошибка БД (вставка)."; }
        }
    }
}

// Закрываем соединение, если оно еще открыто
if (isset($conn) && $conn) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрация - Моя Платформа</title>
    <link rel="stylesheet" href="css/auth_style_new.css">
    <link rel="icon" href="../MetaLearn/images/icon_site.png" type="image/x-icon">
    <!-- Можно добавить иконки (например, Font Awesome) -->
    <!-- <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"> -->
    <style>
        /* Дополнительный стиль для иконки глаза (можно использовать Font Awesome или SVG) */
        .icon-eye-open::before { content: '👁️'; /* Или код иконки шрифта */ }
        .icon-eye-closed::before { content: '🔒'; /* Или код другой иконки */ }
    </style>
</head>
<body>
    <div class="page-wrapper">

        <!-- Левая колонка (с формой) -->
        <div class="form-column">
            <header class="auth-header">
                <a href="index.php" class="logo-link">
                    <!-- Замените на ваш логотип -->
                    <img src="images/logo.png" alt="Логотип Платформы" class="logo-image">
                </a>
                <div class="header-actions">
                    <span>Уже есть аккаунт?</span>
                    <a href="login.php" class="btn btn-secondary">Войти</a>
                </div>
            </header>

            <main class="auth-main">
                <div class="auth-container">
                    <h1>Начните обучение <br>прямо сейчас</h1>

                    <div class="info-banner">
                        <span>🚀</span>
                        Быстрая регистрация для доступа к курсам!
                    </div>

                     <?php if (!empty($error_message)): ?>
                        <div class="error-message"><?php echo htmlspecialchars($error_message); ?></div>
                     <?php endif; ?>

                    <form method="post" action="register.php" class="auth-form">

                        <div class="form-group">
                            <label for="display_name" class="form-label">Имя</label>
                            <input type="text" id="display_name" name="display_name" class="form-input" placeholder="Введите ваше имя" required value="<?php echo isset($_POST['display_name']) ? htmlspecialchars($_POST['display_name']) : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label for="surname" class="form-label">Фамилия</label>
                            <input type="text" id="surname" name="surname" class="form-input" placeholder="Введите вашу фамилию" required value="<?php echo isset($_POST['surname']) ? htmlspecialchars($_POST['surname']) : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label for="username" class="form-label">Логин</label>
                            <input type="text" id="username" name="username" class="form-input" placeholder="Придумайте уникальный логин" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Почта</label>
                            <input type="email" id="email" name="email" class="form-input" placeholder="Введите ваш email" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Пароль</label>
                             <div class="input-with-icon">
                                <input type="password" id="password" name="password" class="form-input" placeholder="Придумайте надёжный пароль (мин. 6 симв.)" required minlength="6">
                                <button type="button" class="password-toggle" aria-label="Показать/скрыть пароль">
                                    <span class="icon-eye-open"></span> <!-- Иконка глаза -->
                                </button>
                             </div>
                        </div>

                        <div class="form-group">
                            <label for="password_confirm" class="form-label">Повторите пароль</label>
                            <input type="password" id="password_confirm" name="password_confirm" class="form-input" placeholder="Повторите ваш пароль" required minlength="6">
                             <!-- Кнопка просмотра для этого поля не обязательна, но можно добавить по аналогии -->
                        </div>

                        <button type="submit" class="btn btn-primary btn-full-width">Зарегистрироваться</button>
                    </form>
                </div>
            </main>
        </div>

        <!-- Правая колонка (информационная) -->
        <div class="info-column">
             <div> <!-- Добавлена обертка для лучшего контроля -->
                <h2>Почему онлайн-обучение — это удобно?</h2>
                <p>Современные образовательные платформы открывают доступ к знаниям из любой точки мира. Учитесь в комфортном для вас темпе, совмещая с работой или другими делами.</p>
                <ul>
                    <li>Гибкий график занятий</li>
                    <li>Доступ к материалам 24/7</li>
                    <li>Широкий выбор курсов</li>
                    <li>Экономия времени и средств</li>
                    <li>Интерактивные форматы обучения</li>
                </ul>
                <p>Наша платформа предоставляет все необходимые инструменты для эффективного обучения и создания собственных курсов.</p>
             </div>
        </div>

    </div>

    <script>
        // Скрипт для переключения видимости пароля
        document.addEventListener('click', function(event) {
            if (event.target.closest('.password-toggle')) {
                const button = event.target.closest('.password-toggle');
                const input = button.previousElementSibling; // Находим input перед кнопкой
                const icon = button.querySelector('span'); // Находим иконку внутри кнопки

                if (input && input.type === "password") {
                    input.type = "text";
                    icon.classList.remove('icon-eye-open');
                    icon.classList.add('icon-eye-closed');
                    button.setAttribute('aria-label', 'Скрыть пароль');
                } else if (input) {
                    input.type = "password";
                    icon.classList.remove('icon-eye-closed');
                    icon.classList.add('icon-eye-open');
                    button.setAttribute('aria-label', 'Показать пароль');
                }
            }
        });
    </script>
</body>
</html>