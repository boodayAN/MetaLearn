<?php
// session_start(); // Сессия должна быть запущена в index.php
include 'dbconnect.php'; // Подключение к базе данных
require_once 'certificate_utils.php';
ensureCertificateTableExists($conn);

// Проверка авторизации (лучше делать в index.php)
if (!isset($_SESSION['user_id'])) {
    // Можно показать сообщение или сделать редирект из index.php
    echo "<p>Пожалуйста, войдите в систему.</p>";
    exit(); // Прерываем, если проверка здесь
}

$user_id = $_SESSION['user_id'];
$user = null;
$subjects = [];
$achievements = [];
$error = '';
$success = '';

// Получение информации о пользователе
$query_user = "SELECT user_id, username, display_name AS dname, surname, email, avatar, is_admin FROM users WHERE user_id = ?";
$stmt_user = $conn->prepare($query_user);
if ($stmt_user) {
    $stmt_user->bind_param("i", $user_id);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    $user = $result_user->fetch_assoc();
    $stmt_user->close();
} else {
    $error = "Ошибка загрузки данных пользователя.";
    error_log("Profile fetch error (user): " . $conn->error);
}

// Если пользователь не найден (маловероятно, но возможно)
if (!$user) {
     echo "<p>Ошибка: Пользователь не найден.</p>";
     // Возможно, стоит разлогинить пользователя session_destroy();
     exit();
}


// Получение НАЗВАНИЙ предметов, в которых пользователь прошел хотя бы один урок
$subjects = []; // Очищаем массив на всякий случай
$subjects_query = "SELECT DISTINCT s.name -- Выбираем имя предмета
                   FROM completed_lessons cl
                   JOIN lessons l ON cl.lesson_id = l.lesson_id -- Связываем пройденные уроки с уроками
                   JOIN subjects s ON l.subject_id = s.subject_id -- Связываем уроки с предметами
                   WHERE cl.user_id = ? -- Фильтруем по ID пользователя
                   ORDER BY s.name ASC"; // Сортируем по имени предмета
$stmt_subjects = $conn->prepare($subjects_query);
if ($stmt_subjects) {
    $stmt_subjects->bind_param("i", $user_id);
    $stmt_subjects->execute();
    $subjects_result = $stmt_subjects->get_result();
    while ($row = $subjects_result->fetch_assoc()) {
        $subjects[] = $row['name']; // <-- Теперь получаем правильное имя предмета
    }
    $stmt_subjects->close();
} else {
     error_log("Profile fetch error (subjects - new query): " . $conn->error);
}


// Получение достижений пользователя
$achievements_query = "
    SELECT a.name, a.description, a.icon
    FROM user_achievements ua
    JOIN achievements a ON ua.achievement_id = a.id
    WHERE ua.user_id = ?
    ORDER BY ua.achieved_at DESC
    LIMIT 6"; // Ограничим количество для отображения, например 6
$stmt_achievements = $conn->prepare($achievements_query);
if ($stmt_achievements) {
    $stmt_achievements->bind_param("i", $user_id);
    $stmt_achievements->execute();
    $achievements_result = $stmt_achievements->get_result();
    while ($row = $achievements_result->fetch_assoc()) {
        $achievements[] = $row;
    }
    $stmt_achievements->close();
} else {
     error_log("Profile fetch error (achievements): " . $conn->error);
}


// Обработка загрузки аватарки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
    $target_dir = "uploads/avatars/";
    $max_file_size = 5 * 1024 * 1024; // Макс. размер 5MB
    $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];

    if (!file_exists($target_dir)) {
        if (!mkdir($target_dir, 0775, true)) { // Права 0775 более безопасны, чем 0777
             $error = "Ошибка: Не удалось создать директорию для загрузки.";
             error_log("Failed to create upload directory: " . $target_dir);
        }
    }

    if (empty($error)) {
        $imageFileType = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
        $file_size = $_FILES['avatar']['size'];
        $tmp_name = $_FILES['avatar']['tmp_name'];

        // Проверка типа файла
        if (!in_array($imageFileType, $allowed_types)) {
            $error = "Ошибка: Допускаются только JPG, JPEG, PNG, GIF файлы.";
        }
        // Проверка размера файла
        elseif ($file_size > $max_file_size) {
            $error = "Ошибка: Файл слишком большой (макс. 5MB).";
        }
        // Проверка, является ли файл изображением
        elseif (getimagesize($tmp_name) === false) {
             $error = "Ошибка: Файл не является изображением.";
        } else {
            // Создание уникального имени файла
            $new_filename = uniqid('avatar_', true) . '.' . $imageFileType;
            $target_file = $target_dir . $new_filename;

            if (move_uploaded_file($tmp_name, $target_file)) {
                // Удаляем старый аватар, если он не дефолтный
                $default_avatar = 'images/log.png'; // Ваш дефолтный аватар
                 if ($user['avatar'] && $user['avatar'] !== $default_avatar && file_exists($user['avatar'])) {
                     unlink($user['avatar']);
                 }

                // Обновляем путь в БД
                $update_avatar_query = "UPDATE users SET avatar = ? WHERE user_id = ?";
                $stmt_update_avatar = $conn->prepare($update_avatar_query);
                if ($stmt_update_avatar) {
                     $stmt_update_avatar->bind_param("si", $target_file, $user_id);
                     if ($stmt_update_avatar->execute()) {
                         $_SESSION['avatar'] = $target_file; // Обновляем аватар в сессии
                         // Перезагружаем страницу, чтобы увидеть изменения
                         header("Location: " . $_SERVER['REQUEST_URI']); // Перезагрузка текущей страницы
                         exit();
                     } else {
                         $error = "Ошибка обновления аватара в базе данных.";
                          error_log("Avatar DB update error: " . $stmt_update_avatar->error);
                     }
                     $stmt_update_avatar->close();
                } else {
                     $error = "Ошибка подготовки запроса к БД для обновления аватара.";
                     error_log("Avatar DB prepare error: " . $conn->error);
                }
            } else {
                $error = "Ошибка при загрузке файла на сервер.";
                 error_log("Failed to move uploaded file to: " . $target_file);
            }
        }
    }
} elseif (isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
    // Обработка других ошибок загрузки файла
     $upload_errors = [
        UPLOAD_ERR_INI_SIZE   => 'Размер файла превысил значение upload_max_filesize в php.ini.',
        UPLOAD_ERR_FORM_SIZE  => 'Размер файла превысил значение MAX_FILE_SIZE в HTML-форме.',
        UPLOAD_ERR_PARTIAL    => 'Файл был загружен только частично.',
        UPLOAD_ERR_NO_TMP_DIR => 'Отсутствует временная папка.',
        UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск.',
        UPLOAD_ERR_EXTENSION  => 'PHP-расширение остановило загрузку файла.',
    ];
    $error_code = $_FILES['avatar']['error'];
    $error = isset($upload_errors[$error_code]) ? $upload_errors[$error_code] : 'Неизвестная ошибка загрузки файла.';
    error_log("File upload error code: " . $error_code);
}


// Обработка изменения профиля
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_profile'])) {
    $new_username = isset($_POST['username']) ? trim($_POST['username']) : ''; // Был Логин
    $new_display_name = isset($_POST['display_name']) ? trim($_POST['display_name']) : ''; // Был Имя
    $new_surname = isset($_POST['surname']) ? trim($_POST['surname']) : '';
    $new_password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    $update_fields = [];
    $update_param_types = '';
    $update_param_values = [];

    // Проверка и добавление логина для обновления
    if (!empty($new_username)) {
         if ($new_username === $user['username']) {
            // Логин не изменился, ничего не делаем
         } else {
            // Проверка уникальности нового логина
            $check_username_query = "SELECT user_id FROM users WHERE username = ? AND user_id != ?";
            $stmt_check = $conn->prepare($check_username_query);
            if ($stmt_check) {
                $stmt_check->bind_param("si", $new_username, $user_id);
                $stmt_check->execute();
                $result_check = $stmt_check->get_result();
                if ($result_check->num_rows > 0) {
                    $error = "Этот логин ('" . htmlspecialchars($new_username) . "') уже занят.";
                } else {
                    $update_fields[] = "username = ?";
                    $update_param_types .= 's';
                    $update_param_values[] = $new_username;
                     $_SESSION['username'] = $new_username; // Обновляем сессию
                }
                $stmt_check->close();
            } else { $error = "Ошибка проверки логина."; }
         }
    }

     // Проверка и добавление отображаемого имени
     if (!empty($new_display_name) && $new_display_name !== $user['display_name']) {
          $update_fields[] = "display_name = ?";
          $update_param_types .= 's';
          $update_param_values[] = $new_display_name;
          $_SESSION['display_name'] = $new_display_name; // Обновляем сессию
     }

     // Проверка и добавление фамилии
     if (!empty($new_surname) && $new_surname !== $user['surname']) {
          $update_fields[] = "surname = ?";
          $update_param_types .= 's';
          $update_param_values[] = $new_surname;
     }

     // Проверка и добавление пароля
     if (!empty($new_password)) {
        if (strlen($new_password) < 6) {
             $error = "Новый пароль должен быть не менее 6 символов.";
        } elseif ($new_password !== $confirm_password) {
            $error = "Пароли не совпадают.";
        } else {
             // !!! Сохраняем пароль в открытом виде (НЕ РЕКОМЕНДУЕТСЯ) !!!
            $plain_password = $new_password;
            $update_fields[] = "password = ?";
            $update_param_types .= 's';
            $update_param_values[] = $plain_password;
        }
     }


    // Если нет ошибок и есть что обновлять
    if (empty($error) && !empty($update_fields)) {
        $update_query = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE user_id = ?";
        $update_param_types .= 'i'; // Добавляем тип для user_id
        $update_param_values[] = $user_id; // Добавляем user_id в конец

        $stmt_update = $conn->prepare($update_query);
        if ($stmt_update) {
            // Передаем параметры через ... (spread operator)
             $stmt_update->bind_param($update_param_types, ...$update_param_values);
             if ($stmt_update->execute()) {
                $success = "Профиль успешно обновлён!";
                // Перезагружаем данные пользователя после обновления
                 $stmt_user = $conn->prepare($query_user);
                 $stmt_user->bind_param("i", $user_id);
                 $stmt_user->execute();
                 $result_user = $stmt_user->get_result();
                 $user = $result_user->fetch_assoc(); // Обновляем $user
                 $stmt_user->close();

             } else {
                 $error = "Ошибка обновления профиля.";
                 error_log("Profile update DB error: " . $stmt_update->error);
             }
             $stmt_update->close();
        } else {
            $error = "Ошибка подготовки запроса обновления.";
             error_log("Profile update Prepare error: " . $conn->error);
        }
    } elseif (empty($error) && empty($update_fields) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_profile'])) {
         // Если нажали "Сохранить", но ничего не поменяли
         $error = "Вы не внесли никаких изменений.";
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный кабинет - <?= htmlspecialchars($user['display_name']) ?></title>
    <link rel="stylesheet" href="css/lk.css">
</head>
<body class="profile-page-body">

<div class="profile-wrapper">
    <h1>Личный кабинет</h1>

    <?php if (!empty($error)): ?>
        <p class="profile-message profile-message--error"><?= htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <?php if (!empty($success)): ?>
        <p class="profile-message profile-message--success"><?= htmlspecialchars($success); ?></p>
    <?php endif; ?>

    <!-- Блок 1: Фото и личная информация -->
    <section class="profile-card">
        <div class="profile-card__header">
            <div class="profile-avatar">
                <form method="POST" enctype="multipart/form-data" id="avatarForm">
                    <label for="avatarInput" title="Изменить аватар">
                        <img src="<?= htmlspecialchars($user['avatar'] ?? 'images/log.png'); ?>" alt="Аватар пользователя" class="profile-avatar__image">
                        <div class="profile-avatar__overlay">Изменить</div>
                    </label>
                    <input type="file" name="avatar" id="avatarInput" accept="image/png, image/jpeg, image/gif">
                </form>
                <p class="profile-avatar__caption">Нажмите на аватар, чтобы изменить</p>
            </div>
            <div class="profile-info">
                <div class="profile-info__item">
                    <strong>Имя:</strong>
                    <span><?= htmlspecialchars($user['display_name']); ?></span>
                </div>
                <div class="profile-info__item">
                    <strong>Фамилия:</strong>
                    <span><?= htmlspecialchars($user['surname']); ?></span>
                </div>
                <div class="profile-info__item">
                    <strong>Логин:</strong>
                    <span>@<?= htmlspecialchars($user['username']); ?></span>
                </div>
                <div class="profile-info__item">
                    <strong>Email:</strong>
                    <span><?= htmlspecialchars($user['email'] ?? 'Не указан'); ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Блок 2: Изучаемые предметы -->
    <section class="profile-card">
        <h2 class="profile-card__title">Предметы</h2>
        <div class="profile-card__content">
            <?php if (!empty($subjects)): ?>
                <div class="profile-tags">
                    <?php foreach ($subjects as $subject): ?>
                        <span class="profile-tag"><?= htmlspecialchars($subject); ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="profile-card__empty-text">Вы еще не изучали предметы.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- Блок 3: Достижения -->
    <section class="profile-card">
        <h2 class="profile-card__title">Мои последние достижения</h2>
        <div class="profile-card__content">
            <?php if (!empty($achievements)): ?>
                <div class="achievements-grid">
                    <?php foreach ($achievements as $achievement): ?>
                        <div class="achievement-item" title="<?= htmlspecialchars($achievement['name']); ?>: <?= htmlspecialchars($achievement['description']); ?>">
                            <img src="<?= htmlspecialchars($achievement['icon'] ?? 'images/default_achievement_icon.png'); ?>" alt="Иконка: <?= htmlspecialchars($achievement['name']); ?>">
                            <span><?= htmlspecialchars($achievement['name']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <a href="index.php?content=achievements.php" class="profile-card__view-all-link">Смотреть все достижения →</a>
            <?php else: ?>
                <p class="profile-card__empty-text">У вас пока нет достижений. Исследуйте курсы, чтобы получить их!</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ===== Секция сертификатов ===== -->
    <section class="profile-card">
        <h2 class="profile-card__title">Мои сертификаты</h2>
        <div class="profile-card__content">
        <?php
            $certs = [];
            $sqlCerts = "SELECT c.certificate_id, c.issued_at, s.name AS subject_name, IFNULL(s.image_path,'images/icon_site.png') AS subject_image
                         FROM certificates c
                         JOIN subjects s ON s.subject_id = c.subject_id
                         WHERE c.user_id = ?
                         ORDER BY c.issued_at DESC";
            $stmtCert = $conn->prepare($sqlCerts);
            if ($stmtCert) {
                $stmtCert->bind_param("i", $user_id);
                $stmtCert->execute();
                $resCert = $stmtCert->get_result();
                while ($row = $resCert->fetch_assoc()) {
                    $certs[] = $row;
                }
                $stmtCert->close();
            }

            if (empty($certs)) {
                echo "<p class='profile-card__empty-text'>Пока нет полученных сертификатов. Пройдите курсы на 100% и получите грамоту!</p>";
            } else {
                echo '<div class="certificates-grid">';
                foreach ($certs as $c) {
                    $date = date('d.m.Y', strtotime($c['issued_at']));
                    echo '<div class="cert-item">'
                        . '<a href="certificate.php?id=' . $c['certificate_id'] . '" target="_blank" class="cert-link">'
                        .    '<img src="' . htmlspecialchars($c['subject_image']) . '" alt="' . htmlspecialchars($c['subject_name']) . '" class="cert-thumb" />'
                        .    '<span class="cert-subject">' . htmlspecialchars($c['subject_name']) . '</span>'
                        .    '<span class="cert-date">' . $date . '</span>'
                        . '</a>'
                        . '</div>';
                }
                echo '</div>';
            }
        ?>
        </div>
    </section>

    <!-- Блок 4: Действия и форма редактирования -->
    <section class="profile-card">
        <div class="profile-actions">
            <?php if (!empty($user['is_admin']) && $user['is_admin'] == 1): ?>
                <a href="index.php?content=admin_panel.php" class="profile-button">Админ-панель</a>
            <?php endif; ?>
            <button class="profile-button" onclick="toggleEditForm()">Редактировать профиль</button>
            <a href="logout.php" class="profile-button profile-button--logout">Выйти из профиля</a>
        </div>

        <div class="edit-profile-form" id="editProfileForm">
            <h3 class="edit-profile-form__title">Изменение данных</h3>
            <form method="POST" action="">
                <div class="form-group">
                    <label for="edit_display_name">Новое имя:</label>
                    <input type="text" id="edit_display_name" name="display_name" placeholder="Оставьте пустым, если не меняете">
                </div>
                <div class="form-group">
                    <label for="edit_surname">Новая фамилия:</label>
                    <input type="text" id="edit_surname" name="surname" placeholder="Оставьте пустым, если не меняете">
                </div>
                <div class="form-group">
                    <label for="edit_username">Новый логин:</label>
                    <input type="text" id="edit_username" name="username" placeholder="Оставьте пустым, если не меняете">
                </div>
                <div class="form-group">
                    <label for="edit_password">Новый пароль:</label>
                    <input type="password" id="edit_password" name="password" placeholder="Оставьте пустым, если не меняете">
                    <small>Минимум 6 символов</small>
                </div>
                <div class="form-group">
                    <label for="edit_confirm_password">Подтвердите новый пароль:</label>
                    <input type="password" id="edit_confirm_password" name="confirm_password" placeholder="Повторите новый пароль">
                </div>
                <button type="submit" name="edit_profile" class="profile-button profile-button--primary">Сохранить изменения</button>
            </form>
        </div>
    </section>

</div>

<script>
    // Функция для показа/скрытия формы редактирования
    function toggleEditForm() {
        const form = document.getElementById('editProfileForm');
        form.classList.toggle('active'); // Добавляем/удаляем класс active
         // Прокрутка к форме, если она открывается (опционально)
        if (form.classList.contains('active')) {
             form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    // JavaScript для автоматической отправки формы при выборе файла аватара
    const avatarInput = document.getElementById('avatarInput');
    if (avatarInput) {
        avatarInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                 // Можно добавить проверку размера/типа файла на клиенте перед отправкой
                const file = this.files[0];
                const maxSize = 5 * 1024 * 1024; // 5MB
                const allowedTypes = ['image/png', 'image/jpeg', 'image/gif'];

                if (!allowedTypes.includes(file.type)) {
                    alert('Ошибка: Допускаются только JPG, PNG, GIF файлы.');
                    this.value = ''; // Сбрасываем выбор файла
                    return;
                }
                if (file.size > maxSize) {
                     alert('Ошибка: Файл слишком большой (макс. 5MB).');
                     this.value = ''; // Сбрасываем выбор файла
                     return;
                }

                // Если проверки пройдены, отправляем форму
                document.getElementById('avatarForm').submit();
            }
        });
    }
</script>

</body>
</html>