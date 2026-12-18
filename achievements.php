<?php
// session_start(); // Предполагается, что сессия уже запущена в главном файле (index.php)
require_once 'dbconnect.php'; // Используем require_once для подключения к БД

// Проверка, вошел ли пользователь
// Эту проверку лучше делать в index.php до включения этого файла
if (!isset($_SESSION['user_id'])) {
    // Отображаем сообщение прямо здесь или пусть index.php решает, что делать
     echo "<div class='main-content'><p class='error-message' style='background-color: var(--error-bg); color: var(--error-text); border-color: var(--error-border); padding: 15px; border-radius: 8px;'>Пожалуйста, войдите в систему, чтобы просмотреть свои достижения.</p></div>";
     // Если этот файл вызывается напрямую, нужно прервать выполнение
     // exit;
     return; // Если включается через include/require, это остановит выполнение только этого файла
}

$userId = $_SESSION['user_id']; // ID пользователя из сессии
$unlocked_achievements = []; // Массив разблокированных достижений
$locked_achievements = []; // Массив заблокированных достижений
$all_achievements_data = []; // Для хранения данных всех достижений
$unlocked_achievement_ids = []; // ID разблокированных
$db_error_message = ''; // Сообщение об ошибке БД

// --- 1. Получаем ID разблокированных достижений пользователя ---
$sql_unlocked = "SELECT achievement_id, achieved_at FROM user_achievements WHERE user_id = ?";
$stmt_unlocked = $conn->prepare($sql_unlocked);

if ($stmt_unlocked) {
    $stmt_unlocked->bind_param("i", $userId);
    if ($stmt_unlocked->execute()) {
        $result_unlocked = $stmt_unlocked->get_result();
        if ($result_unlocked) {
            while ($row = $result_unlocked->fetch_assoc()) {
                $unlocked_achievement_ids[$row['achievement_id']] = $row['achieved_at']; // Сохраняем ID и дату получения
            }
        } else {
            $db_error_message .= " Ошибка получения разблокированных достижений.";
            error_log("Unlocked Achievements Fetch Error (getResult): " . $conn->error);
        }
    } else {
        $db_error_message .= " Ошибка выполнения запроса разблокированных достижений.";
        error_log("Unlocked Achievements Fetch Error (execute): " . $stmt_unlocked->error);
    }
    $stmt_unlocked->close();
} else {
    $db_error_message .= " Ошибка подготовки запроса разблокированных достижений.";
    error_log("Unlocked Achievements Fetch Error (prepare): " . $conn->error);
}

// --- 2. Получаем данные ВСЕХ достижений ---
if (empty($db_error_message)) { // Продолжаем, только если не было критических ошибок на предыдущем шаге
    $sql_all = "SELECT id, name, description, icon FROM achievements ORDER BY id ASC"; // Сортируем по ID или другому порядку, если нужно
    $result_all = $conn->query($sql_all);

    if ($result_all) {
        while ($row_all = $result_all->fetch_assoc()) {
            $all_achievements_data[$row_all['id']] = $row_all; // Сохраняем все данные по ID достижения
        }
        $result_all->free();
    } else {
        $db_error_message .= " Ошибка получения списка всех достижений.";
        error_log("All Achievements Fetch Error: " . $conn->error);
    }

    // --- 3. Разделяем на разблокированные и заблокированные ---
    if (!empty($all_achievements_data)) {
        foreach ($all_achievements_data as $ach_id => $ach_data) {
            if (isset($unlocked_achievement_ids[$ach_id])) {
                // Это разблокированное достижение
                $ach_data['achieved_at'] = $unlocked_achievement_ids[$ach_id]; // Добавляем дату получения
                $unlocked_achievements[] = $ach_data;
            } else {
                // Это заблокированное достижение
                $locked_achievements[] = $ach_data;
            }
        }

        // Сортируем разблокированные по дате получения (новые сверху)
        usort($unlocked_achievements, function($a, $b) {
            return strtotime($b['achieved_at']) - strtotime($a['achieved_at']);
        });
    }
}

// --- Функция для форматирования даты ---
// (Можно вынести в отдельный файл с хелперами, если их будет много)
function formatAchievementDate($dateTimeString) {
    if (!$dateTimeString) {
        return 'Неизвестно';
    }
    try {
        $date = new DateTime($dateTimeString);

        $months = [1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля', 5 => 'мая', 6 => 'июня', 7 => 'июля', 8 => 'августа', 9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря'];
        return $date->format('d') . ' ' . $months[(int)$date->format('n')] . ' ' . $date->format('Y');

    } catch (Exception $e) {
        error_log("Date formatting error: " . $e->getMessage());
        return $dateTimeString; // Возвращаем исходную строку в случае ошибки
    }
}

// Важно: Не закрывайте $conn здесь, если он используется дальше в index.php
// $conn->close();
?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Title будет в index.php, чтобы соответствовать контенту -->
    <link rel="stylesheet" href="css/achiev.css">
    <!-- Favicon лучше тоже в index.php -->
    <!-- Добавляем стили для заблокированных достижений и замочка -->
    <style>
        .locked-achievements-section {
            margin-top: 40px;
            padding-top: 30px;
            border-top: 1px solid #e0e0e0; /* Разделитель */
        }
        .locked-achievements-section h2 {
            font-size: 1.8rem;
            color: var(--secondary-color, #4D5766);
            margin-bottom: 25px;
            text-align: center;
        }
        .achievement-card--locked {
            position: relative; /* Для позиционирования оверлея */
            filter: grayscale(100%);
            opacity: 0.65;
            transition: filter 0.3s ease, opacity 0.3s ease;
        }
        .achievement-card--locked:hover {
             opacity: 0.8; /* Немного осветляем при наведении */
             filter: grayscale(50%); /* Уменьшаем эффект сепии */
        }
        .achievement-card--locked .achievement-details h3 {
            color: #6c757d; /* Серый цвет для заголовка */
        }
        .achievement-card--locked .achievement-details p {
            color: #747D8C; /* Более темный серый для описания */
        }
        .achievement-card--locked .achievement-date {
             display: none; /* Скрываем дату для заблокированных */
        }

        .lock-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(50, 50, 50, 0.4); /* Полупрозрачный темный фон */
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.3s ease;
            border-radius: inherit; /* Наследуем скругление */
            pointer-events: none; /* Не мешает наведению на карточку */
        }
         .achievement-card--locked:hover .lock-overlay {
            opacity: 1; /* Показываем оверлей с замком при наведении */
        }
        .lock-icon {
            font-size: 3rem; /* Размер замочка */
            color: rgba(255, 255, 255, 0.8); /* Белый полупрозрачный цвет */
            text-shadow: 0 1px 3px rgba(0,0,0,0.3); /* Небольшая тень */
        }
    </style>
</head>
<!-- Этот блок будет вставлен в основную часть вашей страницы -->
<div class="main-content">
<div class="svg-oblako">
<svg xmlns="http://www.w3.org/2000/svg"  width="1155" height="130" viewBox="0 0 1155 130" fill="none"> <path d="M1080.94 19.0302C1084.25 44.1669 1159.05 37.4389 1154.83 51.9977C1143.77 105.445 1087.34 123.761 1066.98 127.923C1037.31 133.988 986.608 112.789 974.48 105.445C919.213 71.9781 843.374 139.423 737.5 122C631.626 104.577 573.062 30.5823 573.062 -14.9364C573.062 -60.455 671.436 -36.9147 735.374 -36.9147C799.313 -36.9147 1086.18 -26.9246 1080.94 19.0302Z" fill="#E8F8F5"></path> <path d="M748.223 20C773.162 158.5 622.964 118.893 583.857 111.5C488.637 93.5 480.081 130 417.79 130C355.498 130 305 93.0635 305 47.5C305 1.93651 355.498 -35 417.79 -35C480.081 -35 748.223 -25.5635 748.223 20Z" fill="#A2E0D6"></path> <path d="M469 -51C493.938 87.5 317.964 118.893 278.857 111.5C183.637 93.5 175.081 130 112.79 130C50.4976 130 0 93.0635 0 47.5C0 1.93648 50.4976 -35 112.79 -35C175.081 -35 469 -96.5635 469 -51Z" fill="#17B198"></path> <circle cx="839" cy="115" r="10" fill="#A2E0D6"></circle> </svg> 
</div>
    <h1>Мои достижения</h1>

    <?php if (!empty($db_error_message)): ?>
        <!-- Показываем ошибку БД, если она произошла -->
        <p class="error-message" style="background-color: var(--error-bg); color: var(--error-text); border-color: var(--error-border); padding: 15px; border-radius: 8px;">
            <?php echo htmlspecialchars($db_error_message); ?> Попробуйте обновить страницу позже.
        </p>
    <?php elseif (empty($unlocked_achievements) && empty($locked_achievements)):
        // Если вообще нет достижений (даже заблокированных - маловероятно, но возможно)
    ?>
     <div class="no-achievements">
            <p>🏆 Не удалось загрузить список достижений. Попробуйте позже.</p>
     </div>
    <?php else: ?>
        <!-- Отображаем РАЗБЛОКИРОВАННЫЕ достижения -->
        <?php if (!empty($unlocked_achievements)): ?>
            <div class="achievements-list">
                <?php foreach ($unlocked_achievements as $achievement): ?>
                    <div class="achievement-card">
                        <div class="achievement-icon-wrapper">
                            <img src="<?php echo htmlspecialchars($achievement['icon'] ?? 'images/default_achievement_icon.png'); ?>"
                                 alt="Иконка <?php echo htmlspecialchars($achievement['name']); ?>"
                                 class="achievement-icon">
                        </div>
                        <div class="achievement-details">
                            <h3><?php echo htmlspecialchars($achievement['name']); ?></h3>
                            <p><?php echo htmlspecialchars($achievement['description']); ?></p>
                            <div class="achievement-date">
                                <span class="date-icon">📅</span>
                                Получено: <?php echo formatAchievementDate($achievement['achieved_at']); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
             <div class="no-achievements">
                <p>🏆 У вас пока нет достижений, но все впереди! Ниже вы можете увидеть, какие награды ждут вас.</p>
            </div>
         <?php endif; ?>

        <!-- Отображаем ЗАБЛОКИРОВАННЫЕ достижения -->
        <?php if (!empty($locked_achievements)): ?>
            <div class="locked-achievements-section">
                <h2>Доступные награды</h2>
                <div class="achievements-list">
                    <?php foreach ($locked_achievements as $achievement): ?>
                        <div class="achievement-card achievement-card--locked">
                            <div class="achievement-icon-wrapper">
                                <img src="<?php echo htmlspecialchars($achievement['icon'] ?? 'images/default_achievement_icon.png'); ?>"
                                     alt="Иконка <?php echo htmlspecialchars($achievement['name']); ?>"
                                     class="achievement-icon">
                            </div>
                            <div class="achievement-details">
                                <h3><?php echo htmlspecialchars($achievement['name']); ?></h3>
                                <p><?php echo htmlspecialchars($achievement['description']); ?></p>
                                <!-- Дата здесь не нужна -->
                            </div>
                            <!-- Оверлей с замочком -->
                            <div class="lock-overlay">
                                <span class="lock-icon">🔒</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    <?php endif; // Конец проверки на ошибки и пустой список ?>

</div>
<!-- Конец основного контента страницы достижений -->