<?php
require_once '../includes/config.php';
checkAuth();

$taskId = $_GET['id'] ?? 0;

$stmt = $db->prepare("
    SELECT t.*, p.name as project_name, p.id as project_id
    FROM Tasks t
    LEFT JOIN Projects p ON t.project_id = p.id
    WHERE t.id = ?
");
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die('Задача не найдена');
}

$canDelete = $task['created_by'] == $_SESSION['user_id'];
if (!$canDelete) {
    die('У вас нет прав для удаления этой задачи');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirm = $_POST['confirm'] ?? '';
    
    if ($confirm === 'DELETE') {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("DELETE FROM SubTaskAssignees WHERE subtask_id IN (SELECT id FROM SubTasks WHERE task_id = ?)");
            $stmt->execute([$taskId]);

            $stmt = $db->prepare("DELETE FROM SubTasks WHERE task_id = ?");
            $stmt->execute([$taskId]);

            $stmt = $db->prepare("DELETE FROM TaskAssignees WHERE task_id = ?");
            $stmt->execute([$taskId]);

            $stmt = $db->prepare("DELETE FROM Tasks WHERE id = ?");
            $stmt->execute([$taskId]);
            
            $db->commit();
            
            $_SESSION['success_message'] = 'Задача успешно удалена';
            header("Location: project-view.php?id=" . $task['project_id']);
            exit;
            
        } catch (PDOException $e) {
            $db->rollBack();
            $error = 'Ошибка при удалении задачи: ' . $e->getMessage();
        }
    } else {
        $error = 'Подтверждение удаления неверно';
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Удалить задачу | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="task-view.php?id=<?= $taskId ?>" class="btn btn-text">← Назад к задаче</a>
                <h1>Удалить задачу</h1>
            </div>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="project-form" style="border-color: var(--error);">
            <div class="alert alert-error" style="margin-bottom: 2rem;">
                <h3 style="color: var(--error); margin-bottom: 1rem;">Внимание!</h3>
                <p>Вы собираетесь удалить задачу <strong>"<?= htmlspecialchars($task['name']) ?>"</strong>.</p>
                <p>Это действие <strong>необратимо</strong>. Будут удалены:</p>
                <ul style="margin: 1rem 0;">
                    <li>Сама задача</li>
                    <li>Все подзадачи (<?php 
                        $stmt = $db->prepare("SELECT COUNT(*) as count FROM SubTasks WHERE task_id = ?");
                        $stmt->execute([$taskId]);
                        $subtaskCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                        echo $subtaskCount;
                    ?> шт.)</li>
                    <li>Назначения ответственных</li>
                </ul>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label>Для подтверждения введите слово <strong>DELETE</strong></label>
                    <input type="text" name="confirm" class="form-control" placeholder="DELETE" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn" style="background-color: var(--error); color: white;">
                        Удалить задачу
                    </button>
                    <a href="task-view.php?id=<?= $taskId ?>" class="btn btn-outline">Отмена</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>