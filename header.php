<?php
// session_start() нужно вызывать до любого вывода в браузер,
// поэтому лучше его разместить в самом начале index.php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
// Подключаем файл с подключением к базе данных
// Путь к dbconnect.php должен быть правильным
require_once 'dbconnect.php';

$displayName = null;
$avatar = 'images/default-avatar.png'; // Путь к аватару по умолчанию

// Получаем данные пользователя из базы данных, если пользователь вошел
if (isset($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];
    // Используем подготовленные выражения для безопасности
    $sql = "SELECT display_name, avatar, username FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $displayName = htmlspecialchars($user['display_name']); // Экранируем вывод
            $usernameVar = htmlspecialchars($user['username']);
            // Проверяем, есть ли аватар и не пустой ли он
            if (!empty($user['avatar']) && file_exists($user['avatar'])) {
                 $avatar = htmlspecialchars($user['avatar']);
            } else {
                 // Если аватар не найден или пуст, используем дефолтный
                 $avatar = 'images/default-avatar.png'; 
            }
        }
        $stmt->close();
    }
    // $conn->close(); // Соединение лучше закрывать в конце скрипта или в footer.php
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Title будет в index.php, чтобы соответствовать контенту -->
    <link rel="stylesheet" href="css/style.css">
    <!-- Favicon лучше тоже в index.php -->
    <link rel="icon" href="../ML New/images/icon_site.png" type="image/x-icon">
</head>
<body<?php echo isset($_SESSION['user_id']) ? '' : ' class="guest"'; ?>>

    <div class="page-wrapper">

        <!-- ==================== HEADER ==================== -->
        <header class="site-header">
            <div class="container header-container">
                <div class="logo">
                    <!-- Замените src на ваш реальный путь к логотипу -->
                    <a href="index.php"><img src="images/logo.png" alt="MetaLearn Logo"></a>
                </div>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <!-- Навигация только для авторизованных пользователей -->
                    <nav class="main-navigation">
                        <ul class="nav-list">
                            <!-- Профиль пользователя первым -->
                            <li class="nav-item-mobile-only nav-user-block">
                                <a href="index.php?content=personal_account.php" class="user-profile">
                                    <img src="<?php echo $avatar; ?>" alt="Аватарка" class="user-avatar">
                                    <div class="user-info-stack">
                                        <span class="display-name"><?php echo $displayName; ?></span>
                                        <span class="login">@<?php echo $usernameVar; ?></span>
                                    </div>
                                </a>
                            </li>

                            <!-- Основные разделы -->
                            <li><a href="index.php?content=zadaniya.php" class="nav-link"><span class="menu-icon">📋</span><span class="menu-text">Задания</span></a></li>
                            <li><a href="index.php?content=achievements.php" class="nav-link"><span class="menu-icon">🏆</span><span class="menu-text">Достижения</span></a></li>
                            <li><a href="index.php?content=friends.php" class="nav-link"><span class="menu-icon">👥</span><span class="menu-text">Друзья</span></a></li>
                            <li><a href="index.php?content=about.php" class="nav-link"><span class="menu-icon">ℹ️</span><span class="menu-text">О нас</span></a></li>

                            <!-- Переключатель темы -->
                            <li class="nav-item-mobile-only nav-theme-toggle">
                                <button class="nav-link theme-btn" id="theme-toggle" data-theme-toggle title="Переключить тему" type="button">
                                    <span class="menu-icon">🌓</span>
                                    <span class="menu-text" id="theme-toggle-text">Ночная</span>
                                </button>
                            </li>

                            <!-- Выход -->
                            <li class="nav-item-mobile-only nav-logout-block">
                                <a href="logout.php" class="nav-link logout-link"><span class="menu-icon">🚪</span><span class="menu-text">Выйти</span></a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>

                <div class="header-right">
                    <div class="auth-section">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <!-- Блок профиля (видим только на десктопе) -->
                         <a href="index.php?content=personal_account.php" class="user-profile desktop-only">
                             <img src="<?php echo $avatar; ?>" alt="Аватарка" class="user-avatar">
                             <span class="username"><?php echo $displayName; ?></span>
                         </a>

                         <!-- Переключатель темы, десктоп -->
                         <button class="theme-toggle desktop-only" id="theme-toggle-desktop" data-theme-toggle title="Переключить тему">
                             <span class="theme-toggle__icon-sun">☀️</span>
                             <span class="theme-toggle__icon-moon">🌙</span>
                         </button>

                         <a href="logout.php" class="button button-logout desktop-only">Выйти</a>
                    <?php else: ?>
                        <!-- Кнопки входа/регистрации для гостей -->
                         <div class="auth-buttons">
                             <a href="login.php" class="button button-login">Войти</a>
                             <a href="register.php" class="button button-register">Регистрация</a>
                         </div>
                    <?php endif; ?>
                    </div>
                    <?php if (!isset($_SESSION['user_id'])): ?>
                    <button class="theme-toggle" id="theme-toggle" title="Переключить тему">
                        <span class="theme-toggle__icon-sun">☀️</span>
                        <span class="theme-toggle__icon-moon">🌙</span>
                    </button>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <button class="burger-menu" aria-label="Открыть меню">
                            <span class="burger-menu__line"></span>
                            <span class="burger-menu__line"></span>
                            <span class="burger-menu__line"></span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </header>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const burger = document.querySelector('.burger-menu');
                const nav = document.querySelector('.main-navigation');
                const body = document.body;

                if (burger && nav) {
                    burger.addEventListener('click', function() {
                        this.classList.toggle('active');
                        nav.classList.toggle('active');
                        body.classList.toggle('no-scroll');
                    });
                }
            });
        </script>
        <!-- page-wrapper НЕ закрывается здесь -->
        <!-- body и html НЕ закрываются здесь -->
</body>
</html>