<?php
session_start();
include 'dbconnect.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $rating = $_POST['rating'];
    $review_text = $_POST['reviewText'];

    // Подготавливаем запрос к базе данных
    $stmt = $conn->prepare("INSERT INTO reviews (user_id, rating, review_text) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $user_id, $rating, $review_text);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Не удалось сохранить отзыв.']);
    }

    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Пожалуйста, войдите в систему.']);
}

$conn->close();
?>
