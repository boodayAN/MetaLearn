<?php
// session_start(); // Должен быть в index.php
require_once 'dbconnect.php'; // Подключение к БД

// Проверка авторизации (лучше делать в index.php)
if (!isset($_SESSION['user_id'])) {
    echo "<div class='main-content'><p class='error-message'>Пожалуйста, войдите в систему.</p></div>";
    return;
}

$userId = $_SESSION['user_id'];
$lessonId = isset($_GET['lesson_id']) ? (int)$_GET['lesson_id'] : 0; // Получаем ID урока из URL

if ($lessonId <= 0) {
    echo "<div class='main-content'><p class='error-message'>Ошибка: Неверный ID урока.</p></div>";
    return;
}

$lessonData = null;
$subjectData = null;
$isCompleted = false;
$isFavorited = false;
$db_error_message = '';
// Добавляем переменные для навигации
$prev_lesson_id = null;
$next_lesson_id = null;
$current_lesson_order = null; // Сохраним порядок текущего урока

// Новые переменные для рейтинга
$averageRating = 0;
$ratingCount = 0;
$userRating = 0; // Оценка текущего пользователя (0 если не ставил)
$userNoteText = ''; // Новая переменная для текста заметки

// 1. Получаем данные урока
// Изменяем запрос, чтобы сразу получить lesson_order
$sql_lesson = "SELECT l.lesson_id, l.title, l.content, l.image_path, l.subject_id, l.lesson_order, s.subject_code, s.name as subject_name
               FROM lessons l
               JOIN subjects s ON l.subject_id = s.subject_id
               WHERE l.lesson_id = ?";
$stmt_lesson = $conn->prepare($sql_lesson);

if ($stmt_lesson) {
    $stmt_lesson->bind_param("i", $lessonId);
    $stmt_lesson->execute();
    $result_lesson = $stmt_lesson->get_result();
    $lessonData = $result_lesson->fetch_assoc();
    $stmt_lesson->close();

    // Если урок найден, ищем соседей
    if ($lessonData) {
        $current_subject_id = $lessonData['subject_id'];
        $current_lesson_order = $lessonData['lesson_order'];

        // Ищем предыдущий урок
        $prev_order = $current_lesson_order - 1;
        if ($prev_order > 0) {
            $stmt_prev = $conn->prepare("SELECT lesson_id FROM lessons WHERE subject_id = ? AND lesson_order = ? LIMIT 1");
            if ($stmt_prev) {
                $stmt_prev->bind_param('ii', $current_subject_id, $prev_order);
                $stmt_prev->execute();
                $result_prev = $stmt_prev->get_result();
                if ($row_prev = $result_prev->fetch_assoc()) {
                    $prev_lesson_id = $row_prev['lesson_id'];
                }
                $stmt_prev->close();
            } else {
                 error_log("Error preparing statement for previous lesson: " . $conn->error);
            }
        }

        // Ищем следующий урок
        $next_order = $current_lesson_order + 1;
        $stmt_next = $conn->prepare("SELECT lesson_id FROM lessons WHERE subject_id = ? AND lesson_order = ? LIMIT 1");
         if ($stmt_next) {
            $stmt_next->bind_param('ii', $current_subject_id, $next_order);
            $stmt_next->execute();
            $result_next = $stmt_next->get_result();
            if ($row_next = $result_next->fetch_assoc()) {
                $next_lesson_id = $row_next['lesson_id'];
            }
            $stmt_next->close();
         } else {
              error_log("Error preparing statement for next lesson: " . $conn->error);
         }
    }

} else {
    $db_error_message = "Ошибка загрузки данных урока.";
    error_log("Error fetching lesson data: " . $conn->error);
}

if (!$lessonData) {
    echo "<div class='main-content'><p class='error-message'>Ошибка: Урок с ID ".$lessonId." не найден.</p></div>";
    return;
}

// 2. Проверяем, пройден ли урок текущим пользователем
$sql_completed = "SELECT completion_id FROM completed_lessons WHERE user_id = ? AND lesson_id = ?";
$stmt_completed = $conn->prepare($sql_completed);
if ($stmt_completed) {
    $stmt_completed->bind_param("ii", $userId, $lessonId);
    $stmt_completed->execute();
    $result_completed = $stmt_completed->get_result();
    if ($result_completed->num_rows > 0) {
        $isCompleted = true;
    }
    $stmt_completed->close();
} else {
     error_log("Error checking lesson completion: " . $conn->error);
}

// 3. Проверяем, добавлен ли урок в избранное
if ($lessonData) { // Проверяем только если данные урока успешно загружены
    $sql_favorite = "SELECT user_id FROM user_favorite_lessons WHERE user_id = ? AND lesson_id = ? LIMIT 1";
    $stmt_favorite = $conn->prepare($sql_favorite);
    if ($stmt_favorite) {
        $stmt_favorite->bind_param("ii", $userId, $lessonId);
        $stmt_favorite->execute();
        $result_favorite = $stmt_favorite->get_result();
        if ($result_favorite->num_rows > 0) {
            $isFavorited = true;
        }
        $stmt_favorite->close();
    } else {
        error_log("Error preparing statement for favorite check: " . $conn->error);
        // Не показываем ошибку пользователю, но логируем
    }
}

// --- 4. Получаем данные о рейтинге урока --- (Новый блок)
if ($lessonData) {
    // Средний рейтинг и количество оценок
    $sql_avg_rating = "SELECT AVG(rating) as avg_r, COUNT(rating_id) as count_r FROM lesson_ratings WHERE lesson_id = ?";
    $stmt_avg = $conn->prepare($sql_avg_rating);
    if ($stmt_avg) {
        $stmt_avg->bind_param("i", $lessonId);
        $stmt_avg->execute();
        $result_avg = $stmt_avg->get_result();
        if ($row_avg = $result_avg->fetch_assoc()) {
            $averageRating = round($row_avg['avg_r'] ?? 0, 1); // Округляем до 1 знака
            $ratingCount = (int)($row_avg['count_r'] ?? 0);
        }
        $stmt_avg->close();
    } else {
        error_log("Error preparing statement for average rating: " . $conn->error);
    }

    // Оценка текущего пользователя
    $sql_user_rating = "SELECT rating FROM lesson_ratings WHERE user_id = ? AND lesson_id = ? LIMIT 1";
    $stmt_user = $conn->prepare($sql_user_rating);
    if ($stmt_user) {
        $stmt_user->bind_param("ii", $userId, $lessonId);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        if ($row_user = $result_user->fetch_assoc()) {
            $userRating = (int)$row_user['rating'];
        }
        $stmt_user->close();
    } else {
         error_log("Error preparing statement for user rating: " . $conn->error);
    }
}

// --- 5. Получаем заметку пользователя к уроку --- (Новый блок)
if ($lessonData) {
    $sql_note = "SELECT notes_text FROM user_lesson_notes WHERE user_id = ? AND lesson_id = ? LIMIT 1";
    $stmt_note = $conn->prepare($sql_note);
    if ($stmt_note) {
        $stmt_note->bind_param("ii", $userId, $lessonId);
        $stmt_note->execute();
        $result_note = $stmt_note->get_result();
        if ($row_note = $result_note->fetch_assoc()) {
            $userNoteText = $row_note['notes_text'] ?? ''; // Получаем текст или пустую строку
        }
        $stmt_note->close();
    } else {
        error_log("Error preparing statement for user note: " . $conn->error);
    }
}

?>

<!-- Начало HTML для lesson.php -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Урок: <?= htmlspecialchars($lessonData['title']); ?></title>
<link rel="stylesheet" href="css/lessons.css">
</head>
<body> <!-- Предполагаем, что lesson.php вставляется в body -->

<div class="lesson-page-content">
    <nav class="breadcrumbs">
         <a href="index.php?content=zadaniya.php">Предметы</a> /
         <a href="index.php?content=lessons.php&subject=<?= htmlspecialchars($lessonData['subject_code']); ?>"><?= htmlspecialchars($lessonData['subject_name']); ?></a>
    </nav>

    <div class="lesson-header">
    <h1><?= htmlspecialchars($lessonData['title']); ?></h1>
    </div>

     <?php if (!empty($db_error_message)): ?>
        <p class="error-message"><?= htmlspecialchars($db_error_message); ?></p>
     <?php endif; ?>

    <?php if ($lessonData['image_path']): ?>
        <div class="lesson-image-container">
             <img src="<?= htmlspecialchars($lessonData['image_path']); ?>" alt="Иллюстрация к уроку" class="lesson-image">
        </div>
    <?php endif; ?>

    <div class="lesson-content-text">
        <?php
            // Разделяем текст на абзацы по переносу строки.
            // Это позволяет нам стилизовать каждый абзац отдельно.
            $paragraphs = preg_split('/\\r\\n|\\r|\\n/', $lessonData['content']);
            foreach ($paragraphs as $paragraph) {
                $trimmed_paragraph = trim($paragraph);
                if (!empty($trimmed_paragraph)) {
                    echo '<p>' . htmlspecialchars($trimmed_paragraph, ENT_QUOTES, 'UTF-8') . '</p>';
                }
            }
        ?>
    </div>

    <!-- Новая Интерактивная панель -->
    <div class="lesson-interactive-bar">
        <!-- Избранное - ВОЗВРАТ К ПЕРВОМУ SVG -->
        <button id="favoriteBtn"
                class="action-button action-button--favorite <?= $isFavorited ? 'favorited' : '' ?>"
                data-lesson-id="<?= $lessonId; ?>"
                title="<?= $isFavorited ? 'Удалить из избранного' : 'Добавить в избранное' ?>">
            <!-- SVG Иконка Сердца (Первый вариант) -->
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16">
                 <path fill-rule="evenodd" d="M8 1.314C12.438-3.248 23.534 4.735 8 15-7.534 4.736 3.562-3.248 8 1.314z"/>
            </svg>
            <span class="sr-only"><?= $isFavorited ? 'Удалить из избранного' : 'Добавить в избранное' ?></span>
        </button>

        <!-- Рейтинг -->
        <div class="lesson-rating-widget">
            <div class="rating-stars" id="lessonRatingStars" data-lesson-id="<?= $lessonId ?>">
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <input type="radio" name="lessonRating" id="rating-<?= $i ?>" value="<?= $i ?>" <?= ($userRating == $i) ? 'checked' : '' ?>>
                    <label for="rating-<?= $i ?>" title="Оценка: <?= $i ?>">★</label>
                <?php endfor; ?>
            </div>
            <div class="rating-info" id="lessonRatingInfo">
                (<?= $averageRating > 0 ? 'ср. <strong>' . $averageRating . '</strong>/' : '' ?><?= $ratingCount ?> оценок)
            </div>
        </div>

        <!-- Статус прохождения -->
        <div class="lesson-completion-status">
         <?php if (!$isCompleted): ?>
                <button id="markAsCompletedBtn" class="action-button--complete" data-lesson-id="<?= $lessonId; ?>">
                 ✓ Отметить как пройденный
            </button>
         <?php else: ?>
                 <span class="action-button--completed-info">
                  ✓ Урок пройден
             </span>
         <?php endif; ?>
    </div>

        <!-- Кнопка Заметок -->
        <button id="toggleNotesBtn" class="action-button action-button--notes-toggle" title="Показать/скрыть заметки">
             <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
             <span class="sr-only">Показать/скрыть заметки</span>
        </button>

    </div>
    <!-- Конец интерактивной панели -->

    <!-- Панель заметок (скрыта по умолчанию) -->
    <div id="lessonNotesPanel" class="lesson-notes-panel">
        <!-- <h3>Мои заметки к уроку</h3> убрали заголовок, т.к. кнопка его заменяет -->
        <textarea id="lessonNoteTextarea"
                  class="lesson-note-textarea"
                  placeholder="Введите ваши заметки здесь..."><?= htmlspecialchars($userNoteText); ?></textarea>
        <div>
            <button id="saveNoteBtn" class="lesson-note-save-btn" data-lesson-id="<?= $lessonId; ?>">Сохранить заметку</button>
            <span id="noteSaveStatus" class="note-save-status"></span>
        </div>
    </div>
    <!-- Конец панели заметок -->


    <!-- Навигация -->
    <?php if ($prev_lesson_id || $next_lesson_id): ?>
        <div class="lesson-navigation">
            <?php if ($prev_lesson_id): ?>
                <a href="index.php?content=lesson.php&lesson_id=<?= $prev_lesson_id; ?>" class="btn-secondary">&larr; Предыдущий урок</a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>

            <?php if ($next_lesson_id): ?>
                <a href="index.php?content=lesson.php&lesson_id=<?= $next_lesson_id; ?>" class="btn-primary">Следующий урок &rarr;</a>
            <?php else: ?>
                 <span></span>
             <?php endif; ?>
        </div>
    <?php endif; ?>
    <!-- Конец навигации -->

    <!-- Сообщение об ошибке для AJAX (для кнопки "Пройдено", если она выдаст ошибку) -->
     <div id="lessonActionError" class="error-message" style="display: none; margin-top: 15px; text-align: center;"></div>

</div> <!-- Конец .lesson-page-content -->

<!-- JavaScript -->
<script>
    // ----- ОБНОВЛЕННАЯ ФУНКЦИЯ showToast ----- 
    function showToast(message, duration = 5000) {
        const container = document.getElementById('toast-container');
        if (!container) {
            console.error('Toast container #toast-container not found!');
            return; 
        }

        const toast = document.createElement('div');
        toast.className = 'toast-notification'; // Основной класс стиля
        toast.textContent = message;

        container.prepend(toast); // Добавляем в начало контейнера

        // Запускаем анимацию появления, добавляя класс .show
        // Небольшая задержка через requestAnimationFrame для срабатывания transition
        requestAnimationFrame(() => {
            toast.classList.add('show');
        });

        // Таймер на запуск анимации скрытия
        const hideTimeout = setTimeout(() => {
            toast.classList.remove('show');
            // Добавляем класс hide, чтобы CSS применил анимацию скрытия
            // toast.classList.add('hide'); // Убрали, т.к. transition сработает на удаление .show
        }, duration - 500); // Начинаем скрывать за 500мс до конца

        // Таймер на удаление из DOM после завершения анимации скрытия
        const removeTimeout = setTimeout(() => {
            toast.remove();
        }, duration);

        // Раннее скрытие по клику
        toast.addEventListener('click', () => {
            clearTimeout(hideTimeout);
            clearTimeout(removeTimeout);
            toast.classList.remove('show');
            // toast.classList.add('hide'); // Убрали
            // Даем время на анимацию скрытия перед удалением
            setTimeout(() => toast.remove(), 400); // 400ms - время transition
        });
    }
    // ----- КОНЕЦ ОБНОВЛЕНИЯ showToast ----- 

    const markButton = document.getElementById('markAsCompletedBtn');
    const errorMessageDiv = document.getElementById('lessonActionError');
    const favoriteButton = document.getElementById('favoriteBtn');
    const ratingStarsContainer = document.getElementById('lessonRatingStars');
    const ratingInfoContainer = document.getElementById('lessonRatingInfo');
    const saveNoteButton = document.getElementById('saveNoteBtn');
    const noteTextarea = document.getElementById('lessonNoteTextarea');
    const noteSaveStatus = document.getElementById('noteSaveStatus');
    const toggleNotesButton = document.getElementById('toggleNotesBtn');
    const notesPanel = document.getElementById('lessonNotesPanel');

    // --- Обработчик кнопки "Отметить как пройденный" --- 
    if (markButton) {
        markButton.addEventListener('click', function() {
            const lessonId = this.dataset.lessonId;
            const button = this;
            const completionContainer = button.closest('.lesson-completion-status'); 

            errorMessageDiv.style.display = 'none';
            errorMessageDiv.textContent = '';
            button.disabled = true;
            button.textContent = 'Обработка...';

            fetch('mark_completed.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json'
                },
                body: `lesson_id=${lessonId}`
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                     if(completionContainer) {
                    const completedInfo = document.createElement('span');
                         completedInfo.className = 'action-button--completed-info';
                    completedInfo.innerHTML = '✓ Урок пройден';
                         completionContainer.innerHTML = ''; 
                         completionContainer.appendChild(completedInfo); 
                     }
                    showToast('✓ Урок отмечен как пройденный!');
                } else {
                    errorMessageDiv.textContent = data.message || 'Неизвестная ошибка при отметке урока.';
                    errorMessageDiv.style.display = 'block';
                    button.disabled = false;
                    button.textContent = '✓ Отметить как пройденный';
                }
            })
            .catch(error => {
                console.error('Ошибка fetch (mark completed):', error);
                errorMessageDiv.textContent = 'Произошла сетевая ошибка. Попробуйте еще раз.';
                errorMessageDiv.style.display = 'block';
                button.disabled = false;
                 button.textContent = '✓ Отметить как пройденный';
            });
        });
    }

    // --- Обработчик кнопки "Избранное" --- 
    if (favoriteButton) {
        favoriteButton.addEventListener('click', function() {
            const lessonId = this.dataset.lessonId;
            const button = this;
            const srSpan = button.querySelector('span.sr-only');

            button.disabled = true;
            button.style.opacity = '0.5';

            fetch('toggle_favorite.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json'
                },
                body: `lesson_id=${lessonId}`
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    const newFavoritedStatus = data.isFavorited;
                    button.classList.toggle('favorited', newFavoritedStatus);
                    const newTitle = newFavoritedStatus ? 'Удалить из избранного' : 'Добавить в избранное';
                    button.title = newTitle;
                    if (srSpan) srSpan.textContent = newTitle;
                    showToast(data.message || (newFavoritedStatus ? 'Добавлено в избранное!' : 'Удалено из избранного!'));
                } else {
                    showToast(data.message || 'Ошибка при изменении статуса избранного.', 5000);
                    console.error('Favorite toggle error:', data.message);
                }
            })
            .catch(error => {
                console.error('Ошибка fetch (favorite):', error);
                showToast('Произошла сетевая ошибка. Попробуйте еще раз.', 5000);
            })
            .finally(() => {
                 button.disabled = false;
                 button.style.opacity = '';
             });
        });
    }

    // --- Обработчик виджета рейтинга --- 
    if (ratingStarsContainer) {
        const lessonId = ratingStarsContainer.dataset.lessonId;
        const stars = ratingStarsContainer.querySelectorAll('input[type="radio"]');

        stars.forEach(star => {
            star.addEventListener('change', function() { 
                const ratingValue = this.value;
                
                stars.forEach(s => s.disabled = true);
                ratingStarsContainer.style.opacity = '0.5';

                fetch('rate_lesson.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'Accept': 'application/json'
                    },
                    body: `lesson_id=${lessonId}&rating=${ratingValue}`
                })
                .then(response => response.json().then(data => ({ ok: response.ok, data })))
                .then(({ ok, data }) => {
                    if (ok && data.success) {
                        showToast(data.message || 'Спасибо за вашу оценку!');
                        if (ratingInfoContainer && typeof data.newAverageRating !== 'undefined' && typeof data.newRatingCount !== 'undefined') {
                             let ratingText = '(';
                             if (data.newAverageRating > 0) {
                                ratingText += `ср. <strong>${data.newAverageRating}</strong>/`;
                             }
                             ratingText += `${data.newRatingCount} оценок)`;
                             ratingInfoContainer.innerHTML = ratingText;
                        }
                    } else {
                        showToast(data.message || 'Ошибка при сохранении оценки.', 5000);
                         console.error('Rating submit error:', data.message);
                         // Опционально: Откат выбора звезды, если сервер вернул ошибку
                         const currentChecked = ratingStarsContainer.querySelector('input[type="radio"]:checked');
                         const previousUserRating = <?= $userRating; ?>; // Берем из PHP
                         if (currentChecked && currentChecked.value != previousUserRating) { // Если выбрана новая звезда и она не совпадает с исходной
                              currentChecked.checked = false; // Снимаем отметку с ошибочно выбранной
                              const previousStar = ratingStarsContainer.querySelector(`#rating-${previousUserRating}`);
                              if (previousStar) {
                                  previousStar.checked = true; // Восстанавливаем старую оценку
                              }
                         }
                    }
                })
                .catch(error => {
                    console.error('Ошибка fetch (rating):', error); // Ошибка сети
                    showToast('Произошла сетевая ошибка при отправке оценки.', 5000);
                    // Откат выбора звезды при сетевой ошибке
                    const currentChecked = ratingStarsContainer.querySelector('input[type="radio"]:checked');
                    const previousUserRating = <?= $userRating; ?>;
                    if (currentChecked && currentChecked.value != previousUserRating) {
                         currentChecked.checked = false;
                         const previousStar = ratingStarsContainer.querySelector(`#rating-${previousUserRating}`);
                         if (previousStar) {
                             previousStar.checked = true;
                         }
                    }
                })
                .finally(() => {
                     stars.forEach(s => s.disabled = false);
                     ratingStarsContainer.style.opacity = '1';
                 });
            });
        });
    }

    // --- Обработчик сохранения заметки --- 
    if (saveNoteButton && noteTextarea && noteSaveStatus) {
        const lessonId = saveNoteButton.dataset.lessonId;

        saveNoteButton.addEventListener('click', function() {
            const noteText = noteTextarea.value; 
            const button = this;

            button.disabled = true;
            button.textContent = 'Сохранение...';
            noteSaveStatus.textContent = ''; 

            fetch('save_note.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json'
                },
                body: `lesson_id=${lessonId}&notes_text=${encodeURIComponent(noteText)}`
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    noteSaveStatus.textContent = 'Сохранено!';
                    showToast(data.message || 'Заметка успешно сохранена!');
                    setTimeout(() => { noteSaveStatus.textContent = ''; }, 2500);
                } else {
                    noteSaveStatus.textContent = 'Ошибка сохранения.';
                    showToast(data.message || 'Не удалось сохранить заметку.', 5000);
                    console.error('Note save error:', data.message);
                }
            })
            .catch(error => {
                console.error('Ошибка fetch (note):', error); // Ошибка сети
                noteSaveStatus.textContent = 'Ошибка сети.';
                showToast('Произошла сетевая ошибка при сохранении заметки.', 5000);
            })
            .finally(() => {
                 button.disabled = false;
                 button.textContent = 'Сохранить заметку';
             });
        });
    }

    // --- Обработчик кнопки показа/скрытия заметок --- 
    if (toggleNotesButton && notesPanel) {
        toggleNotesButton.addEventListener('click', function() {
            notesPanel.classList.toggle('notes-visible');
            // Обновляем title кнопки
            this.title = notesPanel.classList.contains('notes-visible') ? 'Скрыть заметки' : 'Показать заметки';
            // Добавляем/удаляем класс для самой кнопки (для стилей)
            this.classList.toggle('notes-active', notesPanel.classList.contains('notes-visible'));

            if (notesPanel.classList.contains('notes-visible')) {
                noteTextarea.focus();
            }
        });
    }

</script>

<!-- Контейнер для Toast уведомлений -->
<div id="toast-container"></div>

</body>
</html>