<?php
require_once '../includes/config.php';
checkAuth();

$taskId = $_GET['id'] ?? 0;

$stmt = $db->prepare("
    SELECT t.*, p.name as project_name, p.id as project_id, c.name as column_name
    FROM Tasks t
    LEFT JOIN Projects p ON t.project_id = p.id
    LEFT JOIN Columns c ON t.column_id = c.id
    WHERE t.id = ?
");
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    http_response_code(404);
    die('Задача не найдена');
}

$stmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name
    FROM TaskAssignees ta
    LEFT JOIN Users u ON ta.user_id = u.id
    WHERE ta.task_id = ?
");
$stmt->execute([$taskId]);
$assignees = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT st.*, c.name as status_name,
           GROUP_CONCAT(CONCAT(u.first_name, ' ', u.last_name) SEPARATOR ', ') as assignees
    FROM SubTasks st
    LEFT JOIN Columns c ON st.status = c.id
    LEFT JOIN SubTaskAssignees sta ON st.id = sta.subtask_id
    LEFT JOIN Users u ON sta.user_id = u.id
    WHERE st.task_id = ?
    GROUP BY st.id
    ORDER BY st.created_at DESC
");
$stmt->execute([$taskId]);
$subtasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($task['name']) ?> | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($_SESSION['success_message']) ?>
        </div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>
        <div class="page-header">
             <div>
        <a href="project-view.php?id=<?= $task['project_id'] ?>" class="btn btn-text">← Назад к проекту</a>
        <h1><?= htmlspecialchars($task['name']) ?></h1>
        <p>Проект: <?= htmlspecialchars($task['project_name']) ?> | Статус: <?= htmlspecialchars($task['column_name']) ?></p>
    </div>
    <div>
        <?php 
        $canEdit = $task['created_by'] == $_SESSION['user_id'];
        if (!$canEdit) {
            $stmt = $db->prepare("SELECT 1 FROM TaskAssignees WHERE task_id = ? AND user_id = ?");
            $stmt->execute([$taskId, $_SESSION['user_id']]);
            $canEdit = $stmt->fetch() !== false;
        }
        ?>
        
        <?php if ($canEdit): ?>
            <a href="task-edit.php?id=<?= $taskId ?>" class="btn btn-primary">Редактировать</a>
        <?php endif; ?>
        
        <?php if ($task['created_by'] == $_SESSION['user_id']): ?>
            <a href="task-delete.php?id=<?= $taskId ?>" class="btn" style="background-color: var(--error); color: white;">Удалить</a>
        <?php endif; ?>
        
        <a href="subtask-create.php?task_id=<?= $taskId ?>" class="btn btn-outline">Добавить подзадачу</a>
    </div>
        </div>
        
        <div class="project-form">
            <div class="form-group">
                <label><strong>Описание:</strong></label>
                <p><?= $task['description'] ? htmlspecialchars($task['description']) : '<em>Описание отсутствует</em>' ?></p>
            </div>
            
            <?php if ($task['due_date']): ?>
            <div class="form-group">
                <label><strong>Дедлайн:</strong></label>
                <p><?= date('d.m.Y H:i', strtotime($task['due_date'])) ?></p>
            </div>
            <?php endif; ?>
            
            <div class="form-group">
                <label><strong>Ответственные:</strong></label>
                <?php if (!empty($assignees)): ?>
                    <ul>
                        <?php foreach ($assignees as $assignee): ?>
                            <li><?= htmlspecialchars($assignee['first_name'] . ' ' . $assignee['last_name']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p><em>Ответственные не назначены</em></p>
                <?php endif; ?>
            </div>
            
            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <label><strong>Подзадачи:</strong></label>
                    <a href="subtask-create.php?task_id=<?= $taskId ?>" class="btn btn-primary btn-sm">+ Добавить подзадачу</a>
                </div>
                
                <?php if (!empty($subtasks)): ?>
                    <div class="subtasks-list" style="display: grid; gap: 1rem;">
                        <?php foreach ($subtasks as $subtask): ?>
                            <div class="task-card" style="padding: 1rem; border: 1px solid var(--border); border-radius: var(--radius-md);">
                                <div style="display: flex; justify-content: between; align-items: start; margin-bottom: 0.5rem;">
                                    <h4 style="margin: 0; flex: 1;"><?= htmlspecialchars($subtask['name']) ?></h4>
                                    <div>
                                        <a href="subtask-edit.php?id=<?= $subtask['id'] ?>" class="btn btn-text btn-sm">Редактировать</a>
                                        <a href="subtask-delete.php?id=<?= $subtask['id'] ?>" class="btn btn-text btn-sm" style="color: var(--error);">Удалить</a>
                                    </div>
                                </div>
                                
                                <?php if ($subtask['description']): ?>
                                    <p style="margin-bottom: 0.5rem; color: var(--text-secondary);"><?= htmlspecialchars($subtask['description']) ?></p>
                                <?php endif; ?>
                                
                                <div style="display: flex; gap: 1rem; font-size: 0.875rem; color: var(--text-secondary);">
                                    <span><strong>Статус:</strong> <?= htmlspecialchars($subtask['status_name']) ?></span>
                                    <?php if ($subtask['due_date']): ?>
                                        <span><strong>До:</strong> <?= date('d.m.Y', strtotime($subtask['due_date'])) ?></span>
                                    <?php endif; ?>
                                    <?php if ($subtask['assignees']): ?>
                                        <span><strong>Ответственные:</strong> <?= htmlspecialchars($subtask['assignees']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p><em>Подзадачи отсутствуют</em></p>
                <?php endif; ?>
            </div>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>

</body>
</html>