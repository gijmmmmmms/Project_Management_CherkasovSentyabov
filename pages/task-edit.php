<?php
require_once '../includes/config.php';
checkAuth();

$taskId = $_GET['id'] ?? 0;
$errors = [];

$stmt = $db->prepare("
    SELECT t.*, p.id as project_id, p.name as project_name
    FROM Tasks t
    LEFT JOIN Projects p ON t.project_id = p.id
    WHERE t.id = ?
");
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die('Задача не найдена');
}

$canEdit = $task['created_by'] == $_SESSION['user_id'];
if (!$canEdit) {
    $stmt = $db->prepare("SELECT 1 FROM TaskAssignees WHERE task_id = ? AND user_id = ?");
    $stmt->execute([$taskId, $_SESSION['user_id']]);
    $canEdit = $stmt->fetch() !== false;
}

if (!$canEdit) {
    die('У вас нет прав для редактирования этой задачи');
}

$stmt = $db->prepare("SELECT * FROM Columns WHERE project_id = ? ORDER BY position");
$stmt->execute([$task['project_id']]);
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name 
    FROM TaskAssignees ta 
    LEFT JOIN Users u ON ta.user_id = u.id 
    WHERE ta.task_id = ?
");
$stmt->execute([$taskId]);
$currentAssignees = $stmt->fetchAll(PDO::FETCH_ASSOC);
$currentAssigneeIds = array_column($currentAssignees, 'id');

$stmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name, u.email 
    FROM Users u
    INNER JOIN ProjectMembers pm ON u.id = pm.user_id
    WHERE pm.project_id = ?
    ORDER BY u.first_name, u.last_name
");
$stmt->execute([$task['project_id']]);
$allUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $columnId = $_POST['column_id'] ?? 0;
    $dueDate = $_POST['due_date'] ?? null;
    $assignees = $_POST['assignees'] ?? [];

    if (empty($name)) {
        $errors[] = 'Название задачи обязательно';
    }

    if (empty($columnId)) {
        $errors[] = 'Статус обязателен';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                UPDATE Tasks 
                SET name = ?, description = ?, column_id = ?, due_date = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$name, $description, $columnId, $dueDate ?: null, $taskId]);

            $stmt = $db->prepare("DELETE FROM TaskAssignees WHERE task_id = ?");
            $stmt->execute([$taskId]);

            foreach ($assignees as $userId) {
                $stmt = $db->prepare("
                    INSERT INTO TaskAssignees (task_id, user_id, assigned_at)
                    VALUES (?, ?, NOW())
                ");
                $stmt->execute([$taskId, $userId]);
            }

            $db->commit();
            
            $_SESSION['success_message'] = 'Задача успешно обновлена';
            header("Location: task-view.php?id=$taskId");
            exit;

        } catch (PDOException $e) {
            $db->rollBack();
            $errors[] = 'Ошибка при обновлении задачи: ' . $e->getMessage();
        }
    }
} else {
    $name = $task['name'];
    $description = $task['description'];
    $columnId = $task['column_id'];
    $dueDate = $task['due_date'];
    $assignees = $currentAssigneeIds;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Редактировать задачу | TaskMaster</title>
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
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="task-view.php?id=<?= $taskId ?>" class="btn btn-text">← Назад к задаче</a>
                <h1>Редактировать задачу</h1>
                <p>Проект: <?= htmlspecialchars($task['project_name']) ?></p>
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
                    <label>Название задачи *</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($name) ?>" required class="form-control">
                </div>

                <div class="form-group">
                    <label>Описание</label>
                    <textarea name="description" rows="4" class="form-control"><?= htmlspecialchars($description) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Статус *</label>
                    <select name="column_id" required class="form-control">
                        <option value="">Выберите статус</option>
                        <?php foreach ($columns as $column): ?>
                            <option value="<?= $column['id'] ?>" <?= $columnId == $column['id'] ? 'selected' : '' ?>>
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
                    <label>Ответственные</label>
                    <div class="assignee-list">
                        <?php if (empty($allUsers)): ?>
                            <p style="color: gray; padding: 5px;">Нет участников в проекте.</p>
                        <?php else: ?>
                            <?php foreach ($allUsers as $user): ?>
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
                    <a href="task-view.php?id=<?= $taskId ?>" class="btn btn-outline">Отмена</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>