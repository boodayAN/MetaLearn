function showTab(tabId) {
    // Скрываем все вкладки
    document.querySelectorAll('.tab-content').forEach(tab => tab.style.display = 'none');
    
    // Убираем активный класс с кнопок
    document.querySelectorAll('.tab').forEach(btn => btn.classList.remove('active'));

    // Показываем выбранную вкладку
    document.getElementById(tabId).style.display = 'block';
    
    // Добавляем активный класс на кнопку
    event.target.classList.add('active'); 
}
