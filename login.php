<?php
session_start();
include 'dbconnect.php'; 
$error_message = '';
$success_message = '';

// Если пользователь уже вошел, перенаправляем его
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Проверка сообщения об успешной регистрации
if (isset($_GET['registered']) && $_GET['registered'] === 'success') {
    $success_message = "Регистрация прошла успешно! Теперь вы можете войти.";
}

// Обработка POST-запроса
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']); // Используем ЛОГИН для входа
    $password = $_POST['password'];       // Пароль из формы (открытый вид)

    if (empty($username) || empty($password)) {
        $error_message = "Пожалуйста, введите логин и пароль.";
    } else {
        // Ищем пользователя по ЛОГИНУ
        $sql = "SELECT user_id, username, display_name, password, avatar, is_admin FROM Users WHERE username=?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                // !!! Сравнение паролей в ОТКРЫТОМ ВИДЕ !!!
                if ($password === $user['password']) {
                    session_regenerate_id(true); // Безопасность сессии
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['display_name'] = $user['display_name'];
                    $_SESSION['avatar'] = $user['avatar'] ?? 'images/log.png'; // Дефолтный аватар
                    $_SESSION['is_admin'] = $user['is_admin'] ?? 0; // Дефолтный статус

                    header("Location: index.php"); // Перенаправление после входа
                    exit();
                } else {
                    $error_message = "Неверный логин или пароль.";
                }
            } else {
                $error_message = "Неверный логин или пароль.";
            }
            $stmt->close();
        } else {
            $error_message = "Ошибка БД (вход).";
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
    <title>Вход - Моя Платформа</title>
    <link rel="stylesheet" href="css/auth_style_new.css">
    <link rel="icon" href="../MetaLearn/images/icon_site.png" type="image/x-icon">
     <!-- Можно добавить иконки (например, Font Awesome) -->
    <!-- <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"> -->
     <style>
        /* Дополнительный стиль для иконки глаза */
        .icon-eye-open::before { content: '👁️'; }
        .icon-eye-closed::before { content: '🔒'; }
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
                    <span>Еще нет аккаунта?</span>
                    <a href="register.php" class="btn btn-secondary">Регистрация</a>
                </div>
            </header>

            <main class="auth-main">
                 <div class="auth-container">
                    <h1>Вход в аккаунт</h1>
                    <!-- Здесь нет баннера, но можно добавить, если нужно -->

                    <?php if (!empty($success_message)): ?>
                        <div class="success-message"><?php echo htmlspecialchars($success_message); ?></div>
                    <?php endif; ?>

                    <?php if (!empty($error_message)): ?>
                        <div class="error-message"><?php echo htmlspecialchars($error_message); ?></div>
                     <?php endif; ?>

                    <form method="post" action="login.php" class="auth-form">

                        <div class="form-group">
                            <label for="username" class="form-label">Логин</label>
                            <input type="text" id="username" name="username" class="form-input" placeholder="Введите ваш логин" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Пароль</label>
                             <div class="input-with-icon">
                                <input type="password" id="password" name="password" class="form-input" placeholder="Введите ваш пароль" required>
                                <button type="button" class="password-toggle" aria-label="Показать/скрыть пароль">
                                     <span class="icon-eye-open"></span> <!-- Иконка глаза -->
                                </button>
                             </div>
                             <!-- Можно добавить ссылку "Забыли пароль?" -->
                             <!-- <a href="forgot_password.php" class="forgot-password-link">Забыли пароль?</a> -->
                        </div>

                        <button type="submit" class="btn btn-primary btn-full-width">Войти</button>
                    </form>

                     <p class="auth-switch-link">Нет аккаунта? <a href="register.php">Зарегистрируйтесь</a></p>

                 </div>
            </main>
        </div>

         <!-- Правая колонка (информационная) -->
        <div class="info-column">
             <div>
                <h2>Добро пожаловать обратно!</h2>
                <p>Войдите в свой аккаунт, чтобы продолжить обучение, получить доступ к эксклюзивным материалам и следить за своим прогрессом.</p>
                 <ul>
                    <li>Ваши курсы всегда под рукой</li>
                    <li>Отслеживание прогресса обучения</li>
                    <li>Отслеживание прогресса друзей</li>
                    <li>Много новых уроков и занятий</li>
                </ul>
                <p>Онлайн-образование делает знания доступнее. Присоединяйтесь к нашему сообществу!</p>
             </div>
        </div>

    </div>

    <script>
        // Скрипт для переключения видимости пароля (такой же, как в register.php)
        document.addEventListener('click', function(event) {
            if (event.target.closest('.password-toggle')) {
                const button = event.target.closest('.password-toggle');
                const input = button.previousElementSibling;
                const icon = button.querySelector('span');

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