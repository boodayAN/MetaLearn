<?php
// session_start(); // Сессия должна быть уже запущена в index.php
require_once 'dbconnect.php'; // Подключение к БД

// Проверка авторизации (лучше делать в index.php)
if (!isset($_SESSION['user_id'])) {
    // Обертка с ID нужна даже для сообщения об ошибке
    echo "<div id='zadaniya-content'><p class='zadaniya-error-message'>Пожалуйста, войдите в систему, чтобы просмотреть предметы.</p></div>";
    return; // Прерываем выполнение скрипта
}

$userId = $_SESSION['user_id'];
$subjectsData = []; // Массив для хранения данных о предметах и прогрессе
$db_error_message = '';

// --- PHP код для получения данных (остается как был) ---
// 1. Получаем все предметы
$sql_subjects = "SELECT subject_id, subject_code, name, description, image_path FROM subjects ORDER BY name";
$result_subjects = $conn->query($sql_subjects);
if ($result_subjects) {
    while ($subject = $result_subjects->fetch_assoc()) {
        $subject_id = $subject['subject_id']; $subject_code = $subject['subject_code'];
        // 2. Общее количество уроков
        $sql_total = "SELECT COUNT(*) as total FROM lessons WHERE subject_id = ?";
        $stmt_total = $conn->prepare($sql_total); $totalLessons = 0;
        if ($stmt_total) { $stmt_total->bind_param("i", $subject_id); $stmt_total->execute(); $result_total = $stmt_total->get_result(); $totalLessons = $result_total->fetch_assoc()['total'] ?? 0; $stmt_total->close(); }
        else { error_log("Err total lessons: " . $conn->error); }
        // 3. Пройденные уроки
        $sql_completed = "SELECT COUNT(cl.lesson_id) as completed FROM completed_lessons cl JOIN lessons l ON cl.lesson_id = l.lesson_id WHERE cl.user_id = ? AND l.subject_id = ?";
        $stmt_completed = $conn->prepare($sql_completed); $completedLessons = 0;
         if ($stmt_completed) { $stmt_completed->bind_param("ii", $userId, $subject_id); $stmt_completed->execute(); $result_completed = $stmt_completed->get_result(); $completedLessons = $result_completed->fetch_assoc()['completed'] ?? 0; $stmt_completed->close(); }
         else { error_log("Err completed lessons: " . $conn->error); }
        // 4. Прогресс
        $progressPercent = ($totalLessons > 0) ? round(($completedLessons / $totalLessons) * 100) : 0;
        // 5. Сохраняем
        $subjectsData[] = [
            'id' => $subject_id, 'code' => $subject_code, 'name' => $subject['name'],
            'description' => $subject['description'], 'image' => $subject['image_path'] ?? 'images/default_subject.jpg',
            'total_lessons' => $totalLessons, 'completed_lessons' => $completedLessons,
            'progress_percent' => $progressPercent ];
    }
} else { $db_error_message = "Ошибка загрузки предметов."; error_log("Err fetching subjects: " . $conn->error); }
// --- Конец PHP кода ---
?>

<!-- Подключаем специальный CSS для этой страницы -->
<link rel="stylesheet" href="css/zadaniya.css">

<!-- Начало контента страницы -->
<div id="zadaniya-content">

    <!-- Облако, скопированное из achievements.php -->
    <div class="svg-oblako" style="margin-bottom: -80px; pointer-events: none;">
<svg xmlns="http://www.w3.org/2000/svg"  width="1155" height="130" viewBox="0 0 1155 130" fill="none"> <path d="M1080.94 19.0302C1084.25 44.1669 1159.05 37.4389 1154.83 51.9977C1143.77 105.445 1087.34 123.761 1066.98 127.923C1037.31 133.988 986.608 112.789 974.48 105.445C919.213 71.9781 843.374 139.423 737.5 122C631.626 104.577 573.062 30.5823 573.062 -14.9364C573.062 -60.455 671.436 -36.9147 735.374 -36.9147C799.313 -36.9147 1086.18 -26.9246 1080.94 19.0302Z" fill="#E8F8F5"></path> <path d="M748.223 20C773.162 158.5 622.964 118.893 583.857 111.5C488.637 93.5 480.081 130 417.79 130C355.498 130 305 93.0635 305 47.5C305 1.93651 355.498 -35 417.79 -35C480.081 -35 748.223 -25.5635 748.223 20Z" fill="#A2E0D6"></path> <path d="M469 -51C493.938 87.5 317.964 118.893 278.857 111.5C183.637 93.5 175.081 130 112.79 130C50.4976 130 0 93.0635 0 47.5C0 1.93648 50.4976 -35 112.79 -35C175.081 -35 469 -96.5635 469 -51Z" fill="#17B198"></path> <circle cx="839" cy="115" r="10" fill="#A2E0D6"></circle> </svg> 
</div>

    <h1>Предметы для изучения</h1>
    <p class="zadaniya-certificate-info">После успешного прохождения всех уроков и получения 100% на итоговом тесте вы получите именной сертификат. Скачать его можно будет в личном кабинете в разделе «Мои сертификаты».</p>

    <!-- Блок поиска уроков -->
    <div class="lesson-search-bar">
        <input type="text" id="lessonSearchInput" placeholder="Найти урок по названию...">
        <button id="lessonSearchButton">Искать</button>
    </div>
    <div id="searchResultsWrapper"> <!-- Обертка для позиционирования -->
        <div class="search-results-container" id="lessonSearchResults">
            <!-- Результаты поиска будут вставлены сюда с помощью JavaScript -->
        </div>
    </div>

    <!-- Сообщения и сетка предметов (HTML без изменений, стили изолированы) -->
    <?php if (!empty($db_error_message)): ?>
        <p class="zadaniya-error-message"><?= htmlspecialchars($db_error_message); ?></p>
    <?php elseif (empty($subjectsData)): ?>
        <p class="zadaniya-no-subjects-message">Предметы для изучения пока не добавлены.</p>
    <?php else: ?>
        <div class="subjects-grid">
            <?php foreach ($subjectsData as $subject): ?>
                <a href="index.php?content=lessons.php&subject=<?= htmlspecialchars($subject['code']); ?>" class="subject-card">
                    <div class="subject-card__image-wrapper">
                        <img src="<?= htmlspecialchars($subject['image']); ?>" alt="Иллюстрация к предмету <?= htmlspecialchars($subject['name']); ?>" class="subject-card__image">
                    </div>
                    <div class="subject-card__content">
                        <div>
                        <h2 class="subject-card__title"><?= htmlspecialchars($subject['name']); ?></h2>
                        <p class="subject-card__description"><?= htmlspecialchars($subject['description']); ?></p>
                        </div>
                        <div class="subject-card__progress">
                            <div class="progress-bar-container">
                                <div class="progress-bar" style="width: <?= $subject['progress_percent']; ?>%;"></div>
                            </div>
                            <p class="progress-text">
                                Пройдено <?= $subject['completed_lessons']; ?> из <?= $subject['total_lessons']; ?> (<?= $subject['progress_percent']; ?>%)
                            </p>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- JavaScript для поиска -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('lessonSearchInput');
    const searchButton = document.getElementById('lessonSearchButton');
    const resultsContainer = document.getElementById('lessonSearchResults');

    function performSearch() {
        const query = searchInput.value.trim();

        if (query.length < 2) {
            resultsContainer.style.display = 'none';
            return;
        }

        resultsContainer.style.display = 'block';
        resultsContainer.innerHTML = '<div class="search-results__message">Идет поиск...</div>';

        fetch('search_lessons.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `query=${encodeURIComponent(query)}`
        })
        .then(response => response.json())
            .then(data => {
            if (data.error) {
                resultsContainer.innerHTML = `<div class="search-results__message search-results__message--error">${data.error}</div>`;
                return;
            }

            if (data.length === 0) {
                resultsContainer.innerHTML = '<div class="search-results__message">Ничего не найдено. Попробуйте другой запрос.</div>';
                return;
            }

            let html = '<ul class="search-results__list">';
            data.forEach(lesson => {
                html += `
                    <li class="search-results__item">
                        <a href="index.php?content=lesson.php&lesson_id=${lesson.lesson_id}" class="search-results__link">
                            <div class="search-results__text-content">
                                <span class="search-results__title">${lesson.title}</span>
                                <span class="search-results__subject">Предмет: ${lesson.subject_name}</span>
                            </div>
                        </a>
                    </li>
                `;
                    });
            html += '</ul>';
            resultsContainer.innerHTML = html;
            })
        .catch(error => {
            console.error('Ошибка поиска:', error);
            resultsContainer.innerHTML = '<div class="search-results__message search-results__message--error">Произошла ошибка при поиске.</div>';
        });
    }

    if (searchButton && searchInput && resultsContainer) {
        searchButton.addEventListener('click', performSearch);
        searchInput.addEventListener('keyup', function(event) {
            if (event.key === 'Enter') {
                performSearch();
            }
        });
    }
});
</script>