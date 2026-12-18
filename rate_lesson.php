<?php
session_start();

// Устанавливаем заголовок ответа как JSON (ОБЯЗАТЕЛЬНО в самом начале)
header('Content-Type: application/json');

require_once 'dbconnect.php'; // Подключение к БД

// --- Начало проверок --- 

// 1. Проверка авторизации пользователя
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Доступ запрещен. Пожалуйста, войдите в систему.']);
    exit;
}
$userId = $_SESSION['user_id'];

// 2. Проверка метода запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный метод запроса. Ожидался POST.']);
    exit;
}

// 3. Получение и валидация входных данных
$lessonId = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);

if ($lessonId === false || $lessonId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный или отсутствующий ID урока.']);
    exit;
}

if ($rating === false || $rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверное значение рейтинга (должно быть целым числом от 1 до 5).']);
    exit;
}

// --- Конец проверок ---

$conn->begin_transaction(); // Начинаем транзакцию

$newAverageRating = 0;
$newRatingCount = 0;
$message = '';

try {
    // Шаг 1: Проверяем, существует ли такая оценка от этого пользователя
    $sql_check = "SELECT rating_id FROM lesson_ratings WHERE user_id = ? AND lesson_id = ? LIMIT 1";
    $stmt_check = $conn->prepare($sql_check);
    if (!$stmt_check) throw new Exception("DB Error (prepare check): " . $conn->error);
    $stmt_check->bind_param("ii", $userId, $lessonId);
    if (!$stmt_check->execute()) throw new Exception("DB Error (execute check): " . $stmt_check->error);
    $result_check = $stmt_check->get_result();
    $existing_rating_row = $result_check->fetch_assoc();
    $stmt_check->close();

    if ($existing_rating_row) {
        // Шаг 2а: Обновляем существующую оценку, используя updated_at
        $existing_rating_id = $existing_rating_row['rating_id'];
        $sql_update = "UPDATE lesson_ratings SET rating = ?, updated_at = NOW() WHERE rating_id = ?";
        $stmt_update = $conn->prepare($sql_update);
        if (!$stmt_update) throw new Exception("DB Error (prepare update): " . $conn->error);
        $stmt_update->bind_param("ii", $rating, $existing_rating_id);
        if (!$stmt_update->execute()) throw new Exception("DB Error (execute update): " . $stmt_update->error);
        $stmt_update->close();
        $message = 'Ваша оценка обновлена.';

    } else {
        // Шаг 2б: Вставляем новую оценку, используя created_at и updated_at
        $sql_insert = "INSERT INTO lesson_ratings (user_id, lesson_id, rating, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())";
        $stmt_insert = $conn->prepare($sql_insert);
        if (!$stmt_insert) throw new Exception("DB Error (prepare insert): " . $conn->error);
        $stmt_insert->bind_param("iii", $userId, $lessonId, $rating);
        if (!$stmt_insert->execute()) throw new Exception("DB Error (execute insert): " . $stmt_insert->error);
        $stmt_insert->close();
        $message = 'Спасибо за вашу оценку!';
    }

    // Шаг 3: Пересчитываем средний рейтинг и количество (без изменений)
    $sql_avg = "SELECT AVG(rating) as avg_r, COUNT(rating_id) as count_r FROM lesson_ratings WHERE lesson_id = ?";
    $stmt_avg = $conn->prepare($sql_avg);
    if (!$stmt_avg) throw new Exception("DB Error (prepare avg): " . $conn->error);
    $stmt_avg->bind_param("i", $lessonId);
    if (!$stmt_avg->execute()) throw new Exception("DB Error (execute avg): " . $stmt_avg->error);
    $result_avg = $stmt_avg->get_result();
    if ($row_avg = $result_avg->fetch_assoc()) {
        $newAverageRating = round($row_avg['avg_r'] ?? 0, 1);
        $newRatingCount = (int)($row_avg['count_r'] ?? 0);
    }
    $stmt_avg->close();

    // Шаг 4: Фиксируем транзакцию, если все прошло успешно
    $conn->commit();

    // Шаг 5: Отправляем успешный ответ клиенту
    echo json_encode([
        'success' => true,
        'message' => $message,
        'newAverageRating' => $newAverageRating,
        'newRatingCount' => $newRatingCount
    ]);

} catch (Exception $e) {
    // В случае любой ошибки на шагах 1-4
    $conn->rollback(); // Откатываем транзакцию

    // Логируем детальную ошибку для отладки (теперь с правильными колонками)
    error_log("Rate Lesson Error (correct cols): " . $e->getMessage() . " | UserID: $userId, LessonID: $lessonId, Rating: $rating");

    // Отправляем клиенту общее сообщение об ошибке
    echo json_encode([
        'success' => false,
        'message' => 'Произошла внутренняя ошибка сервера при сохранении оценки. Попробуйте позже.'
    ]);

} finally {
    // Закрытие соединения обычно не требуется
}

exit; // Убедимся, что после JSON ничего не выводится
?> 