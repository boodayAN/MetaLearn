<?php
// session_start(); // Сессия из index.php
require_once 'dbconnect.php';

// --- Получение данных ---
$reviews = [];
$db_error_message = '';
$isLoggedIn = isset($_SESSION['user_id']);

// Получаем отзывы (включая rating, display_name)
$sql = "SELECT r.rating, r.review_text, r.created_at, u.username, u.display_name, u.avatar
        FROM reviews r
        JOIN users u ON r.user_id = u.user_id
        ORDER BY r.created_at DESC";
$result = $conn->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Преобразуем рейтинг в целое число на всякий случай
        $row['rating'] = (int)$row['rating'];
        $reviews[] = $row;
    }
} else {
    $db_error_message = "Ошибка получения отзывов.";
    error_log("Review fetch error: " . $conn->error);
}

// Не закрываем $conn здесь
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>О нас - Моя Платформа</title>
    <!-- Подключаем ТОЛЬКО about.css, он содержит все нужное -->
    <link rel="stylesheet" href="css/about.css">
</head>
<body> <!-- body из index.php -->

    <!-- Основной контейнер страницы -->
    <div class="about-page-container">

        <div class="about-text-block">
            <h1>О нас</h1>
            <p> <strong>MetaLearn</strong> — это интуитивно понятная платформа для планирования и отслеживания обучения. Мы стремимся сделать процесс обучения максимально удобным и доступным для каждого пользователя. На нашем сайте вы можете находить и изучать интересующие вас предметы, делиться своими успехами с друзьями и получать поддержку в учебном процессе.</p>
            <p> С MetaLearn вы сможете легко организовать свое обучение, отслеживать достижения, находить единомышленников и вступать в группы по интересам. Наши инструменты помогут вам оставаться мотивированными и достигать поставленных целей. Присоединяйтесь к сообществу MetaLearn и откройте новые горизонты в обучении!</p>
        </div>

        <div class="contact-block">
            <h2>Контактные данные</h2>
            <p>Телефон: +7 (995) 135-03-35</p>
            <p>Ссылки:
                <a href="https://vk.com/artemanc" target="_blank" rel="noopener noreferrer">VK</a> |
                <a href="https://t.me/ddujop" target="_blank" rel="noopener noreferrer">Telegram</a>
            </p>
        </div>

        <div class="reviews-block">
            <h2>Отзывы</h2>

            <?php if ($isLoggedIn): ?>
                <div class="review-form-wrapper">
                    <form id="reviewForm" novalidate>
                        <div class="form-group">
                            <label for="rating">Ваша оценка:</label>
                            <select name="rating" id="rating" class="form-select" required>
                                <option value="" disabled selected>Выберите оценку (1-5)</option>
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <option value="<?= $i; ?>"><?= $i; ?> <?= str_repeat('★', $i) . str_repeat('☆', 5 - $i) ?></option>
                                <?php endfor; ?>
                            </select>
                            <div class="form-validation-error" data-for="rating"></div>
                        </div>
                        <div class="form-group">
                            <label for="reviewText">Поделитесь впечатлениями:</label>
                            <textarea name="reviewText" id="reviewText" class="form-textarea" required placeholder="Напишите ваш отзыв здесь..." minlength="10"></textarea>
                            <div class="form-validation-error" data-for="reviewText"></div>
                        </div>
                        <div id="formSubmitError" class="form-submit-error" style="display: none;"></div>
                        <button type="submit" class="form-button">Отправить отзыв</button>
                    </form>
                </div>
            <?php else: ?>
                <p class="login-prompt">
                    Пожалуйста, <a href="login.php">войдите</a> или <a href="register.php">зарегистрируйтесь</a>, чтобы оставить отзыв.
                </p>
            <?php endif; ?>

            <!-- Контейнер для сетки отзывов -->
            <div class="review-list-grid">
                <?php if (!empty($db_error_message)): ?>
                     <p class="error-message"><?php echo htmlspecialchars($db_error_message); ?></p>
                <?php elseif (count($reviews) > 0): ?>
                    <?php foreach ($reviews as $review): ?>
                        <div class="review-card"> <!-- Карточка для одного отзыва -->
                            <div class="review-bubble"> <!-- "Пузырь" с текстом -->
                                <p class="review-text"><?= nl2br(htmlspecialchars($review['review_text'])); ?></p>
                            </div>
                            <div class="review-author-info"> <!-- Блок автора -->
                                <img src="<?= htmlspecialchars($review['avatar'] ?? 'images/log.png'); ?>"
                                     alt="Аватар <?= htmlspecialchars($review['username']); ?>" class="review-avatar">
                                <div class="review-author-details">
                                    <span class="author-name"><?= htmlspecialchars($review['display_name'] ?? $review['username']); ?></span>
                                    <!-- === ДОБАВЛЕНО ОТОБРАЖЕНИЕ ЗВЕЗД === -->
                                    <div class="review-author-rating-stars" aria-label="Оценка: <?= $review['rating'] ?> из 5">
                                        <span class="visually-hidden">Оценка: <?= $review['rating'] ?> из 5.</span>
                                        <span aria-hidden="true">
                                            <?= str_repeat('★', $review['rating']); ?>
                                            <?= str_repeat('☆', 5 - $review['rating']); ?>
                                        </span>
                                    </div>
                                    <!-- ================================== -->
                                    <span class="author-title">Пользователь платформы</span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="no-reviews-message">Отзывов пока нет. Будьте первым!</p>
                <?php endif; ?>
            </div>
        </div>

    </div> <!-- Конец .about-page-container -->

    <script>
        // JavaScript для отправки формы (остается без изменений)
        const reviewForm = document.getElementById('reviewForm');
        const formSubmitErrorDiv = document.getElementById('formSubmitError');

        function clearValidationErrors(form) { form.querySelectorAll('.form-validation-error').forEach(el => el.textContent = '');}
        function showValidationError(fieldId, message) { const errorDiv = reviewForm.querySelector(`.form-validation-error[data-for="${fieldId}"]`); if (errorDiv) { errorDiv.textContent = message; errorDiv.style.color = '#721c24'; errorDiv.style.fontSize = '13px'; errorDiv.style.marginTop = '5px'; }}
        function validateForm(form) { clearValidationErrors(form); let isValid = true; const rating = form.querySelector('#rating'); const reviewText = form.querySelector('#reviewText'); if (!rating.value) { showValidationError('rating', 'Пожалуйста, выберите оценку.'); isValid = false; } if (!reviewText.value.trim()) { showValidationError('reviewText', 'Пожалуйста, напишите ваш отзыв.'); isValid = false; } else if (reviewText.value.trim().length < 10) { showValidationError('reviewText', 'Отзыв должен содержать не менее 10 символов.'); isValid = false; } return isValid; }

        if (reviewForm) {
             reviewForm.addEventListener('submit', function(event) {
                 event.preventDefault();
                 if (formSubmitErrorDiv) { formSubmitErrorDiv.style.display = 'none'; formSubmitErrorDiv.textContent = ''; }
                 clearValidationErrors(this);

                 if (!validateForm(this)) {
                     if (formSubmitErrorDiv) { formSubmitErrorDiv.textContent = 'Пожалуйста, исправьте ошибки в форме.'; formSubmitErrorDiv.style.display = 'block'; }
                     return;
                 }

                 const formData = new FormData(this);
                 const submitButton = this.querySelector('button[type="submit"]');
                 const originalButtonText = submitButton.textContent;
                 submitButton.disabled = true; submitButton.textContent = 'Отправка...';

                 fetch('submit_review.php', { method: 'POST', body: formData, headers: {'Accept': 'application/json'} })
                 .then(response => response.json().then(data => ({ ok: response.ok, status: response.status, data })))
                 .then(({ ok, status, data }) => {
                     if (ok && data.success) {
                         alert('Спасибо за ваш отзыв!'); location.reload();
                     } else {
                         const message = data?.message || `Ошибка сервера (${status}). Попробуйте позже.`;
                         if (formSubmitErrorDiv) { formSubmitErrorDiv.textContent = message; formSubmitErrorDiv.style.display = 'block'; }
                         else { alert('Ошибка: ' + message); }
                         console.error('Server Error:', data);
                         submitButton.disabled = false; submitButton.textContent = originalButtonText;
                     }
                 })
                 .catch(error => {
                     console.error('Fetch Error:', error);
                      if (formSubmitErrorDiv) { formSubmitErrorDiv.textContent = 'Сетевая ошибка. Проверьте подключение.'; formSubmitErrorDiv.style.display = 'block'; }
                      else { alert('Сетевая ошибка.'); }
                     submitButton.disabled = false; submitButton.textContent = originalButtonText;
                 });
             });
         }
    </script>

</body>
</html>