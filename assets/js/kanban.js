// --- ГЛОБАЛЬНЫЕ ФУНКЦИИ УВЕДОМЛЕНИЙ (Остаются глобальными) ---
let notificationBox;

function createNotificationBox() {
    const box = document.createElement('div');
    box.id = 'notification-box';
    box.style.position = 'fixed';
    box.style.top = '20px';
    box.style.right = '20px';
    box.style.zIndex = '9999';
    box.style.maxWidth = '400px';
    box.style.padding = '12px 16px';
    box.style.borderRadius = '8px';
    box.style.color = '#fff';
    box.style.fontWeight = '500';
    box.style.fontSize = '14px';
    box.style.opacity = '0';
    box.style.transition = 'opacity 0.3s, transform 0.3s';
    box.style.transform = 'translateX(100px)';
    box.style.pointerEvents = 'none';
    document.body.appendChild(box);
    return box;
}

function showNotification(message, type = 'info') {
    let bgColor = '#007bff';
    switch (type) {
        case 'success': 
            bgColor = 'var(--success)'; 
            break;
        case 'error': 
            bgColor = 'var(--error)'; 
            break;
        case 'warning': 
            bgColor = 'var(--warning)'; 
            break;
        default: 
            bgColor = 'var(--primary)'; 
            break;
    }

    notificationBox.textContent = message;
    notificationBox.style.backgroundColor = bgColor;
    notificationBox.style.opacity = '1';
    notificationBox.style.transform = 'translateX(0)';
    
    setTimeout(() => {
        notificationBox.style.opacity = '0';
        notificationBox.style.transform = 'translateX(100px)';
    }, 3000);
}

function showSuccess(message) {
    showNotification(message, 'success');
}

function showError(message) {
    showNotification(message, 'error');
}

function showLoading(message) {
    hideLoading();
    
    const loading = document.createElement('div');
    loading.id = 'loading-overlay';
    loading.style.position = 'fixed';
    loading.style.top = '0';
    loading.style.left = '0';
    loading.style.width = '100%';
    loading.style.height = '100%';
    loading.style.backgroundColor = 'rgba(0,0,0,0.5)';
    loading.style.display = 'flex';
    loading.style.justifyContent = 'center';
    loading.style.alignItems = 'center';
    loading.style.zIndex = '9998';
    loading.style.backdropFilter = 'blur(2px)';
    
    loading.innerHTML = `
        <div style="background: white; padding: 20px; border-radius: 8px; display: flex; align-items: center; gap: 12px;">
            <div style="width: 20px; height: 20px; border: 2px solid #f3f3f3; border-top: 2px solid var(--primary); border-radius: 50%; animation: spin 1s linear infinite;"></div>
            <div style="color: var(--text-primary);">${message}</div>
        </div>
        <style>
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        </style>
    `;
    
    document.body.appendChild(loading);
}

function hideLoading() {
    const loading = document.getElementById('loading-overlay');
    if (loading) {
        loading.remove();
    }
}
// --- КОНЕЦ ГЛОБАЛЬНЫХ ФУНКЦИЙ ---

let draggedTask = null;

document.addEventListener('DOMContentLoaded', function () {
    // ПЕРЕНОС ИНИЦИАЛИЗАЦИИ ВНУТРЬ DOMContentLoaded
    const kanbanBoard = document.getElementById('kanbanBoard');
    const addTaskBtn = document.getElementById('addTaskBtn');
    const taskModal = document.getElementById('taskModal');
    const closeModalBtn = taskModal?.querySelector('.close');
    const taskForm = document.getElementById('taskForm');
    
    // ИНИЦИАЛИЗАЦИЯ notificationBox ПОСЛЕ ЗАГРУЗКИ BODY
    notificationBox = createNotificationBox();
    
    initDragAndDropTasks();

    function initDragAndDropTasks() {
        document.querySelectorAll('.task-card').forEach(task => {
            task.draggable = true;

            task.addEventListener('dragstart', function (e) {
                draggedTask = this;
                this.classList.add('dragging');
                e.dataTransfer.setData('text/plain', this.dataset.taskId);
            });

            task.addEventListener('dragend', function () {
                this.classList.remove('dragging');
                document.querySelectorAll('.column-tasks').forEach(col => {
                    col.style.backgroundColor = '';
                });
                draggedTask = null;
            });
        });
    }

    document.querySelectorAll('.column-tasks').forEach(column => {
        column.addEventListener('dragover', function (e) {
            e.preventDefault();
            this.style.backgroundColor = 'var(--primary-light)';
        });

        column.addEventListener('dragenter', function (e) {
            e.preventDefault();
        });

        column.addEventListener('dragleave', function () {
            this.style.backgroundColor = '';
        });

        column.addEventListener('drop', async function (e) {
            e.preventDefault();
            this.style.backgroundColor = '';
            
            if (!draggedTask) return;

            const originalColumnId = draggedTask.dataset.originalColumn;
            const targetColumn = this.closest('.kanban-column');
            const targetColumnId = targetColumn.dataset.columnId;

            if (!targetColumnId) {
                showError('Ошибка: неверные данные колонки');
                return;
            }

            if (!originalColumnId) {
                draggedTask.dataset.originalColumn = draggedTask.closest('.kanban-column')?.dataset.columnId;
            }

            showLoading('Перемещение задачи...');

            let success = false;
            let currentParent = draggedTask.parentNode;
            let targetParent = this;

            if (currentParent !== targetParent) {
                targetParent.appendChild(draggedTask);
            }
            
            try {
                const response = await fetch('../api/tasks/update.php', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ 
                        id: parseInt(draggedTask.dataset.taskId), 
                        column_id: parseInt(targetColumnId)
                    })
                });

                const result = await response.json();

                if (response.ok && result.success) {
                    success = true;
                    updateColumnCounts();
                    showSuccess('Задача перемещена');
                    initDragAndDropTasks();
                } else {
                    showError(result.message || 'Ошибка при перемещении задачи');
                }
            } catch (error) {
                console.error('Ошибка:', error);
                showError('Не удалось переместить задачу. Ошибка сети.');
            } finally {
                hideLoading();

                if (!success) {
                    const originalColumnTasks = document.querySelector(`.kanban-column[data-column-id="${originalColumnId}"] .column-tasks`);
                    if (originalColumnTasks && originalColumnTasks !== targetParent) {
                        originalColumnTasks.appendChild(draggedTask);
                    }
                }
            }
        });
    });

    document.addEventListener('dragstart', function(e) {
        if (e.target.classList.contains('task-card')) {
            const originalColumn = e.target.closest('.kanban-column');
            if (originalColumn) {
                e.target.dataset.originalColumn = originalColumn.dataset.columnId;
            }
        }
    });

    if (addTaskBtn && taskModal) {
        addTaskBtn.addEventListener('click', () => {
            taskModal.style.display = 'flex';
        });

        closeModalBtn.addEventListener('click', () => {
            taskModal.style.display = 'none';
            taskForm.reset();
        });

        window.addEventListener('click', function (e) {
            if (e.target === taskModal) {
                taskModal.style.display = 'none';
                taskForm.reset();
            }
        });
    }

    function updateColumnCounts() {
        document.querySelectorAll('.kanban-column').forEach(column => {
            const countEl = column.querySelector('.task-count');
            const tasks = column.querySelectorAll('.task-card');
            if (countEl) {
                countEl.textContent = tasks.length;
            }
        });
    }

    updateColumnCounts();
});