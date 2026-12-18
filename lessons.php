<?php
// session_start(); // Должен быть в index.php
require_once 'dbconnect.php'; // Подключение к БД

// Проверка авторизации (лучше делать в index.php)
if (!isset($_SESSION['user_id'])) {
    echo "<div class='main-content'><p class='error-message'>Пожалуйста, войдите в систему.</p></div>";
    return;
}

$userId = $_SESSION['user_id'];
$subjectCode = $_GET['subject'] ?? null; // Получаем код предмета из URL

if (!$subjectCode) {
    echo "<div class='main-content'><p class='error-message'>Ошибка: Предмет не указан.</p></div>";
    return;
}

// --- Инициализация переменных ---
$subjectInfo = null;
$lessons = [];
$completedLessonIds = []; // ID пройденных уроков
$testInfo = null;
$lastAttempt = null; // Переменная для последней попытки
$db_error_message = '';

// 1. Получаем информацию о предмете по коду
$sql_subject = "SELECT subject_id, name FROM subjects WHERE subject_code = ?";
$stmt_subject = $conn->prepare($sql_subject);
if ($stmt_subject) {
    $stmt_subject->bind_param("s", $subjectCode);
    $stmt_subject->execute();
    $result_subject = $stmt_subject->get_result();
    $subjectInfo = $result_subject->fetch_assoc();
    $stmt_subject->close();
} else {
    $db_error_message = "Ошибка получения информации о предмете.";
    error_log("Error fetching subject info: " . $conn->error);
}

// Если предмет не найден, выходим
if (!$subjectInfo) {
     echo "<div class='main-content'><p class='error-message'>Ошибка: Предмет с кодом '".htmlspecialchars($subjectCode)."' не найден.</p></div>";
     return;
}
$subjectId = $subjectInfo['subject_id'];
$subjectName = $subjectInfo['name'];

// 2. Получаем все уроки для этого предмета
$sql_lessons = "SELECT lesson_id, title, lesson_order FROM lessons WHERE subject_id = ? ORDER BY lesson_order ASC, lesson_id ASC";
$stmt_lessons = $conn->prepare($sql_lessons);
if ($stmt_lessons) {
    $stmt_lessons->bind_param("i", $subjectId);
    $stmt_lessons->execute();
    $result_lessons = $stmt_lessons->get_result();
    while ($row = $result_lessons->fetch_assoc()) {
        $lessons[] = $row;
    }
    $stmt_lessons->close();
} else {
    $db_error_message = "Ошибка загрузки списка уроков.";
    error_log("Error fetching lessons: " . $conn->error);
}

// 3. Получаем ID пройденных уроков для этого пользователя и предмета
$sql_completed = "SELECT lesson_id FROM completed_lessons WHERE user_id = ? AND lesson_id IN (SELECT lesson_id FROM lessons WHERE subject_id = ?)";
$stmt_completed = $conn->prepare($sql_completed);
if ($stmt_completed) {
    $stmt_completed->bind_param("ii", $userId, $subjectId);
    $stmt_completed->execute();
    $result_completed = $stmt_completed->get_result();
    while ($row = $result_completed->fetch_assoc()) {
        $completedLessonIds[$row['lesson_id']] = true; // Используем ID как ключ
    }
    $stmt_completed->close();
} else {
     error_log("Error fetching completed lessons: " . $conn->error);
}

// 3.5 Получаем ID избранных уроков для этого пользователя и предмета (Новый блок)
$favoritedLessonIds = []; // ID избранных уроков
$sql_favorites = "SELECT ufl.lesson_id FROM user_favorite_lessons ufl JOIN lessons l ON ufl.lesson_id = l.lesson_id WHERE ufl.user_id = ? AND l.subject_id = ?";
$stmt_favorites = $conn->prepare($sql_favorites);
if ($stmt_favorites) {
    $stmt_favorites->bind_param("ii", $userId, $subjectId);
    $stmt_favorites->execute();
    $result_favorites = $stmt_favorites->get_result();
    while ($row = $result_favorites->fetch_assoc()) {
        $favoritedLessonIds[$row['lesson_id']] = true; // Используем ID как ключ
    }
    $stmt_favorites->close();
} else {
     error_log("Error fetching favorited lessons: " . $conn->error);
}

// 4. Проверяем, пройдены ли все уроки
$allLessonsCompleted = (!empty($lessons) && count($lessons) > 0 && count($lessons) === count($completedLessonIds));

// 5. Получаем информацию о тесте
$sql_test = "SELECT test_id, title FROM tests WHERE subject_id = ?";
$stmt_test = $conn->prepare($sql_test);
if ($stmt_test) {
    $stmt_test->bind_param("i", $subjectId);
    $stmt_test->execute();
    $result_test = $stmt_test->get_result();
    $testInfo = $result_test->fetch_assoc();
    $stmt_test->close();

    // <<< --- ВОТ ЭТОТ БЛОК БЫЛ ПРОПУЩЕН --- >>>
    // 6. Если тест существует, получаем последнюю попытку пользователя
    if ($testInfo) {
        $testId = $testInfo['test_id'];
        $sql_attempt = "SELECT score, total_questions, completed_at
                        FROM user_test_attempts
                        WHERE user_id = ? AND test_id = ?
                        ORDER BY completed_at DESC
                        LIMIT 1";
        $stmt_attempt = $conn->prepare($sql_attempt);
        if ($stmt_attempt) {
            $stmt_attempt->bind_param("ii", $userId, $testId);
            $stmt_attempt->execute();
            $result_attempt = $stmt_attempt->get_result();
            $lastAttempt = $result_attempt->fetch_assoc(); // Получаем последнюю попытку или null
            $stmt_attempt->close();
        } else {
            error_log("Error fetching last test attempt: " . $conn->error);
        }
    }
    // <<< --- КОНЕЦ ПРОПУЩЕННОГО БЛОКА --- >>>

} else {
     error_log("Error fetching test info: " . $conn->error);
     $db_error_message = "Ошибка получения информации о тесте.";
}

?>
<!-- Подключаем стили, необходимые для этой страницы -->
<link rel="stylesheet" href="css/lessons.css">

<div class="lessons-page-content">

    <nav class="breadcrumbs">
        <a href="index.php?content=zadaniya.php">Предметы</a> / <span><?= htmlspecialchars($subjectName); ?></span>
    </nav>

    <h1>Уроки по предмету: <?= htmlspecialchars($subjectName); ?></h1>

    <!-- Навигация по вкладкам -->
    <div class="lessons-view-toggle">
        <button class="tab-button active" id="tab-all" data-view="all">Все уроки</button>
        <button class="tab-button" id="tab-favorites" data-view="favorites">Избранное</button>
    </div>

    <?php if (!empty($db_error_message)): ?>
        <p class="error-message"><?= htmlspecialchars($db_error_message); ?></p>
    <?php elseif (empty($lessons) && !$testInfo): // Если нет ни уроков, ни теста ?>
        <p>В этом предмете пока нет материалов.</p>
    <?php else: ?>
        <?php if (!empty($lessons)): ?>
            <ul class="lessons-list" id="lessons-list-container">
                <?php foreach ($lessons as $lesson):
                    $lessonId = $lesson['lesson_id'];
                    $isCompleted = isset($completedLessonIds[$lessonId]);
                    $isFavorited = isset($favoritedLessonIds[$lessonId]); // Проверяем избранное
                ?>
                    <li class="lesson-item <?= $isCompleted ? 'lesson-item--completed' : '' ?>" data-is-favorite="<?= $isFavorited ? 'true' : 'false' ?>">
                        <a href="index.php?content=lesson.php&lesson_id=<?= $lessonId; ?>" class="lesson-item__link">
                            <span class="lesson-item__order">Урок <?= htmlspecialchars($lesson['lesson_order']); ?></span>
                            <span class="lesson-item__title"><?= htmlspecialchars($lesson['title']); ?></span>
                        </a>
                        <div class="lesson-item__status">
                            <button class="lesson-item__favorite-btn <?= $isFavorited ? 'favorited' : '' ?>" data-lesson-id="<?= $lessonId; ?>" title="<?= $isFavorited ? 'Удалить из избранного' : 'Добавить в избранное' ?>">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                            </button>
                        <?php if ($isCompleted): ?>
                                <img src="images/allow.png" alt="Урок пройден">
                        <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <!-- Сообщение для случая, когда нет избранных уроков -->
            <div id="no-favorite-lessons-message" style="display: none;">
                Вы еще не добавили ни одного урока в избранное.
            </div>
        <?php else: ?>
             <p>В этом предмете пока нет уроков, но есть тест.</p>
        <?php endif; ?>

        <!-- Блок с тестом -->
        <?php if ($testInfo): ?>
            <div class="test-block">
                <h2 class="test-block__title">Итоговый тест: "<?= htmlspecialchars($testInfo['title']); ?>"</h2>

                <?php if ($lastAttempt): // Проверяем, существует ли $lastAttempt ?>
                    <div class="test-block__last-result">
                        Ваш последний результат: <strong><?= $lastAttempt['score']; ?> из <?= $lastAttempt['total_questions']; ?></strong>
                        <?php
                            // Добавим проверку деления на ноль
                            $percentage = ($lastAttempt['total_questions'] > 0)
                                          ? round(($lastAttempt['score'] / $lastAttempt['total_questions']) * 100)
                                          : 0;
                        ?>
                        (<?= $percentage; ?>%)
                        <span class="test-block__attempt-date">
                            (<?= date('d.m.Y в H:i', strtotime($lastAttempt['completed_at'])); ?>)
                        </span>
                    </div>
                <?php endif; ?>

                <?php if ($allLessonsCompleted): ?>
                    <?php if (!$lastAttempt): ?>
                        <p>Вы прошли все уроки! Теперь можете приступить к итоговому тесту.</p>
                    <?php endif; ?>
                    <a href="index.php?content=test.php&test_id=<?= $testInfo['test_id']; ?>" class="test-block__button test-block__button--start">
                        <?= $lastAttempt ? 'Пройти тест еще раз' : 'Начать тест'; ?>
                    </a>
                <?php else: ?>
                    <div class="test-block__locked-message">
                        <img src="images/lock-icon.svg" alt="Замок">
                        <span>Тест будет доступен после прохождения всех уроков по этому предмету.</span>
                    </div>
                    <button class="test-block__button test-block__button--disabled" disabled>Тест заблокирован</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php endif; ?>

    <div class="navigation-buttons">
         <a href="index.php?content=zadaniya.php" class="nav-button nav-button--back">Назад к предметам</a>
    </div>

</div>

<!-- Конец HTML для lessons.php -->

<!-- Контейнер для Toast уведомлений (если его еще нет в index.php, лучше добавить сюда) -->
<div id="toast-container"></div> 

<script>
// ----- Функция showToast (скопировано из lesson.php) ----- 
function showToast(message, duration = 5000) {
    const container = document.getElementById('toast-container');
    if (!container) {
        console.error('Toast container #toast-container not found!');
        // alert(message); // Fallback if container is missing for some reason
        return; 
    }

    const toast = document.createElement('div');
    toast.className = 'toast-notification';
    toast.textContent = message;

    container.prepend(toast); // Новые сверху

    requestAnimationFrame(() => {
        toast.classList.add('show');
    });

    const hideTimeout = setTimeout(() => {
        toast.classList.remove('show');
    }, duration - 500); 

    const removeTimeout = setTimeout(() => {
        toast.remove();
    }, duration);

    toast.addEventListener('click', () => {
        clearTimeout(hideTimeout);
        clearTimeout(removeTimeout);
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 400); // Время на анимацию скрытия
    });
}

// ----- Обработчик для кнопок "Избранное" в списке уроков -----
document.addEventListener('DOMContentLoaded', function() {
    const favoriteButtons = document.querySelectorAll('.lesson-item__favorite-btn');
    const lessonListItems = document.querySelectorAll('.lessons-list .lesson-item');
    const tabButtons = document.querySelectorAll('.lessons-view-toggle .tab-button');
    const lessonsListContainer = document.querySelector('.lessons-list');
    const noFavoritesMessage = document.getElementById('no-favorite-lessons-message');
    const testBlock = document.querySelector('.test-block'); // Получаем ссылку на блок с тестом

    // --- Обработчик для вкладок "Все уроки" / "Избранное" ---
    tabButtons.forEach(tab => {
        tab.addEventListener('click', function() {
            // Снимаем класс active со всех вкладок и добавляем к текущей
            tabButtons.forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');

            const viewMode = this.dataset.view;
            let favoritesFound = false;

            lessonListItems.forEach(item => {
                const favoriteButtonInItem = item.querySelector('.lesson-item__favorite-btn');
                const isItemFavorited = favoriteButtonInItem && favoriteButtonInItem.classList.contains('favorited');

                if (viewMode === 'all') {
                    item.style.display = ''; // Восстанавливаем display по умолчанию (flex из CSS)
                } else if (viewMode === 'favorites') {
                    if (isItemFavorited) {
                        item.style.display = '';
                        favoritesFound = true;
                    } else {
                        item.style.display = 'none';
                    }
                }
            });

            // Показываем/скрываем сообщение об отсутствии избранных
            if (viewMode === 'favorites') {
                if (favoritesFound) {
                    noFavoritesMessage.style.display = 'none';
                    if(lessonsListContainer) lessonsListContainer.style.display = '';
                } else {
                    noFavoritesMessage.style.display = 'block';
                    if(lessonsListContainer) lessonsListContainer.style.display = 'none'; // Скрываем пустой список
                }
                if (testBlock) testBlock.style.display = 'none'; // Скрываем блок теста в избранном
            } else { // 'all' view
                noFavoritesMessage.style.display = 'none';
                if(lessonsListContainer) lessonsListContainer.style.display = '';
                if (testBlock) testBlock.style.display = ''; // Показываем блок теста во всех уроках
            }
        });
    });

    // --- Существующий обработчик для кнопок "Избранное" в списке уроков ---
    favoriteButtons.forEach(button => {
        button.addEventListener('click', function() {
            const lessonId = this.dataset.lessonId;
            const currentButton = this; // Сохраняем ссылку на кнопку
            const srSpan = currentButton.querySelector('span.sr-only');

            // Временная блокировка кнопки во время запроса
            currentButton.disabled = true;
            currentButton.style.opacity = '0.7';

            fetch('toggle_favorite.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json' 
                },
                body: `lesson_id=${lessonId}`
            })
            .then(response => {
                // Проверяем, вернулся ли JSON. Если нет, это может быть HTML ошибка.
                const contentType = response.headers.get('content-type');
                if (contentType && contentType.includes('application/json')) {
                    return response.json().then(data => ({ ok: response.ok, data }));
                }
                // Если не JSON, читаем как текст и предполагаем ошибку
                return response.text().then(text => {
                    console.error('Server did not return JSON:', text);
                    return { ok: false, data: { success: false, message: 'Ошибка сервера. Попробуйте позже.' } };
                });
            })
            .then(({ ok, data }) => {
                if (data && data.success) { // Используем data.success из ответа JSON
                    const newFavoritedStatus = data.isFavorited;
                    currentButton.classList.toggle('favorited', newFavoritedStatus);
                    const newTitle = newFavoritedStatus ? 'Удалить из избранного' : 'Добавить в избранное';
                    currentButton.title = newTitle;
                    if (srSpan) srSpan.textContent = newTitle;
                    
                    showToast(data.message || (newFavoritedStatus ? 'Добавлено в избранное!' : 'Удалено из избранного!'));

                    // После изменения статуса избранного, если активна вкладка "Избранное",
                    // нужно обновить видимость элементов
                    const activeTab = document.querySelector('.lessons-view-toggle .tab-button.active');
                    if (activeTab && activeTab.dataset.view === 'favorites') {
                        // "Кликаем" по активной вкладке, чтобы перерисовать список
                        activeTab.click(); 
                    }
                } else {
                    // Показываем сообщение об ошибке из JSON, или общее
                    showToast(data.message || 'Не удалось изменить статус избранного.', 5000);
                    console.error('Favorite toggle error on lessons page:', data.message);
                }
            })
            .catch(error => {
                console.error('Fetch error (favorite toggle on lessons page):', error);
                showToast('Сетевая ошибка. Не удалось связаться с сервером.', 5000);
            })
            .finally(() => {
                // Снимаем блокировку кнопки
                currentButton.disabled = false;
                currentButton.style.opacity = '1';
            });
        });
    });
});
</script>

</body>
</html>