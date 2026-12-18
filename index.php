<?php
// Начинаем сессию в самом начале ДО любого вывода
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
// Подключение к БД будет в header.php, т.к. он инклудится раньше
// include 'dbconnect.php'; // Это уже не нужно здесь, если есть в header.php

// Включаем header - он содержит начало HTML, head, body, page-wrapper и сам header
include 'header.php';
?>

    <!-- Title и Favicon лучше определить здесь, т.к. это главная страница -->
    <title>MetaLearn: Платформа для обучения и общения учащихся</title>
    <link rel="icon" href="images/icon_site.png" type="image/x-icon">

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="main-content">
        <?php
        // Логика отображения контента по ?content=
        if(isset($_GET['content']) && !empty($_GET['content'])){
            $content = basename($_GET['content']); // basename для безопасности
            $allowed_pages = ['zadaniya.php','mark_completed.php','admin_panel.php','lesson.php','lessons.php','test.php', 'achievements.php', 'friends.php', 'about.php', 'login.php', 'register.php', 'profile.php','personal_account.php']; // Добавьте разрешенные страницы
            if (in_array($content, $allowed_pages) && file_exists($content)) {
                include $content;
            } else {
                // Можно показать страницу 404 или просто главный контент
                 echo '<div class="container"><p>Запрошенная страница не найдена.</p></div>';
                 include 'main_content.php'; // Отображаем основной контент, если страница не найдена или не разрешена
            }
        }
        else {
            // Если параметр content не задан, показываем основной контент главной страницы
             include 'main_content.php';
        }
        ?>
    </main>

<?php
// Включаем footer - он содержит сам footer и закрывающие теги page-wrapper, body, html
include 'footer.php';


?>