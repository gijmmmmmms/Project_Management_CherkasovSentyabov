<?php
require_once '../includes/config.php';
checkAuth();

$projectId = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM Projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    http_response_code(404);
    die('Проект не найден');
}

$currentUserId = $_SESSION['user_id'];
$isCreator = $project['created_by'] == $currentUserId;
$isPublic = $project['is_public'];

// Проверяем, является ли пользователь участником проекта
$stmt = $db->prepare("SELECT role_id FROM ProjectMembers WHERE project_id = ? AND user_id = ?");
$stmt->execute([$projectId, $currentUserId]);
$memberRole = $stmt->fetch(PDO::FETCH_ASSOC);
$isMember = $memberRole !== false;

// 1. ПРОВЕРКА ДОСТУПА К ПРОЕКТУ
if (!$isCreator && !$isMember && !$isPublic) {
    http_response_code(403);
    die('У вас нет прав для просмотра этого приватного проекта');
}

// 2. ОПРЕДЕЛЕНИЕ ПРАВ
$canViewTasks = true;
$canCreateTask = $isCreator || $isMember;
$canMoveTask = $isCreator || $isMember;
$canDeleteProject = $isCreator;
$canManageColumns = $isCreator; // Только создатель может управлять структурой доски

// Получаем колонки проекта
$stmt = $db->prepare("SELECT * FROM Columns WHERE project_id = ? ORDER BY position");
$stmt->execute([$projectId]);
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получаем задачи для каждой колонки
$tasks = [];
foreach ($columns as $column) {
    $stmt = $db->prepare("
        SELECT t.*, GROUP_CONCAT(u.first_name, ' ', u.last_name) as assignees
        FROM Tasks t
        LEFT JOIN TaskAssignees ta ON t.id = ta.task_id
        LEFT JOIN Users u ON ta.user_id = u.id
        WHERE t.column_id = ?
        GROUP BY t.id
    ");
    $stmt->execute([$column['id']]);
    $tasks[$column['id']] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Получаем всех участников проекта для модального окна создания задачи
if ($canCreateTask) {
    $stmt = $db->prepare("
        SELECT u.id, u.first_name, u.last_name, u.email
        FROM ProjectMembers pm
        JOIN Users u ON pm.user_id = u.id
        WHERE pm.project_id = ?
        ORDER BY u.last_name
    ");
    $stmt->execute([$projectId]);
    $projectMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($project['name']) ?> | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/kanban.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        /* ==================================== */
        /* СТИЛИ КАНБАН-ДОСКИ                   */
        /* ==================================== */
        
        .kanban-board {
            display: flex;
            flex-wrap: wrap; /* РАЗРЕШАЕМ ПЕРЕНОС НА НОВУЮ СТРОКУ */
            gap: 20px;
            /* overflow-x: auto; УБРАЛИ ГОРИЗОНТАЛЬНЫЙ СКРОЛЛ */
            padding-bottom: 20px;
            align-items: flex-start;
        }

        .kanban-column {
            background: #f4f5f7;
            border-radius: var(--radius-lg);
            padding: 15px;
            
            /* Настройки ширины для сетки */
            flex: 1 1 300px; /* Растягиваться, сжиматься, база 300px */
            min-width: 300px;
            max-width: 400px; /* Ограничиваем ширину, чтобы не растягивало слишком сильно */
            
            display: flex;
            flex-direction: column;
            box-shadow: var(--shadow-sm);
        }
        
        body { background-color: var(--background); }
        .kanban-column { background-color: var(--surface); }

        /* Заголовок колонки с кнопками действий */
        .column-header {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--text-primary);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .column-actions {
            display: flex;
            gap: 5px;
            opacity: 0;
            transition: opacity 0.2s;
        }

        .kanban-column:hover .column-actions {
            opacity: 1;
        }

        .icon-btn {
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-secondary);
            padding: 4px;
            font-size: 0.9rem;
            transition: color 0.2s;
        }

        .icon-btn:hover {
            color: var(--primary);
        }

        .icon-btn.delete:hover {
            color: var(--error);
        }

        .task-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            flex-grow: 1;
            min-height: 100px; 
            overflow-y: auto;
            max-height: 70vh;
            padding-bottom: 10px;
        }
        
        .kanban-task {
            background: white;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            padding: 12px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            cursor: grab;
            transition: all 0.2s ease;
            display: block;
            text-decoration: none;
            color: var(--text-primary);
            position: relative;
        }

        .kanban-task:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .kanban-task.dragging {
            opacity: 0.5;
            background: var(--surface-light);
            border: 1px dashed var(--text-secondary);
        }

        .kanban-task h3 {
            font-size: 0.95rem;
            font-weight: 600;
            margin: 0 0 8px 0;
            line-height: 1.4;
        }

        .task-description {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 10px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        .task-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.75rem;
            color: var(--text-secondary);
            border-top: 1px solid var(--border);
            padding-top: 8px;
            margin-top: 5px;
        }
        
        .task-meta span {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        /* Модальные окна */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.4);
            justify-content: center;
            align-items: center;
        }

        .modal-content {
            background-color: #fefefe;
            padding: 25px;
            border-radius: var(--radius-lg);
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }

        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }
        
        .assignees-container {
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            padding: 10px;
            max-height: 150px;
            overflow-y: auto;
            background: var(--surface);
        }
        
        .assignee-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 6px 0;
        }
        
        .assignee-item:not(:last-child) {
            border-bottom: 1px dashed var(--border);
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="project-header">
            <div class="project-info">
                <h1><?= htmlspecialchars($project['name']) ?></h1>
                <p class="project-description"><?= htmlspecialchars($project['description']) ?></p>
                <div class="project-meta">
                    <span class="badge <?= $isPublic ? 'badge-public' : 'badge-private' ?>">
                        <?= $isPublic ? 'Публичный' : 'Приватный' ?>
                    </span>
                    <?php if ($isCreator): ?>
                        <span class="badge badge-creator"><i class="fas fa-crown"></i> Создатель</span>
                    <?php elseif ($isMember): ?>
                         <span class="badge badge-member"><i class="fas fa-users"></i> Участник</span>
                    <?php else: ?>
                         <span class="badge badge-public-viewer"><i class="fas fa-eye"></i> Просмотр</span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="project-actions">
                <?php if ($canCreateTask): ?>
                    <button class="btn btn-primary" onclick="openNewTaskModal()">
                        <i class="fas fa-plus"></i> Новая задача
                    </button>
                <?php endif; ?>

                <?php if ($canManageColumns): ?>
                    <button class="btn btn-secondary" onclick="openAddColumnModal()">
                        <i class="fas fa-columns"></i> Добавить колонку
                    </button>
                <?php endif; ?>

                <?php if ($canDeleteProject): ?>
                    <a href="project-delete.php?id=<?= $projectId ?>" class="btn btn-outline" style="color: var(--error); border-color: var(--error);">
                        <i class="fas fa-trash"></i> Удалить проект
                    </a>
                    <a href="project-members.php?id=<?= $projectId ?>" class="btn btn-outline">
                        <i class="fas fa-user-plus"></i> Участники
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="kanban-board">
            <?php foreach ($columns as $column): ?>
                <div class="kanban-column" data-column-id="<?= $column['id'] ?>">
                    <div class="column-header">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <?= htmlspecialchars($column['name']) ?>
                            <span style="font-size: 0.8em; opacity: 0.6;"><?= count($tasks[$column['id']] ?? []) ?></span>
                        </div>
                        
                        <?php if ($canManageColumns): ?>
                            <div class="column-actions">
                                <button class="icon-btn" onclick="openEditColumnModal(<?= $column['id'] ?>, '<?= htmlspecialchars($column['name']) ?>')">
                                    <i class="fas fa-pencil-alt"></i>
                                </button>
                                <button class="icon-btn delete" onclick="deleteColumn(<?= $column['id'] ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="task-list">
                        <?php if (isset($tasks[$column['id']])): ?>
                            <?php foreach ($tasks[$column['id']] as $task): ?>
                                <a href="task-view.php?id=<?= $task['id'] ?>" class="kanban-task" draggable="<?= $canMoveTask ? 'true' : 'false' ?>" data-task-id="<?= $task['id'] ?>">
                                    <h3><?= htmlspecialchars($task['name']) ?></h3>
                                    <p class="task-description"><?= htmlspecialchars(mb_substr($task['description'], 0, 60)) ?><?= mb_strlen($task['description']) > 60 ? '...' : '' ?></p>
                                    <div class="task-meta">
                                        <?php if ($task['due_date']): ?>
                                            <span class="due-date">
                                                <i class="far fa-calendar-alt"></i> 
                                                <?= date('d.m', strtotime($task['due_date'])) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($task['assignees']): ?>
                                            <span class="assignees">
                                                <i class="fas fa-users"></i>
                                                <?php 
                                                    $assigneesList = explode(',', $task['assignees']);
                                                    echo count($assigneesList) > 1 ? count($assigneesList) . ' чел.' : htmlspecialchars(trim($assigneesList[0]));
                                                ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </main>

<!-- МОДАЛКИ: Создание задачи -->
<?php if ($canCreateTask): ?>
<div id="newTaskModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('newTaskModal')">&times;</span>
        <h2>Новая задача</h2>
        <form id="taskForm">
            <input type="hidden" name="project_id" value="<?= $projectId ?>">
            <div class="form-group">
                <label>Название задачи</label>
                <input type="text" name="name" required class="form-control">
            </div>
            <div class="form-group">
                <label>Описание</label>
                <textarea name="description" rows="3" class="form-control"></textarea>
            </div>
            <div class="form-group">
                <label>Колонка</label>
                <select name="column_id" required class="form-control">
                    <?php foreach ($columns as $column): ?>
                        <option value="<?= $column['id'] ?>"><?= htmlspecialchars($column['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Дата дедлайна</label>
                <input type="datetime-local" name="due_date" class="form-control">
            </div>
            <div class="form-group">
                <label>Ответственные</label>
                <?php if (!empty($projectMembers)): ?>
                    <div class="assignees-container">
                        <?php foreach ($projectMembers as $member): ?>
                            <div class="assignee-item">
                                <input type="checkbox" name="assignees[]" value="<?= $member['id'] ?>" id="assignee_<?= $member['id'] ?>">
                                <label for="assignee_<?= $member['id'] ?>" style="margin-left: 8px; cursor: pointer;">
                                    <?= htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color: var(--text-secondary); font-style: italic;">Нет участников</p>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%;">Создать задачу</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- МОДАЛКИ: Управление колонками (Только для создателя) -->
<?php if ($canManageColumns): ?>
    <!-- Добавить колонку -->
    <div id="addColumnModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addColumnModal')">&times;</span>
            <h2>Добавить колонку</h2>
            <form id="addColumnForm">
                <input type="hidden" name="project_id" value="<?= $projectId ?>">
                <div class="form-group">
                    <label>Название колонки</label>
                    <input type="text" name="name" required class="form-control" placeholder="Например: В тестировании">
                </div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Добавить</button>
            </form>
        </div>
    </div>

    <!-- Редактировать колонку -->
    <div id="editColumnModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editColumnModal')">&times;</span>
            <h2>Изменить колонку</h2>
            <form id="editColumnForm">
                <input type="hidden" name="id" id="editColumnId">
                <div class="form-group">
                    <label>Название колонки</label>
                    <input type="text" name="name" id="editColumnName" required class="form-control">
                </div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Сохранить</button>
            </form>
        </div>
    </div>
<?php endif; ?>
    
    <?php include '../includes/footer.php'; ?>
    
<script>
    const canMoveTask = <?= $canMoveTask ? 'true' : 'false' ?>;

    // --- УПРАВЛЕНИЕ МОДАЛКАМИ ---
    function openNewTaskModal() {
        document.getElementById('newTaskModal').style.display = 'flex';
    }
    
    function openAddColumnModal() {
        document.getElementById('addColumnModal').style.display = 'flex';
    }

    function openEditColumnModal(id, name) {
        document.getElementById('editColumnId').value = id;
        document.getElementById('editColumnName').value = name;
        document.getElementById('editColumnModal').style.display = 'flex';
    }

    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
    }

    // Закрытие по клику на фон
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
        }
    }

    // --- ЛОГИКА КОЛОНОК (API) ---

    // 1. Создание колонки
    document.getElementById('addColumnForm')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        const data = {
            project_id: this.project_id.value,
            name: this.name.value
        };

        try {
            const res = await fetch('../api/columns/create.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(data)
            });
            const result = await res.json();
            if(result.success) window.location.reload();
            else alert(result.message);
        } catch(e) { console.error(e); }
    });

    // 2. Редактирование колонки
    document.getElementById('editColumnForm')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        const data = {
            id: this.id.value,
            name: this.name.value
        };

        try {
            const res = await fetch('../api/columns/update.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(data)
            });
            const result = await res.json();
            if(result.success) window.location.reload();
            else alert(result.message);
        } catch(e) { console.error(e); }
    });

    // 3. Удаление колонки
    async function deleteColumn(id) {
        if(!confirm('Вы уверены? Задачи из этой колонки будут перемещены в колонку "Новые" (или первую доступную).')) return;

        try {
            const res = await fetch('../api/columns/delete.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({id: id})
            });
            const result = await res.json();
            if(result.success) window.location.reload();
            else alert('Ошибка: ' + result.message);
        } catch(e) { console.error(e); }
    }


    // --- СОЗДАНИЕ ЗАДАЧИ ---
    document.getElementById('taskForm')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const form = e.target;
        const formData = new FormData(form);
        const data = {};
        
        formData.forEach((value, key) => {
            if (key !== 'assignees[]') data[key] = value;
        });
        
        const checkboxes = form.querySelectorAll('input[name="assignees[]"]:checked');
        data['assignees'] = Array.from(checkboxes).map(cb => parseInt(cb.value));
        data['column_id'] = parseInt(data['column_id']);
        
        try {
            const response = await fetch('../api/tasks/create.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            });

            const result = await response.json();
            if (result.success) {
                closeModal('newTaskModal');
                window.location.reload(); 
            } else {
                alert('Ошибка: ' + result.message);
            }
        } catch (error) {
            console.error('Ошибка:', error);
        }
    });

    // --- DRAG AND DROP ---
    let draggedTask = null;

    if (canMoveTask) {
        document.querySelectorAll('.kanban-task').forEach(task => {
            task.addEventListener('dragstart', function(e) {
                draggedTask = this;
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', this.dataset.taskId);
                setTimeout(() => this.classList.add('dragging'), 0);
            });

            task.addEventListener('dragend', function() {
                this.classList.remove('dragging');
                draggedTask = null;
            });
        });

        document.querySelectorAll('.kanban-column').forEach(column => {
            const taskList = column.querySelector('.task-list');

            taskList.addEventListener('dragover', function(e) {
                e.preventDefault(); 
                e.dataTransfer.dropEffect = 'move';
                
                const afterElement = getDragAfterElement(taskList, e.clientY);
                const draggable = document.querySelector('.dragging');
                
                if (draggable) {
                    if (afterElement == null) {
                        taskList.appendChild(draggable);
                    } else {
                        taskList.insertBefore(draggable, afterElement);
                    }
                }
            });

            taskList.addEventListener('drop', async function(e) {
                e.preventDefault();
                
                if (draggedTask) {
                    const taskId = draggedTask.dataset.taskId;
                    const newColumnId = column.dataset.columnId;

                    try {
                        const response = await fetch('../api/tasks/update.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                id: parseInt(taskId),
                                column_id: parseInt(newColumnId)
                            })
                        });
                        
                        const result = await response.json();
                        if (!result.success) {
                            alert('Ошибка перемещения: ' + result.message);
                            window.location.reload();
                        }
                    } catch (error) {
                        console.error('Network Error:', error);
                        window.location.reload();
                    }
                }
            });
        });
    }

    function getDragAfterElement(container, y) {
        const draggableElements = [...container.querySelectorAll('.kanban-task:not(.dragging)')];

        return draggableElements.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;
            if (offset < 0 && offset > closest.offset) {
                return { offset: offset, element: child };
            } else {
                return closest;
            }
        }, { offset: Number.NEGATIVE_INFINITY }).element;
    }
</script>
</body>
</html>