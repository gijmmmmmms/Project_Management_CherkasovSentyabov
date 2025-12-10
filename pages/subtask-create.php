<?php
require_once '../includes/config.php';
checkAuth();

$taskId = $_GET['task_id'] ?? 0;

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

$stmt = $db->prepare("SELECT * FROM Columns WHERE project_id = ? ORDER BY position");
$stmt->execute([$task['project_id']]);
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name, u.email 
    FROM Users u
    JOIN TaskAssignees ta ON u.id = ta.user_id
    WHERE ta.task_id = ?
    ORDER BY u.first_name, u.last_name
");
$stmt->execute([$taskId]);
$allUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 0;
    $dueDate = $_POST['due_date'] ?? null;

    $assignees = isset($_POST['assignees']) ? (array)$_POST['assignees'] : [];

    if (empty($name)) {
        $errors[] = 'Название подзадачи обязательно';
    }

    if (empty($status)) {
        $errors[] = 'Статус обязателен';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                INSERT INTO SubTasks (task_id, name, description, status, due_date, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $taskId,
                $name,
                $description,
                $status,
                $dueDate ?: null,
                $_SESSION['user_id']
            ]);
            
            $subtaskId = $db->lastInsertId();

            foreach ($assignees as $userId) {
                if (!empty($userId)) {
                    $stmt = $db->prepare("
                        INSERT INTO SubTaskAssignees (subtask_id, user_id, assigned_at)
                        VALUES (?, ?, NOW())
                    ");
                    $stmt->execute([$subtaskId, intval($userId)]);
                }
            }

            $db->commit();
            header("Location: task-view.php?id=$taskId");
            exit;

        } catch (PDOException $e) {
            $db->rollBack();
            $errors[] = 'Ошибка при создании подзадачи: ' . $e->getMessage();
        }
    }
}

$selectedAssignees = isset($_POST['assignees']) ? (array)$_POST['assignees'] : [];
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добавить подзадачу | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .assignees-container {
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            padding: 1rem;
            max-height: 200px;
            overflow-y: auto;
            background: var(--surface);
        }
        
        .assignee-item {
            width: 20%;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem;
            border-radius: var(--radius-sm);
            transition: var(--transition-fast);
        }
        
        .assignee-item:hover {
            background: var(--primary-light);
        }
        
        .assignee-item input[type="checkbox"] {
            margin: 0;
        }
        
        .assignee-name {
            font-size: 0.875rem;
        }
        
        .assignee-email {
            font-size: 0.75rem;
            color: var(--text-secondary);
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
                <a href="task-view.php?id=<?= $taskId ?>" class="btn btn-text">← Назад к задаче</a>
                <h1>Добавить подзадачу</h1>
                <p>Задача: <?= htmlspecialchars($task['name']) ?> | Проект: <?= htmlspecialchars($task['project_name']) ?></p>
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
                    <input type="text" name="name" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required class="form-control" placeholder="Введите название подзадачи">
                </div>

                <div class="form-group">
                    <label>Описание</label>
                    <textarea name="description" rows="4" class="form-control" placeholder="Опишите детали подзадачи"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>Статус *</label>
                    <select name="status" required class="form-control">
                        <option value="">Выберите статус</option>
                        <?php foreach ($columns as $column): ?>
                            <option value="<?= $column['id'] ?>" <?= ($_POST['status'] ?? '') == $column['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($column['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Дедлайн</label>
                    <input type="datetime-local" name="due_date" value="<?= htmlspecialchars($_POST['due_date'] ?? '') ?>" class="form-control">
                </div>

                <div class="form-group">
                    <label>Ответственные (из участников основной задачи)</label>
                    <?php if (!empty($allUsers)): ?>
                        <div class="assignees-container">
                            <?php foreach ($allUsers as $user): ?>
                                <div class="assignee-item">
                                    <input type="checkbox" 
                                           name="assignees[]" 
                                           value="<?= $user['id'] ?>" 
                                           id="assignee_<?= $user['id'] ?>"
                                           <?= in_array($user['id'], $selectedAssignees) ? 'checked' : '' ?>>
                                    <label for="assignee_<?= $user['id'] ?>" style="cursor: pointer; flex: 1;">
                                        <div class="assignee-name">
                                            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
                                        </div>
                                        <div class="assignee-email">
                                            <?= htmlspecialchars($user['email']) ?>
                                        </div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <small>Выберите одного или нескольких ответственных</small>
                    <?php else: ?>
                        <div class="no-users">
                            Нет доступных исполнителей.<br>
                            (Назначьте ответственных на основную задачу, чтобы они появились здесь)
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Создать подзадачу</button>
                    <a href="task-view.php?id=<?= $taskId ?>" class="btn btn-outline">Отмена</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const assigneeItems = document.querySelectorAll('.assignee-item');
            
            assigneeItems.forEach(item => {
                const label = item.querySelector('label');
                const checkbox = item.querySelector('input[type="checkbox"]');

                label.addEventListener('click', function(e) {
                    if (e.target.tagName !== 'INPUT') {
                        checkbox.checked = !checkbox.checked;
                    }
                });
            });
        });
    </script>
</body>
</html>