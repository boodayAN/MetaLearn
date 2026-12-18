<?php
// certificate_utils.php
// Набор вспомогательных функций для проверки, выдачи и работы с сертификатами (грамотами).
// Подключается там, где нужно проверить завершение курса или отобразить сертификат.
// Использует существующее подключение к MySQL через mysqli.

if (!function_exists('ensureCertificateTableExists')) {
    /**
     * Создаёт таблицу certificates при первом обращении, если она ещё не существует.
     *
     *  certificates
     *  -----------
     *  certificate_id    PK
     *  user_id           FK -> users.user_id
     *  subject_id        FK -> subjects.subject_id
     *  score             INT (максимальный балл, набранный при итоговом тесте)
     *  certificate_number VARCHAR(20) Уникальный публичный номер для отображения на грамоте
     *  issued_at         TIMESTAMP дата/время выдачи
     */
    function ensureCertificateTableExists(mysqli $conn): void
    {
        $createSql = "CREATE TABLE IF NOT EXISTS certificates (
                certificate_id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                subject_id INT NOT NULL,
                score INT NOT NULL DEFAULT 0,
                certificate_number VARCHAR(20) NOT NULL UNIQUE,
                issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_certificate_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
                CONSTRAINT fk_certificate_subject FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if (!$conn->query($createSql)) {
            // Логируем ошибку и пробуем создать упрощённый вариант без FK
            error_log("Failed to create certificates table (full). MySQL error: " . $conn->error);
            $fallback = "CREATE TABLE IF NOT EXISTS certificates (
                    certificate_id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    subject_id INT NOT NULL,
                    score INT NOT NULL DEFAULT 0,
                    certificate_number VARCHAR(20) NOT NULL UNIQUE,
                    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            if (!$conn->query($fallback)) {
                error_log("Fallback certificates table creation also failed: " . $conn->error);
            }
        }
    }
}

if (!function_exists('checkEligibleForCertificate')) {
    /**
     * Проверяем, выполняет ли пользователь условия получения грамоты по предмету.
     * Условия: 1) пройдены все уроки предмета, 2) набран максимальный балл в итоговом тесте.
     */
    function checkEligibleForCertificate(int $userId, int $subjectId, mysqli $conn): bool
    {
        // 1. Уже есть сертификат?
        $stmt = $conn->prepare("SELECT certificate_id FROM certificates WHERE user_id = ? AND subject_id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $userId, $subjectId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $stmt->close();
            return false; // Уже выдан
        }
        $stmt->close();

        // 2. Кол-во уроков по предмету
        $stmt = $conn->prepare("SELECT COUNT(*) FROM lessons WHERE subject_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param("i", $subjectId);
        $stmt->execute();
        $stmt->bind_result($totalLessons);
        $stmt->fetch();
        $stmt->close();
        if ($totalLessons == 0) return false;

        // 3. Пройденные уроки пользователем
        $stmt = $conn->prepare("SELECT COUNT(*) FROM completed_lessons cl JOIN lessons l ON l.lesson_id = cl.lesson_id WHERE cl.user_id = ? AND l.subject_id = ?");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $userId, $subjectId);
        $stmt->execute();
        $stmt->bind_result($completedLessons);
        $stmt->fetch();
        $stmt->close();
        if ($completedLessons < $totalLessons) return false;

        // 4. Итоговый тест: максимальный балл
        $stmt = $conn->prepare("SELECT uta.score, uta.total_questions FROM tests t LEFT JOIN user_test_attempts uta ON uta.test_id = t.test_id AND uta.user_id = ? WHERE t.subject_id = ? ORDER BY uta.score DESC LIMIT 1");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $userId, $subjectId);
        $stmt->execute();
        $stmt->bind_result($score, $totalQ);
        if (!$stmt->fetch()) {
            $stmt->close();
            return false; // Тест не пройден
        }
        $stmt->close();
        return ($score !== null && $totalQ !== null && $score == $totalQ);
    }
}

if (!function_exists('issueCertificate')) {
    /**
     * Создаём запись в certificates и возвращаем ID сертификата.
     */
    function issueCertificate(int $userId, int $subjectId, int $score, mysqli $conn): ?int
    {
        ensureCertificateTableExists($conn);

        // Генерируем уникальный номер: год + случайный 6-значный код
        $certNumber = date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $stmt = $conn->prepare("INSERT INTO certificates (user_id, subject_id, score, certificate_number) VALUES (?,?,?,?)");
        if (!$stmt) return null;
        $stmt->bind_param("iiis", $userId, $subjectId, $score, $certNumber);
        if ($stmt->execute()) {
            $newId = $stmt->insert_id;
            $stmt->close();
            return $newId;
        }
        $stmt->close();
        return null;
    }
}

if (!function_exists('checkEligibleForCertificateWithReason')) {
    /**
     * То же, что checkEligibleForCertificate, но возвращает массив [bool, string].
     */
    function checkEligibleForCertificateWithReason(int $userId, int $subjectId, mysqli $conn): array
    {
        // 1. Уже есть сертификат
        $stmt = $conn->prepare("SELECT certificate_id FROM certificates WHERE user_id = ? AND subject_id = ?");
        if (!$stmt) return [false, 'prepare_cert'];
        $stmt->bind_param("ii", $userId, $subjectId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) { $stmt->close(); return [false, 'already']; }
        $stmt->close();

        // 2. всего уроков
        $stmt = $conn->prepare("SELECT COUNT(*) FROM lessons WHERE subject_id = ?");
        if (!$stmt) return [false, 'prepare_lessons'];
        $stmt->bind_param("i", $subjectId);
        $stmt->execute();
        $stmt->bind_result($totalLessons);
        $stmt->fetch();
        $stmt->close();
        if ($totalLessons == 0) return [false, 'no_lessons'];

        // 3. completed
        $stmt = $conn->prepare("SELECT COUNT(*) FROM completed_lessons cl JOIN lessons l ON l.lesson_id = cl.lesson_id WHERE cl.user_id = ? AND l.subject_id = ?");
        if (!$stmt) return [false, 'prepare_completed'];
        $stmt->bind_param("ii", $userId, $subjectId);
        $stmt->execute();
        $stmt->bind_result($completedLessons);
        $stmt->fetch();
        $stmt->close();
        if ($completedLessons < $totalLessons) return [false, 'lessons_not_all'];

        // 4. тест
        $stmt = $conn->prepare("SELECT uta.score, uta.total_questions FROM tests t LEFT JOIN user_test_attempts uta ON uta.test_id = t.test_id AND uta.user_id = ? WHERE t.subject_id = ? ORDER BY uta.score DESC LIMIT 1");
        if (!$stmt) return [false, 'prepare_test'];
        $stmt->bind_param("ii", $userId, $subjectId);
        $stmt->execute();
        $stmt->bind_result($score, $totalQ);
        if (!$stmt->fetch()) { $stmt->close(); return [false, 'no_attempt']; }
        $stmt->close();
        if ($score === null || $totalQ === null) return [false, 'attempt_null'];
        if ($score != $totalQ) return [false, 'not_max_score'];
        return [true, 'ok'];
    }
}
?> 