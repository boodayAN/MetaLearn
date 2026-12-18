<?php
// session_start(); // Должен быть в index.php
require_once 'dbconnect.php';

// --- Проверка авторизации и ID теста ---
if (!isset($_SESSION['user_id'])) {
    echo "<div class='main-content'><p class='error-message'>Пожалуйста, войдите в систему, чтобы пройти тест.</p></div>";
    return;
}
$userId = $_SESSION['user_id'];
$testId = isset($_GET['test_id']) ? (int)$_GET['test_id'] : 0;

if ($testId <= 0) {
    echo "<div class='main-content'><p class='error-message'>Ошибка: Неверный ID теста.</p></div>";
    return;
}

// --- Загрузка данных о тесте и предмете ---
$testInfo = null;
$subjectId = null; // ID предмета, к которому относится тест
$db_error_message = '';

$sql_test_info = "SELECT t.test_id, t.title, t.description, t.subject_id, s.name as subject_name, s.subject_code
                  FROM tests t
                  JOIN subjects s ON t.subject_id = s.subject_id
                  WHERE t.test_id = ?";
$stmt_test_info = $conn->prepare($sql_test_info);

if ($stmt_test_info) {
    $stmt_test_info->bind_param("i", $testId);
    $stmt_test_info->execute();
    $result_test_info = $stmt_test_info->get_result();
    $testInfo = $result_test_info->fetch_assoc();
    $stmt_test_info->close();
    if ($testInfo) {
        $subjectId = $testInfo['subject_id'];
    }
} else {
    $db_error_message = "Ошибка загрузки информации о тесте.";
    error_log("Error fetching test info: " . $conn->error);
}

if (!$testInfo) {
    echo "<div class='main-content'><p class='error-message'>Ошибка: Тест с ID " . $testId . " не найден.</p></div>";
    return;
}

// --- Проверка доступности теста (пройдены ли все уроки) ---
$allLessonsCompleted = false;
if ($subjectId) {
    // Считаем общее количество уроков в предмете
    $sql_total = "SELECT COUNT(*) as total FROM lessons WHERE subject_id = ?";
    $stmt_total = $conn->prepare($sql_total);
    $totalLessons = 0;
    if ($stmt_total) {
        $stmt_total->bind_param("i", $subjectId);
        $stmt_total->execute();
        $result_total = $stmt_total->get_result();
        $totalLessons = $result_total->fetch_assoc()['total'] ?? 0;
        $stmt_total->close();
    }

    // Считаем количество пройденных уроков пользователем в предмете
    $sql_completed = "SELECT COUNT(cl.lesson_id) as completed
                      FROM completed_lessons cl
                      JOIN lessons l ON cl.lesson_id = l.lesson_id
                      WHERE cl.user_id = ? AND l.subject_id = ?";
    $stmt_completed = $conn->prepare($sql_completed);
    $completedLessons = 0;
    if ($stmt_completed) {
        $stmt_completed->bind_param("ii", $userId, $subjectId);
        $stmt_completed->execute();
        $result_completed = $stmt_completed->get_result();
        $completedLessons = $result_completed->fetch_assoc()['completed'] ?? 0;
        $stmt_completed->close();
    }

    if ($totalLessons > 0 && $completedLessons >= $totalLessons) {
        $allLessonsCompleted = true;
    }
}

// Если тест недоступен - выводим сообщение и выходим
if (!$allLessonsCompleted) {
     echo "<div class='main-content test-page-content'>"; // Добавляем класс для стилей
     echo "<h1>".htmlspecialchars($testInfo['title'])."</h1>";
     echo "<p class='test-locked-message'>"; // Используем тот же стиль, что и в lessons.php
     echo "<img src='images/lock.png' alt='🔒'> ";
     echo "Доступ к тесту откроется после прохождения всех уроков по предмету \"".htmlspecialchars($testInfo['subject_name'])."\".";
     echo "</p>";
     echo "<div class='navigation-buttons'><a href='index.php?content=lessons.php&subject=".htmlspecialchars($testInfo['subject_code'])."' class='nav-button nav-button--back'>Назад к урокам</a></div>";
     echo "</div>";
     return; // Прерываем выполнение
}


// --- Загрузка вопросов и ответов для доступного теста ---
$questions = [];
$sql_questions = "SELECT question_id, question_text, question_order
                  FROM questions
                  WHERE test_id = ?
                  ORDER BY question_order ASC, question_id ASC";
$stmt_questions = $conn->prepare($sql_questions);



// Не закрываем $conn здесь
?>
<!-- Подключаем стили, необходимые для этой страницы -->
<link rel="stylesheet" href="css/lessons.css">

<!-- Начало HTML для test.php -->
<div class="test-page-content"> <!-- Обертка для стилей -->
     <nav class="breadcrumbs"> <!-- Хлебные крошки -->
         <a href="index.php?content=zadaniya.php">Предметы</a> /
         <a href="index.php?content=lessons.php&subject=<?= htmlspecialchars($testInfo['subject_code']); ?>"><?= htmlspecialchars($testInfo['subject_name']); ?></a> /
         <span><?= htmlspecialchars($testInfo['title']); ?></span>
    </nav>

    <h1><?= htmlspecialchars($testInfo['title']); ?></h1>
    <?php if ($testInfo['description']): ?>
        <p class="test-description"><?= htmlspecialchars($testInfo['description']); ?></p>
    <?php endif; ?>

    <?php if (!empty($db_error_message)): ?>
        <p class="error-message"><?= htmlspecialchars($db_error_message); ?></p>
    <?php elseif (empty($questions)): ?>
         <p>В этом тесте пока нет вопросов.</p>
    <?php else: ?>
        <!-- Форма теста -->
        <form id="testForm" class="test-form">
            <input type="hidden" name="test_id" value="<?= $testId; ?>"> <!-- Передаем ID теста -->

            <?php foreach ($questions as $index => $question): ?>
                <div class="test-question-block">
                    <p class="test-question__number">Вопрос <?= $index + 1; ?> из <?= count($questions); ?></p>
                    <p class="test-question__text"><?= htmlspecialchars($question['question_text']); ?></p>

                    <?php if (!empty($question['answers'])): ?>
                        <div class="test-answers">
                            <?php foreach ($question['answers'] as $answer): ?>
                                <label class="test-answer__label">
                                    <input type="radio"
                                           name="answers[<?= $question['question_id']; ?>]"
                                           value="<?= $answer['answer_id']; ?>"
                                           required> <!-- Делаем ответ обязательным -->
                                    <span class="test-answer__text"><?= htmlspecialchars($answer['answer_text']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p>Нет вариантов ответа.</p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <div class="test-submit-section">
                 <!-- Сообщение об ошибке отправки -->
                <div id="testSubmitError" class="error-message" style="display: none; margin-bottom: 15px;"></div>
                <button type="submit" id="submitTestBtn" class="test-submit-button">Завершить тест</button>
            </div>
        </form>

        <!-- Блок для отображения результатов -->
        <div id="testResultContainer" class="test-result-container" style="display: none;">
            <!-- Результаты будут загружены сюда через JavaScript -->
        </div>

    <?php endif; ?>

     <div class="navigation-buttons">
        <a href="index.php?content=lessons.php&subject=<?= htmlspecialchars($testInfo['subject_code']); ?>" class="nav-button nav-button--back">Назад к урокам</a>
    </div>

</div>
<!-- Конец HTML для test.php -->

<!-- JavaScript для отправки теста и отображения результатов -->
<script>
    const testForm = document.getElementById('testForm');
    const submitButton = document.getElementById('submitTestBtn');
    const resultContainer = document.getElementById('testResultContainer');
    const testSubmitErrorDiv = document.getElementById('testSubmitError');

    if (testForm && submitButton) {
        testForm.addEventListener('submit', function(event) {
            event.preventDefault(); // Отменяем стандартную отправку

            testSubmitErrorDiv.style.display = 'none'; // Скрываем старые ошибки
            submitButton.disabled = true;
            submitButton.textContent = 'Проверка...';

            const formData = new FormData(testForm);

            fetch('submit_test.php', { // Путь к обработчику
                method: 'POST',
                body: formData,
                headers: { 'Accept': 'application/json' }
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    // Успех! Показываем результаты
                    displayResults(data);
                    testForm.style.display = 'none'; // Скрываем форму
                } else {
                    // Показываем ошибку отправки
                    testSubmitErrorDiv.textContent = data.message || 'Не удалось отправить тест.';
                    testSubmitErrorDiv.style.display = 'block';
                    submitButton.disabled = false;
                    submitButton.textContent = 'Завершить тест';
                }
            })
            .catch(error => {
                console.error('Ошибка отправки теста:', error);
                testSubmitErrorDiv.textContent = 'Произошла сетевая ошибка. Попробуйте еще раз.';
                testSubmitErrorDiv.style.display = 'block';
                submitButton.disabled = false;
                submitButton.textContent = 'Завершить тест';
            });
        });
    }

    // Функция для отображения результатов
    function displayResults(data) {
        const score = data.score;
        const total = data.total_questions;
        const percentage = total > 0 ? Math.round((score / total) * 100) : 0;
        console.log('cert debug:', data.cert_debug);
        if (data.certificate_issued) {
            console.log('Certificate issued! id=' + data.certificate_id);
            showToast('🎉 Поздравляем! Сертификат успешно выдан. Вы сможете скачать его в личном кабинете.', 7000);
        }
        let resultHTML = `
            <h2>Результаты теста</h2>
            <p class="test-result__summary">
                Вы ответили правильно на <strong>${score}</strong> из <strong>${total}</strong> вопросов (${percentage}%).
            </p>
        `;

        // Добавляем сообщение в зависимости от результата
        if (percentage >= 80) {
             resultHTML += `<p class="test-result__feedback test-result__feedback--good">Отличный результат! Вы хорошо усвоили материал.</p>`;
        } else if (percentage >= 50) {
             resultHTML += `<p class="test-result__feedback test-result__feedback--medium">Неплохо, но есть темы, которые стоит повторить.</p>`;
        } else {
             resultHTML += `<p class="test-result__feedback test-result__feedback--bad">Рекомендуем вернуться к урокам и повторить материал перед следующей попыткой.</p>`;
        }

        // Опционально: можно добавить кнопку "Попробовать еще раз" или "Вернуться к урокам"
        // resultHTML += `<div class="navigation-buttons"><a href='...' class='nav-button'>...</a></div>`;

        resultContainer.innerHTML = resultHTML;
        resultContainer.style.display = 'block'; // Показываем блок результатов
        resultContainer.scrollIntoView({ behavior: 'smooth' }); // Прокручиваем к результатам
    }

    // ==== Toast notification helper (reused from lessons.php) ====
    function showToast(message, duration = 5000) {
        const container = document.getElementById('toast-container');
        if (!container) {
            console.error('#toast-container not found');
            alert(message);
            return;
        }

        const toast = document.createElement('div');
        toast.className = 'toast-notification';
        toast.textContent = message;

        container.prepend(toast);

        // Trigger CSS animation
        requestAnimationFrame(() => {
            toast.classList.add('show');
        });

        const hideTimeout = setTimeout(() => {
            toast.classList.remove('show');
        }, duration - 500);

        const removeTimeout = setTimeout(() => {
            toast.remove();
        }, duration);

        // Allow manual dismiss
        toast.addEventListener('click', () => {
            clearTimeout(hideTimeout);
            clearTimeout(removeTimeout);
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 400);
        });
    }

</script>

<div id="toast-container"></div>