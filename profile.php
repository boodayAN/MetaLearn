<?php
session_start(); // Сессия должна быть уже запущена в index.php
include 'dbconnect.php'; // Подключение к базе данных

// --- Получение данных пользователя для отображения ---
if (!isset($_GET['username'])) {
    // Если имя пользователя не передано, перенаправляем или показываем ошибку
    // header("Location: index.php?content=friends.php"); // Например, на страницу друзей
    echo "<p>Ошибка: Имя пользователя не указано.</p>";
    exit();
}

$username_to_view = $_GET['username'];
$profile_user = null; // Пользователь, чей профиль смотрим
$error_message = '';

// Получаем информацию о пользователе по username
$query_user = "SELECT user_id, username, display_name, email, avatar FROM users WHERE username = ?";
$stmt_user = $conn->prepare($query_user);

if ($stmt_user) {
    $stmt_user->bind_param('s', $username_to_view);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    $profile_user = $result_user->fetch_assoc();
    $stmt_user->close();
} else {
    $error_message = "Ошибка получения данных пользователя.";
    error_log("Profile view error (user prepare): " . $conn->error);
}

// Если пользователь не найден
if (!$profile_user) {
    echo "<p>Пользователь с именем '" . htmlspecialchars($username_to_view) . "' не найден.</p>";
    // Возможно, стоит сделать редирект или показать более красивую страницу 404
    exit();
}

$profile_user_id = $profile_user['user_id']; // ID просматриваемого пользователя
$current_user_id = $_SESSION['user_id'] ?? null; // ID текущего пользователя (кто смотрит)

// --- Определяем статус дружбы ---
$friend_status = 'not_logged_in'; // По умолчанию, если пользователь не вошел
$request_id_received = null; // ID входящей заявки от этого пользователя
$request_id_sent = null;     // ID исходящей заявки этому пользователю

if ($current_user_id) {
    if ($current_user_id == $profile_user_id) {
        $friend_status = 'self'; // Смотрим свой профиль
    } else {
        // 1. Проверяем, друзья ли они
        $query_friends = "SELECT user_id FROM friends WHERE user_id = ? AND friend_id = ?";
        $stmt_friends = $conn->prepare($query_friends);
        $stmt_friends->bind_param('ii', $current_user_id, $profile_user_id);
        $stmt_friends->execute();
        $result_friends = $stmt_friends->get_result();
        if ($result_friends->num_rows > 0) {
            $friend_status = 'friends';
        } else {
            // 2. Если не друзья, проверяем заявки
            $query_requests = "SELECT id, from_user_id, to_user_id FROM friend_requests WHERE (from_user_id = ? AND to_user_id = ?) OR (from_user_id = ? AND to_user_id = ?) AND status = 'pending'";
            $stmt_requests = $conn->prepare($query_requests);
            $stmt_requests->bind_param('iiii', $current_user_id, $profile_user_id, $profile_user_id, $current_user_id);
            $stmt_requests->execute();
            $result_requests = $stmt_requests->get_result();
            if ($request_row = $result_requests->fetch_assoc()) {
                if ($request_row['from_user_id'] == $current_user_id) {
                    $friend_status = 'request_sent'; // Заявка отправлена нами
                    $request_id_sent = $request_row['id'];
                } else {
                    $friend_status = 'request_received'; // Заявка получена от него
                    $request_id_received = $request_row['id'];
                }
            } else {
                $friend_status = 'not_friends'; // Не друзья и нет заявок
            }
            $stmt_requests->close();
        }
        $stmt_friends->close();
    }
}

// --- Собираем начальное состояние для Vue ---
$initial_vue_state = [
    'friend_status' => $friend_status,
    'profile_user_id' => $profile_user_id,
    'request_id_sent' => $request_id_sent,
    'request_id_received' => $request_id_received,
    'isLoading' => false
];

// --- Получение предметов и достижений просматриваемого пользователя ---
$subjects = []; // Инициализируем массив
$achievements = []; // Инициализируем массив

// Предметы (ИСПРАВЛЕННЫЙ ЗАПРОС)
$subjects_query = "SELECT DISTINCT s.name -- Выбираем имя предмета из таблицы subjects
                   FROM completed_lessons cl
                   JOIN lessons l ON cl.lesson_id = l.lesson_id -- Связываем с уроками
                   JOIN subjects s ON l.subject_id = s.subject_id -- Связываем с предметами
                   WHERE cl.user_id = ? -- Фильтруем по ID ПРОСМАТРИВАЕМОГО пользователя
                   ORDER BY s.name ASC"; // Сортируем по имени предмета
$stmt_subjects = $conn->prepare($subjects_query);
if ($stmt_subjects) {
    $stmt_subjects->bind_param('i', $profile_user_id); // <-- Используем ID пользователя, чей профиль смотрим
    $stmt_subjects->execute();
    $subjects_result = $stmt_subjects->get_result();
    while ($row = $subjects_result->fetch_assoc()) {
        $subjects[] = $row['name']; // <-- Теперь берем колонку 'name' из таблицы subjects
    }
    $stmt_subjects->close();
} else {
    error_log("Profile view error (subjects prepare - new query): " . $conn->error);
}

// Достижения (например, последние 6)
$achievements_query = "
    SELECT a.name, a.description, a.icon
    FROM user_achievements ua
    JOIN achievements a ON ua.achievement_id = a.id
    WHERE ua.user_id = ?
    ORDER BY ua.achieved_at DESC
    LIMIT 6";
$stmt_achievements = $conn->prepare($achievements_query);
if ($stmt_achievements) {
    $stmt_achievements->bind_param('i', $profile_user_id);
    $stmt_achievements->execute();
    $achievements_result = $stmt_achievements->get_result();
    while ($row = $achievements_result->fetch_assoc()) {
        $achievements[] = $row;
    }
    $stmt_achievements->close();
} else { error_log("Profile view error (achievements prepare): " . $conn->error); }

// Не закрываем $conn здесь, если он нужен дальше
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Профиль: <?= htmlspecialchars($profile_user['display_name']); ?></title>
    <link rel="stylesheet" href="css/profile.css">
    <script src="https://cdn.jsdelivr.net/npm/vue@2.7.14/dist/vue.js"></script>
    <!-- Встроенные стили -->
</head>
<body class="profile-view-page-body"> <!-- Класс для body -->

<div class="profile-view-wrapper">

    <?php if (!empty($error_message)): ?>
        <p class="action-message action-message--error"><?= htmlspecialchars($error_message); ?></p>
    <?php endif; ?>

    <!-- Заголовок и Основная информация -->
    <div class="profile-view-header">
        <img src="<?= htmlspecialchars($profile_user['avatar'] ?? 'images/log.png'); ?>" alt="Аватар <?= htmlspecialchars($profile_user['display_name']); ?>" class="profile-view-avatar">

        <div class="profile-view-main-info">
            <h1 class="profile-view-display-name"><?= htmlspecialchars($profile_user['display_name']); ?></h1>
            <p class="profile-view-username">@<?= htmlspecialchars($profile_user['username']); ?></p>
            <!-- Статус дружбы и кнопки действий -->
            <div id="friend-actions-app" class="profile-view-status-actions">
                <div v-if="toast.message" class="profile-toast-message" :class="toast.type">{{ toast.message }}</div>

                <template v-if="status !== 'not_logged_in' && status !== 'self'">
                    <span v-if="status === 'friends'" class="profile-view-friend-status profile-view-friend-status--friends">✔ Вы друзья</span>
                    <span v-if="status === 'request_sent'" class="profile-view-friend-status">⏳ Заявка отправлена</span>
                    <span v-if="status === 'request_received'" class="profile-view-friend-status">📩 Получена заявка</span>

                    <div class="profile-view-actions">
                        <button v-if="status === 'friends'" @click="removeFriend" :disabled="isLoading" class="profile-view-button profile-view-button--danger">Удалить из друзей</button>
                        <button v-if="status === 'request_sent'" @click="cancelRequest" :disabled="isLoading" class="profile-view-button profile-view-button--secondary">Отменить заявку</button>
                        
                        <template v-if="status === 'request_received'">
                            <button @click="acceptRequest" :disabled="isLoading" class="profile-view-button profile-view-button--accept">Принять</button>
                            <button @click="rejectRequest" :disabled="isLoading" class="profile-view-button profile-view-button--reject">Отклонить</button>
                        </template>

                        <button v-if="status === 'not_friends'" @click="sendRequest" :disabled="isLoading" class="profile-view-button profile-view-button--primary">Добавить в друзья</button>
                    </div>
                </template>
                
                <template v-else-if="status === 'self'">
                     <span class="profile-view-friend-status">Это ваш профиль</span>
                     <div class="profile-view-actions">
                         <a href="index.php?content=personal_account.php" class="profile-view-button profile-view-button--secondary">Редактировать</a>
                     </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Секция: Изучаемые предметы -->
    <section class="profile-view-section">
        <h2>Изучаемые предметы</h2>
        <?php if (!empty($subjects)): ?>
            <ul class="profile-view-subjects">
                <?php foreach ($subjects as $subject): ?>
                    <li class="profile-view-subject-tag"><?= htmlspecialchars($subject); ?></li>
                 <?php endforeach; ?>
            </ul>
         <?php else: ?>
            <p class="profile-view-empty-message"><?= ($friend_status === 'self' ? 'Вы пока не ' : 'Пользователь пока не '); ?> изучает предметы.</p>
         <?php endif; ?>
    </section>

    <!-- Секция: Достижения -->
    <section class="profile-view-section">
         <h2>Достижения</h2>
        <?php if (!empty($achievements)): ?>
            <div class="profile-view-achievements-grid">
                <?php foreach ($achievements as $achievement): ?>
                    <div class="profile-view-achievement-item">
                        <img src="<?= htmlspecialchars($achievement['icon'] ?? 'images/default_achievement_icon.png'); ?>"
                             alt="Иконка: <?= htmlspecialchars($achievement['name']); ?>"
                             title="<?= htmlspecialchars($achievement['name']); ?>: <?= htmlspecialchars($achievement['description']); ?>">
                        <span><?= htmlspecialchars($achievement['name']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
             <!-- Можно добавить ссылку на все достижения, если это свой профиль -->
             <?php // if ($friend_status === 'self'): ?>
             <!-- <a href="index.php?content=achievements.php" class="...">Смотреть все</a> -->
             <?php // endif; ?>
         <?php else: ?>
            <p class="profile-view-empty-message"><?= ($friend_status === 'self' ? 'У вас ' : 'У пользователя '); ?> пока нет достижений.</p>
         <?php endif; ?>
    </section>

</div> <!-- Конец .profile-view-wrapper -->
<script>
new Vue({
    el: '#friend-actions-app',
    data: {
        status: 'not_logged_in',
        profile_user_id: null,
        request_id_sent: null,
        request_id_received: null,
        isLoading: false,
        toast: { message: '', type: 'success' }
    },
    methods: {
        showToast(message, type = 'success') {
            this.toast.message = message;
            this.toast.type = type;
            setTimeout(() => { this.toast.message = ''; }, 3000);
        },
        handleApiRequest(action, params) {
            this.isLoading = true;
            const formData = new URLSearchParams();
            formData.append('action', action);
            for (const key in params) {
                formData.append(key, params[key]);
            }

            return fetch('friends_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (!data.success) {
                    throw new Error(data.error || 'Неизвестная ошибка сервера.');
                }
                this.showToast(data.message || 'Успешно!', 'success');
                return data;
            })
            .catch(err => {
                this.showToast(err.message, 'error');
            })
            .finally(() => {
                this.isLoading = false;
            });
        },
        sendRequest() {
            this.handleApiRequest('send_request', { to_user_id: this.profile_user_id })
                .then(data => {
                    if (data && data.success) {
                        this.status = 'request_sent';
                        this.request_id_sent = data.request_id;
                    }
                });
        },
        cancelRequest() {
            this.handleApiRequest('cancel_request', { request_id: this.request_id_sent })
                .then(data => {
                    if (data && data.success) {
                        this.status = 'not_friends';
                        this.request_id_sent = null;
                    }
                });
        },
        acceptRequest() {
            this.handleApiRequest('accept_request', { request_id: this.request_id_received })
                .then(data => {
                    if (data && data.success) {
                        this.status = 'friends';
                        this.request_id_received = null;
                    }
                });
        },
        rejectRequest() {
            this.handleApiRequest('reject_request', { request_id: this.request_id_received })
                 .then(data => {
                    if (data && data.success) {
                        this.status = 'not_friends';
                        this.request_id_received = null;
                    }
                });
        },
        removeFriend() {
            if (!confirm('Вы уверены, что хотите удалить этого друга?')) return;
            this.handleApiRequest('remove_friend', { friend_id: this.profile_user_id })
                 .then(data => {
                    if (data && data.success) {
                        this.status = 'not_friends';
                    }
                });
        }
    },
    created() {
        const initialState = <?php echo json_encode($initial_vue_state); ?>;
        this.status = initialState.friend_status;
        this.profile_user_id = initialState.profile_user_id;
        this.request_id_sent = initialState.request_id_sent;
        this.request_id_received = initialState.request_id_received;
        this.isLoading = initialState.isLoading;
    }
});
</script>
</body>
</html>