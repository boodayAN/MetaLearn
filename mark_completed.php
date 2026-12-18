<?php
session_start();
require_once 'dbconnect.php';

// Устанавливаем заголовок ответа
header('Content-Type: application/json');

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Вы не авторизованы.']);
    exit;
}

// Проверяем метод запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
     echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный метод запроса.']);
     exit;
}

$userId = $_SESSION['user_id'];
$lessonId = isset($_POST['lesson_id']) ? (int)$_POST['lesson_id'] : 0;

// Валидация ID урока
if ($lessonId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Ошибка: Неверный ID урока.']);
    exit;
}

// Проверяем, существует ли такой урок вообще (опционально, но полезно)
$sql_check_lesson = "SELECT subject_id FROM lessons WHERE lesson_id = ?";
$stmt_check_lesson = $conn->prepare($sql_check_lesson);
$lesson_exists = false;
if ($stmt_check_lesson) {
    $stmt_check_lesson->bind_param("i", $lessonId);
    $stmt_check_lesson->execute();
    $result_check_lesson = $stmt_check_lesson->get_result();
    if ($result_check_lesson->num_rows > 0) {
        $lesson_exists = true;
    }
    $stmt_check_lesson->close();
}
if (!$lesson_exists) {
     echo json_encode(['success' => false, 'message' => 'Ошибка: Урок не найден.']);
     exit;
}


// Проверяем, не был ли урок уже пройден этим пользователем
$sql_check = "SELECT completion_id FROM completed_lessons WHERE user_id = ? AND lesson_id = ?";
$stmt_check = $conn->prepare($sql_check);
$already_completed = false;
if ($stmt_check) {
    $stmt_check->bind_param("ii", $userId, $lessonId);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    if ($result_check->num_rows > 0) {
        $already_completed = true;
    }
    $stmt_check->close();
} else {
    error_log("Mark completed check prepare error: " . $conn->error);
    echo json_encode(['success' => false, 'message' => 'Ошибка проверки статуса урока.']);
    exit;
}


if ($already_completed) {
    echo json_encode(['success' => false, 'message' => 'Этот урок уже был отмечен как пройденный.']);
    exit;
}

// Добавляем запись о прохождении урока
$sql_insert = "INSERT INTO completed_lessons (user_id, lesson_id, completed_at) VALUES (?, ?, NOW())";
$stmt_insert = $conn->prepare($sql_insert);

if ($stmt_insert) {
    $stmt_insert->bind_param("ii", $userId, $lessonId);
    if ($stmt_insert->execute()) {
        // Успех!
        $stmt_insert->close(); // Закрываем этот statement перед вызовом функции

        // <<< --- ВОТ ЗДЕСЬ ВЫЗЫВАЕМ ПРОВЕРКУ ДОСТИЖЕНИЙ --- >>>
        require_once 'check_achievements.php'; // Подключаем файл с функцией
        checkAndGrantAchievements($userId, $conn); // Вызываем функцию, передавая ID и соединение
        // <<< --- КОНЕЦ ВЫЗОВА ПРОВЕРКИ ДОСТИЖЕНИЙ --- >>>

        echo json_encode(['success' => true]); // Отправляем успешный ответ

    } else {
        error_log("Mark completed insert execute error: " . $stmt_insert->error);
        echo json_encode(['success' => false, 'message' => 'Ошибка сохранения данных.']);
        $stmt_insert->close(); // Закрываем и при ошибке
    }
} else {
    error_log("Mark completed insert prepare error: " . $conn->error);
    echo json_encode(['success' => false, 'message' => 'Ошибка подготовки запроса.']);
}
$conn->close();
?>