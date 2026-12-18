<?php
session_start(); // Нужна сессия для user_id, если поиск будет персонализированным (пока нет)
require_once 'dbconnect.php';

header('Content-Type: application/json'); // Отправляем JSON

$response = []; // Упрощаем, будем возвращать либо массив уроков, либо объект с ошибкой
$query = isset($_POST['query']) ? trim($_POST['query']) : ''; // ИЗМЕНЕНО: $_POST вместо $_GET

// --- Валидация запроса ---
if (mb_strlen($query, 'UTF-8') < 2) { // Снизил до 2 символов для удобства
    // Не отправляем ошибку, просто пустой результат, чтобы не раздражать пользователя
    echo json_encode([]);
    exit;
}

// --- Поиск в базе данных ---
// Ищем по названию урока, присоединяем предмет для вывода названия
$sql = "SELECT
            l.lesson_id,
            l.title,
            s.name as subject_name,
            s.subject_code
        FROM lessons l
        JOIN subjects s ON l.subject_id = s.subject_id
        WHERE l.title LIKE ? -- Ищем вхождение строки в названии урока
        ORDER BY l.title
        LIMIT 10"; // Ограничиваем количество результатов

$stmt = $conn->prepare($sql);

if ($stmt) {
    $searchTerm = "%{$query}%";
    $stmt->bind_param("s", $searchTerm);

    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $lessonsFound = [];
        while ($row = $result->fetch_assoc()) {
             // Данные для JSON не нужно экранировать через htmlspecialchars,
             // это делается при выводе в HTML.
             $lessonsFound[] = [
                 'lesson_id' => $row['lesson_id'],
                 'title' => $row['title'], // Отправляем как есть
                 'subject_name' => $row['subject_name'],
                 'subject_code' => $row['subject_code']
             ];
        }
        // Успешный ответ - это просто массив данных (или пустой массив)
        echo json_encode($lessonsFound);

    } else {
        error_log("Search lessons execute error: " . $stmt->error);
        // В случае ошибки отправляем JSON с полем error
        http_response_code(500); // Устанавливаем код ошибки
        echo json_encode(['error' => 'Ошибка выполнения поиска на сервере.']);
    }
    $stmt->close();
} else {
    error_log("Search lessons prepare error: " . $conn->error);
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка подготовки запроса на сервере.']);
}

$conn->close();
?>