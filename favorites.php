<?php
// session_start(); // Ожидается, что сессия запущена в index.php
require_once 'dbconnect.php';

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    echo "<div class='main-content'><p class='error-message'>Пожалуйста, войдите в систему, чтобы просмотреть избранные уроки.</p></div>";
    return;
}

$userId = $_SESSION['user_id'];
$favoriteLessons = [];
$db_error_message = '';

// Получаем список избранных уроков пользователя
$sql = "SELECT l.lesson_id, l.title, l.image_path, s.subject_code, s.name as subject_name, ufl.created_at as favorited_at
        FROM user_favorite_lessons ufl
        JOIN lessons l ON ufl.lesson_id = l.lesson_id
        JOIN subjects s ON l.subject_id = s.subject_id
        WHERE ufl.user_id = ?
        ORDER BY ufl.created_at DESC"; // Сортируем по дате добавления в избранное

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $userId);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result) {
            $favoriteLessons = $result->fetch_all(MYSQLI_ASSOC);
        } else {
            $db_error_message = "Ошибка получения результатов из БД.";
            error_log("Favorites Fetch Error (getResult): " . $conn->error);
        }
    } else {
        $db_error_message = "Ошибка выполнения запроса к БД.";
        error_log("Favorites Fetch Error (execute): " . $stmt->error);
    }
    $stmt->close();
} else {
    $db_error_message = "Ошибка подготовки запроса к БД.";
    error_log("Favorites Fetch Error (prepare): " . $conn->error);
}

// Функция форматирования даты (можно вынести, если еще не вынесена)
function formatFavoriteDate($dateTimeString) {
    if (!$dateTimeString) return 'Неизвестно';
    try {
        $date = new DateTime($dateTimeString);
        $months = [1 => 'янв', 2 => 'фев', 3 => 'мар', 4 => 'апр', 5 => 'мая', 6 => 'июн', 7 => 'июл', 8 => 'авг', 9 => 'сен', 10 => 'окт', 11 => 'ноя', 12 => 'дек'];
        return $date->format('d') . ' ' . $months[(int)$date->format('n')] . ' ' . $date->format('Y');
    } catch (Exception $e) {
        return $dateTimeString;
    }
}

?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Подключаем общие стили для уроков/карточек, если есть -->
    <!-- <link rel="stylesheet" href="css/lessons.css"> -->
    <!-- Стили для страницы избранного -->
    <style>
        .favorites-page-content {
            max-width: 900px;
            margin: 30px auto;
            padding: 25px;
            background-color: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.07);
            border: 1px solid #EDF0F0;
        }
        .favorites-page-content h1 {
            font-size: 24px;
            font-weight: 700;
            color: var(--secondary-color, #4D5766);
            margin: 0 0 25px 0;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--medium-gray, #e9ecef);
            text-align: center;
        }
        .lessons-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }
        .lesson-card {
            border: 1px solid #EDF0F0;
            border-radius: 10px;
            overflow: hidden;
            background-color: #fff;
            transition: box-shadow 0.3s ease;
            display: flex;
            flex-direction: column;
        }
        .lesson-card:hover {
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        .lesson-card__image-link {
            display: block;
            position: relative;
        }
        .lesson-card__image {
            width: 100%;
            height: 160px;
            object-fit: cover;
            display: block;
        }
        .lesson-card__details {
            padding: 15px;
            flex-grow: 1; /* Чтобы детали занимали доступное место */
            display: flex;
            flex-direction: column;
        }
        .lesson-card__title {
            font-size: 17px;
            font-weight: 600;
            color: #333;
            margin: 0 0 8px 0;
            text-decoration: none;
            line-height: 1.3;
        }
        .lesson-card__title:hover {
            color: var(--primary-color, #17B198);
        }
        .lesson-card__subject {
            font-size: 13px;
            color: #6c757d;
            margin-bottom: auto; /* Прижимает дату вниз */
            padding-bottom: 10px;
        }
         .lesson-card__favorited-date {
            font-size: 12px;
            color: #888;
            margin-top: 10px;
            text-align: right;
        }
        .no-favorites-message {
            text-align: center;
            color: #777;
            font-size: 16px;
            padding: 40px 20px;
            background-color: #f8f9fa;
            border-radius: 8px;
        }
        .error-message {
             background-color: var(--error-bg, #f8d7da);
             color: var(--error-color, #721c24);
             border: 1px solid var(--error-color, #f5c6cb);
             padding: 15px;
             border-radius: 8px;
             margin-bottom: 20px;
             text-align: center;
         }
    </style>
</head>
<body> <!-- Обертка body нужна, если этот файл подключается как самостоятельный контент -->

<div class="favorites-page-content">
    <h1>Избранные уроки</h1>

    <?php if (!empty($db_error_message)): ?>
        <p class="error-message"><?= htmlspecialchars($db_error_message); ?></p>
    <?php elseif (empty($favoriteLessons)): ?>
        <p class="no-favorites-message">У вас пока нет избранных уроков. Вы можете добавить их, нажав на звездочку ★ на странице урока.</p>
    <?php else: ?>
        <div class="lessons-grid">
            <?php foreach ($favoriteLessons as $lesson): ?>
                <div class="lesson-card">
                    <a href="index.php?content=lesson.php&lesson_id=<?= $lesson['lesson_id']; ?>" class="lesson-card__image-link">
                        <img src="<?= htmlspecialchars($lesson['image_path'] ?? 'images/log.png'); ?>" 
                             alt="Изображение <?= htmlspecialchars($lesson['title']); ?>" 
                             class="lesson-card__image">
                    </a>
                    <div class="lesson-card__details">
                        <a href="index.php?content=lesson.php&lesson_id=<?= $lesson['lesson_id']; ?>" class="lesson-card__title">
                            <?= htmlspecialchars($lesson['title']); ?>
                        </a>
                        <div class="lesson-card__subject">
                            Предмет: <?= htmlspecialchars($lesson['subject_name']); ?>
                        </div>
                        <div class="lesson-card__favorited-date">
                            Добавлено: <?= formatFavoriteDate($lesson['favorited_at']); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

</body> 