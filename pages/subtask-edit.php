<?php
require_once '../includes/config.php';
checkAuth();

$subtaskId = $_GET['id'] ?? 0;
$errors = [];

$stmt = $db->prepare("
    SELECT st.*, t.id as parent_task_id, t.name as parent_task_name, t.created_by as task_creator, p.id as project_id, p.name as project_name
    FROM SubTasks st
    JOIN Tasks t ON st.task_id = t.id
    JOIN Projects p ON t.project_id = p.id
    WHERE st.id = ?
");
$stmt->execute([$subtaskId]);
$subtask = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$subtask) {
    die('Подзадача не найдена');
}

$canEdit = ($subtask['created_by'] == $_SESSION['user_id']) || ($subtask['task_creator'] == $_SESSION['user_id']);

if (!$canEdit) {
    $stmt = $db->prepare("SELECT 1 FROM SubTaskAssignees WHERE subtask_id = ? AND user_id = ?");
    $stmt->execute([$subtaskId, $_SESSION['user_id']]);
    $canEdit = $stmt->fetch() !== false;
}

if (!$canEdit) {
    die('У вас нет прав для редактирования этой подзадачи');
}

$stmt = $db->prepare("SELECT * FROM Columns WHERE project_id = ? ORDER BY position");
$stmt->execute([$subtask['project_id']]);
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT u.id 
    FROM SubTaskAssignees sta 
    JOIN Users u ON sta.user_id = u.id 
    WHERE sta.subtask_id = ?
");
$stmt->execute([$subtaskId]);
$currentAssignees = $stmt->fetchAll(PDO::FETCH_ASSOC);
$currentAssigneeIds = array_column($currentAssignees, 'id');

$stmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name, u.email 
    FROM Users u
    JOIN TaskAssignees ta ON u.id = ta.user_id
    WHERE ta.task_id = ?
    ORDER BY u.first_name, u.last_name
");
$stmt->execute([$subtask['parent_task_id']]);
$availableUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $statusId = $_POST['status'] ?? 0;
    $dueDate = $_POST['due_date'] ?? null;
    $assignees = $_POST['assignees'] ?? [];

    if (empty($name)) {
        $errors[] = 'Название подзадачи обязательно';
    }

    if (empty($statusId)) {
        $errors[] = 'Статус обязателен';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                UPDATE SubTasks 
                SET name = ?, description = ?, status = ?, due_date = ?
                WHERE id = ?
            ");
            $stmt->execute([$name, $description, $statusId, $dueDate ?: null, $subtaskId]);

            $stmt = $db->prepare("DELETE FROM SubTaskAssignees WHERE subtask_id = ?");
            $stmt->execute([$subtaskId]);

            foreach ($assignees as $userId) {
                $stmt = $db->prepare("
                    INSERT INTO SubTaskAssignees (subtask_id, user_id, assigned_at)
                    VALUES (?, ?, NOW())
                ");
                $stmt->execute([$subtaskId, intval($userId)]);
            }

            $db->commit();
            
            $_SESSION['success_message'] = 'Подзадача успешно обновлена';
            header("Location: task-view.php?id=" . $subtask['parent_task_id']);
            exit;

        } catch (PDOException $e) {
            $db->rollBack();
            $errors[] = 'Ошибка при обновлении подзадачи: ' . $e->getMessage();
        }
    }
} else {
    $name = $subtask['name'];
    $description = $subtask['description'];
    $statusId = $subtask['status'];
    $dueDate = $subtask['due_date'];
    $assignees = $currentAssigneeIds;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Редактировать подзадачу | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .assignee-list {
            border: 1px solid #ccc;
            border-radius: 6px;
            padding: 10px;
            max-height: 200px;
            overflow-y: auto;
            background-color: #f9f9f9;
        }
        .assignee-item {
            display: flex;
            align-items: center;
            padding: 8px 0;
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
        }
        .assignee-name span {
            font-size: 0.8em;
            color: #777;
            margin-left: 8px;
        }
        .no-users {
            color: var(--text-secondary);
            font-style: italic;
            text-align: center;
            padding: 1rem;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="task-view.php?id=<?= $subtask['parent_task_id'] ?>" class="btn btn-text">← Назад к задаче</a>
                <h1>Редактировать подзадачу</h1>
                <p>Родительская задача: <?= htmlspecialchars($subtask['parent_task_name']) ?></p>
            </div>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <div><?= htmlspecialchars($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="project-form">
            <form method="POST">
                <div class="form-group">
                    <label>Название подзадачи *</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($name) ?>" required class="form-control">
                </div>

                <div class="form-group">
                    <label>Описание</label>
                    <textarea name="description" rows="4" class="form-control"><?= htmlspecialchars($description) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Статус *</label>
                    <select name="status" required class="form-control">
                        <option value="">Выберите статус</option>
                        <?php foreach ($columns as $column): ?>
                            <option value="<?= $column['id'] ?>" <?= $statusId == $column['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($column['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Дедлайн</label>
                    <input type="datetime-local" name="due_date" 
                           value="<?= $dueDate ? date('Y-m-d\TH:i', strtotime($dueDate)) : '' ?>" 
                           class="form-control">
                </div>

                <div class="form-group">
                    <label>Ответственные (из участников основной задачи)</label>
                    <div class="assignee-list">
                        <?php if (empty($availableUsers)): ?>
                            <div class="no-users">
                                Нет доступных исполнителей.<br>
                                (Назначьте ответственных на основную задачу, чтобы они появились здесь)
                            </div>
                        <?php else: ?>
                            <?php foreach ($availableUsers as $user): ?>
                                <?php 
                                    $isAssigned = in_array($user['id'], $assignees);
                                    $userId = htmlspecialchars($user['id']);
                                    $fullName = htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
                                ?>
                                <label class="assignee-item" for="assignee_<?= $userId ?>">
                                    <input 
                                        type="checkbox" 
                                        name="assignees[]" 
                                        value="<?= $userId ?>" 
                                        id="assignee_<?= $userId ?>"
                                        <?= $isAssigned ? 'checked' : '' ?>
                                    >
                                    <span class="assignee-name">
                                        <?= $fullName ?>
                                        <span>(<?= htmlspecialchars($user['email']) ?>)</span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Сохранить изменения</button>
                    <a href="task-view.php?id=<?= $subtask['parent_task_id'] ?>" class="btn btn-outline">Отмена</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
    
    <script>
        document.querySelectorAll('.assignee-item').forEach(item => {
            item.addEventListener('click', function(e) {
                if (e.target.tagName !== 'INPUT') {
                    const checkbox = this.querySelector('input[type="checkbox"]');
                }
            });
        });
    </script>
</body>
</html>