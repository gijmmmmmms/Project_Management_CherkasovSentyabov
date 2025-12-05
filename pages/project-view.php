<?php
require_once '../includes/config.php';
checkAuth();

$projectId = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM Projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    die('Проект не найден');
}

$stmt = $db->prepare("
    SELECT 
        u.id, 
        u.first_name, 
        u.last_name, 
        u.email 
    FROM Users u
    INNER JOIN ProjectMembers pm ON u.id = pm.user_id
    WHERE pm.project_id = ?
    ORDER BY u.last_name, u.first_name
");
$stmt->execute([$projectId]);
$projectMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);


$stmt = $db->prepare("SELECT * FROM Columns WHERE project_id = ? ORDER BY position");
$stmt->execute([$projectId]);

$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($project['name']) ?> | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/project-view.css">
    <script src="../assets/js/kanban.js"></script>
    <style>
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
        }
        .modal-content {
            background-color: #fefefe;
            margin: 10% auto;
            padding: 20px;
            border: 1px solid #888;
            width: 80%;
            max-width: 500px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            position: relative;
        }
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .close:hover,
        .close:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }

        .assignee-list {
            border: 1px solid #ccc;
            border-radius: 6px;
            padding: 10px;
            max-height: 150px; 
            overflow-y: auto;
            background-color: #f9f9f9;
        }
        .assignee-item {
            display: flex;
            align-items: center;
            padding: 6px 0;
            cursor: pointer;
        }
        .assignee-item:not(:last-child) {
            border-bottom: 1px dotted #eee;
        }
        .assignee-item input[type="checkbox"] {
            margin-right: 12px;
            min-width: 16px; 
            min-height: 16px;
        }
        .assignee-name {
            font-weight: 500;
            font-size: 0.95em;
        }
        .assignee-name span {
            font-size: 0.8em;
        }
        
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="project-header">
            <div class="project-info">
                <h1><?= htmlspecialchars($project['name']) ?></h1>
                <p class="project-description"><?= htmlspecialchars($project['description']) ?></p>
            </div>
            <div class="project-actions">
                <button class="btn btn-primary" id="addTaskBtn">Добавить задачу</button>
                <a href="project-members.php?id=<?= $projectId ?>" class="btn btn-outline">Участники</a>
                <button class="btn btn-secondary" id="addColumnBtn">Добавить колонку</button>
                <?php if ($project['created_by'] == $_SESSION['user_id']): ?>
                    <a href="project-delete.php?id=<?= $projectId ?>" class="btn" style="background-color: var(--error); color: white; margin-left: 10px;">
                    Удалить проект
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="kanban-board" id="kanbanBoard">
            <?php foreach ($columns as $column): ?>
                <div class="kanban-column" data-column-id="<?= $column['id'] ?>">
                    <div class="column-header">
                        <h3><?= htmlspecialchars($column['name']) ?></h3>
                        <span class="task-count"><?= count($tasks[$column['id']] ?? []) ?></span>
                    </div>
                    
                    <div class="column-tasks">
                        <?php foreach ($tasks[$column['id']] as $task): ?>
                            <div class="task-card" data-task-id="<?= $task['id'] ?>">
                                <h4><?= htmlspecialchars($task['name']) ?></h4>
                                <?php if ($task['assignees']): ?>
                                    <div class="task-assignees">
                                        <span>Ответственные: <?= htmlspecialchars($task['assignees']) ?></span>
                                    </div>
                                <?php endif; ?>
                                <a href="task-view.php?id=<?= $task['id'] ?>" class="task-link">Подробнее</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
<div class="modal" id="taskModal">
    <div class="modal-content">
        <span class="close" id="closeTaskModal">&times;</span>
        <h2>Новая задача</h2>
        
        <form id="taskForm" method="POST">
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
                <label>Ответственные (Участники проекта)</label>
                
                <div class="assignee-list">
                    <?php if (empty($projectMembers)): ?>
                        <p style="color: gray; padding: 5px;">Нет участников в проекте.</p>
                    <?php else: ?>
                        <?php foreach ($projectMembers as $member): ?>
                            <?php 
                                $memberId = htmlspecialchars($member['id']); 
                                $fullName = htmlspecialchars($member['first_name'] . ' ' . $member['last_name']);
                            ?>
                            <label class="assignee-item" for="task_assignee_<?= $memberId ?>">
                                <input 
                                    type="checkbox" 
                                    name="assignees[]" 
                                    value="<?= $memberId ?>" 
                                    id="task_assignee_<?= $memberId ?>"
                                >
                                <span class="assignee-name">
                                    <?= $fullName ?>
                                    <span style="color: #777;">(<?= htmlspecialchars($member['email']) ?>)</span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>

                </div>
            </div>
            
            <button type="submit" class="btn btn-primary">Создать задачу</button>
        </form>
    </div>
</div>
    
    <?php include '../includes/footer.php'; ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('taskModal');
            const btn = document.getElementById('addTaskBtn');
            const span = document.getElementById('closeTaskModal'); 
            const taskForm = document.getElementById('taskForm');
            
            taskForm.addEventListener('submit', async function(event) {
                event.preventDefault(); 
                
                showLoading('Создание задачи...');

                const formData = new FormData(taskForm);
                const data = {};
                
                for (const [key, value] of formData.entries()) {
                    if (key === 'assignees[]') {
                        continue;
                    }
                    if (key === 'due_date' && value === '') {
                        data[key] = null;
                    } else {
                        data[key] = value;
                    }
                }
                
                const assigneesArray = formData.getAll('assignees[]');
                if (assigneesArray && assigneesArray.length > 0) {
                    data['assignees'] = assigneesArray;
                }


                let response;
                try {
                    response = await fetch('../api/tasks/create.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(data)
                    });
                    
                    if (!response.ok) {
                        const errorResult = await response.json().catch(() => ({
                            message: `Ошибка сервера (HTTP ${response.status}). Ответ не JSON.`
                        }));
                        showError(`Ошибка: ${errorResult.message}`);
                        console.error('API Error:', errorResult);
                        return;
                    }

                    const result = await response.json();

                    if (result.success) {
                        showSuccess('Задача успешно создана!'); 
                        modal.style.display = 'none';
                        setTimeout(() => {
                            window.location.reload(); 
                        }, 500);
                    } else {
                        showError('Ошибка: ' + result.message);
                        console.error('API Logic Error:', result);
                    }

                } catch (error) {
                    showError('Произошла сетевая ошибка при создании задачи.');
                    console.error('Fetch error:', error);
                } finally {
                    hideLoading();
                }
            });

            if (btn) {
                btn.onclick = function() {
                    taskForm.reset();
                    modal.style.display = 'block';
                }
            }

            if (span) {
                span.onclick = function() {
                    modal.style.display = 'none';
                }
            }

            window.onclick = function(event) {
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            }
        });
    </script>
</body>
</html>