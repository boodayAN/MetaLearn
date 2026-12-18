<?php
// session_start(); // Сессия должна быть запущена в index.php
include 'dbconnect.php'; // Подключение к базе данных

$initial_state = [
    'friends' => [],
    'incoming_requests' => [],
    'sent_requests' => [],
    'all_users' => [],
    'current_user_id' => null
];

if (isset($_SESSION['user_id'])) {
$user_id = $_SESSION['user_id'];
    $initial_state['current_user_id'] = $user_id;

    // 1. Friends
    $stmt_f = $conn->prepare("SELECT u.user_id, u.username, u.display_name, u.avatar FROM friends f JOIN users u ON f.friend_id = u.user_id WHERE f.user_id = ?");
    $stmt_f->bind_param('i', $user_id); $stmt_f->execute();
    $initial_state['friends'] = $stmt_f->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_f->close();

    // 2. Incoming Requests
    $stmt_req_in = $conn->prepare("SELECT fr.id, u.user_id, u.username, u.display_name, u.avatar FROM friend_requests fr JOIN users u ON fr.from_user_id = u.user_id WHERE fr.to_user_id = ?");
    $stmt_req_in->bind_param('i', $user_id); $stmt_req_in->execute();
    $initial_state['incoming_requests'] = $stmt_req_in->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_req_in->close();

    // 3. Sent Requests
    $stmt_req_out = $conn->prepare("SELECT fr.id as request_id, u.user_id, u.username, u.display_name, u.avatar FROM friend_requests fr JOIN users u ON fr.to_user_id = u.user_id WHERE fr.from_user_id = ?");
    $stmt_req_out->bind_param('i', $user_id); $stmt_req_out->execute();
    $initial_state['sent_requests'] = $stmt_req_out->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_req_out->close();

    // 4. All other users
    $exclude_ids = [$user_id];
    foreach ($initial_state['friends'] as $f) { $exclude_ids[] = $f['user_id']; }
    foreach ($initial_state['incoming_requests'] as $r) { $exclude_ids[] = $r['user_id']; }
    foreach ($initial_state['sent_requests'] as $r) { $exclude_ids[] = $r['user_id']; }
    $exclude_ids = array_unique($exclude_ids);

    if (!empty($exclude_ids)) {
    $placeholders = implode(',', array_fill(0, count($exclude_ids), '?'));
        $types = str_repeat('i', count($exclude_ids));
        $stmt_all = $conn->prepare("SELECT user_id, username, display_name, avatar FROM users WHERE user_id NOT IN ($placeholders)");
    $stmt_all->bind_param($types, ...$exclude_ids);
    } else {
        $stmt_all = $conn->prepare("SELECT user_id, username, display_name, avatar FROM users");
}
    $stmt_all->execute();
    $initial_state['all_users'] = $stmt_all->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_all->close();
}
$conn->close();
?>

<link rel="stylesheet" href="css/friends.css">
<script src="https://cdn.jsdelivr.net/npm/vue@2.7.14/dist/vue.js"></script>

<div id="friends-app">
<div class="friends-page-wrapper">
        <div v-if="toast.message" :class="['message', toast.type]" role="alert">{{ toast.message }}</div>

        <div class="tabs-nav">
            <span :class="['tab-link', { active: activeTab === 'friends' }]" @click="activeTab = 'friends'">Мои друзья ({{ friends.length }})</span>
            <span :class="['tab-link', { active: activeTab === 'incoming' }]" @click="activeTab = 'incoming'">Входящие заявки ({{ incoming_requests.length }})</span>
            <span :class="['tab-link', { active: activeTab === 'sent' }]" @click="activeTab = 'sent'">Исходящие заявки ({{ sent_requests.length }})</span>
            <span :class="['tab-link', { active: activeTab === 'all_users' }]" @click="activeTab = 'all_users'">Найти друзей</span>
    </div>

        <!-- My Friends -->
        <div v-if="activeTab === 'friends'" class="tab-pane active">
            <h2>Мои друзья</h2>
            <p v-if="!friends.length" class="empty-list-message">У вас пока нет друзей.</p>
            <div v-else class="user-list">
                <div v-for="user in friends" :key="user.user_id" class="user-card">
                    <a :href="'index.php?content=profile.php&username=' + user.username" class="user-card__info-wrapper">
                        <img :src="user.avatar || 'images/log.png'" alt="Аватар" class="user-card__avatar">
                        <div class="user-card__info">
                            <div class="user-card__name">{{ user.display_name || user.username }}</div>
                            <div class="user-card__username">@{{ user.username }}</div>
                        </div>
                    </a>
                    <div class="user-card__actions">
                        <button @click.prevent="removeFriend(user)" :disabled="user.loading" class="btn-icon btn-icon--remove" title="Удалить из друзей">🗑️</button>
                    </div>
                </div>
            </div>
    </div>

        <!-- Incoming Requests -->
        <div v-if="activeTab === 'incoming'" class="tab-pane active">
            <h2>Входящие заявки</h2>
            <p v-if="!incoming_requests.length" class="empty-list-message">У вас нет входящих заявок.</p>
            <div v-else class="user-list">
                <div v-for="user in incoming_requests" :key="user.id" class="user-card">
                    <a :href="'index.php?content=profile.php&username=' + user.username" class="user-card__info-wrapper">
                        <img :src="user.avatar || 'images/log.png'" alt="Аватар" class="user-card__avatar">
                        <div class="user-card__info">
                            <div class="user-card__name">{{ user.display_name || user.username }}</div>
                            <div class="user-card__username">@{{ user.username }}</div>
                        </div>
                    </a>
                    <div class="user-card__actions">
                        <button @click.prevent="acceptRequest(user)" :disabled="user.loading" class="btn-icon btn-icon--accept" title="Принять">✔️</button>
                        <button @click.prevent="rejectRequest(user)" :disabled="user.loading" class="btn-icon btn-icon--reject" title="Отклонить">❌</button>
                    </div>
                </div>
            </div>
    </div>

        <!-- Sent Requests -->
        <div v-if="activeTab === 'sent'" class="tab-pane active">
            <h2>Исходящие заявки</h2>
            <p v-if="!sent_requests.length" class="empty-list-message">Вы не отправляли заявок.</p>
            <div v-else class="user-list">
                <div v-for="user in sent_requests" :key="user.request_id" class="user-card">
                     <a :href="'index.php?content=profile.php&username=' + user.username" class="user-card__info-wrapper">
                        <img :src="user.avatar || 'images/log.png'" alt="Аватар" class="user-card__avatar">
                        <div class="user-card__info">
                            <div class="user-card__name">{{ user.display_name || user.username }}</div>
                            <div class="user-card__username">@{{ user.username }}</div>
                        </div>
                    </a>
                    <div class="user-card__actions">
                        <button @click.prevent="cancelRequest(user)" :disabled="user.loading" class="btn-icon btn-icon--cancel" title="Отменить заявку">❌</button>
                    </div>
                </div>
            </div>
    </div>

        <!-- Find Friends -->
        <div v-if="activeTab === 'all_users'" class="tab-pane active">
            <h2>Найти друзей</h2>
            <input type="text" v-model="searchQuery" placeholder="Поиск по имени или @username..." id="userSearchInput">
             <p v-if="!filteredUsers.length && all_users.length > 0" class="empty-list-message">Пользователи не найдены.</p>
             <p v-else-if="!all_users.length" class="empty-list-message">Нет других пользователей для добавления в друзья.</p>
            <div v-else class="user-list">
                <div v-for="user in filteredUsers" :key="user.user_id" class="user-card">
                    <a :href="'index.php?content=profile.php&username=' + user.username" class="user-card__info-wrapper">
                        <img :src="user.avatar || 'images/log.png'" alt="Аватар" class="user-card__avatar">
                        <div class="user-card__info">
                            <div class="user-card__name">{{ user.display_name || user.username }}</div>
                            <div class="user-card__username">@{{ user.username }}</div>
                        </div>
                    </a>
                    <div class="user-card__actions">
                        <button @click.prevent="sendRequest(user)" :disabled="user.loading" class="btn-icon btn-icon--add" title="Добавить в друзья">➕</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
new Vue({
    el: '#friends-app',
    data: {
        friends: [],
        incoming_requests: [],
        sent_requests: [],
        all_users: [],
        activeTab: 'friends',
        searchQuery: '',
        toast: { message: '', type: 'success' }
    },
    computed: {
        filteredUsers() {
            if (!this.searchQuery) {
                return this.all_users;
            }
            const term = this.searchQuery.toLowerCase();
            return this.all_users.filter(user => {
                const displayName = (user.display_name || '').toLowerCase();
                const username = (user.username || '').toLowerCase();
                return displayName.includes(term) || username.includes(term);
            });
        }
    },
    methods: {
        showToast(message, type = 'success') {
            this.toast.message = message;
            this.toast.type = type;
            setTimeout(() => { this.toast.message = ''; }, 4000);
        },
        handleApiRequest(action, params, item) {
            this.$set(item, 'loading', true);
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
                return data; // Return data for further processing
            })
            .catch(err => {
                this.showToast(err.message, 'error');
            })
            .finally(() => {
                this.$set(item, 'loading', false);
            });
        },
        sendRequest(user) {
            this.handleApiRequest('send_request', { to_user_id: user.user_id }, user)
            .then(data => {
                if (data && data.success) {
                    // Remove from all_users and add to sent_requests
                    this.all_users = this.all_users.filter(u => u.user_id !== user.user_id);
                    user.request_id = data.request_id; // Add request_id for cancellation
                    this.sent_requests.push(user);
                }
            });
        },
        acceptRequest(user) {
            this.handleApiRequest('accept_request', { request_id: user.id }, user)
            .then(data => {
                if (data && data.success) {
                    // Remove from incoming and add to friends
                    this.incoming_requests = this.incoming_requests.filter(u => u.id !== user.id);
                    this.friends.push(data.new_friend);
                }
            });
        },
        rejectRequest(user) {
            this.handleApiRequest('reject_request', { request_id: user.id }, user)
            .then(data => {
                if (data && data.success) {
                    // Just remove from incoming
                    this.incoming_requests = this.incoming_requests.filter(u => u.id !== user.id);
                }
            });
        },
        cancelRequest(user) {
            this.handleApiRequest('cancel_request', { request_id: user.request_id }, user)
            .then(data => {
                if (data && data.success) {
                    // Remove from sent and add back to all_users
                    this.sent_requests = this.sent_requests.filter(u => u.request_id !== user.request_id);
                    this.all_users.push(user);
                }
            });
        },
        removeFriend(user) {
            if (!confirm('Вы уверены, что хотите удалить этого друга?')) return;
            this.handleApiRequest('remove_friend', { friend_id: user.user_id }, user)
            .then(data => {
                if (data && data.success) {
                    // Remove from friends and add back to all_users
                    this.friends = this.friends.filter(u => u.user_id !== user.user_id);
                    this.all_users.push(data.removed_friend);
                }
            });
        }
    },
    created() {
        const initialState = <?php echo json_encode($initial_state, JSON_UNESCAPED_UNICODE); ?>;
        this.friends = initialState.friends || [];
        this.incoming_requests = initialState.incoming_requests || [];
        this.sent_requests = initialState.sent_requests || [];
        this.all_users = initialState.all_users || [];
         }
    });
</script>