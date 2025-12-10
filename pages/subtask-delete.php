<?php
require_once '../includes/config.php';
checkAuth();

$subtaskId = $_GET['id'] ?? 0;

$stmt = $db->prepare("
    SELECT st.*, t.id as parent_task_id, t.name as parent_task_name, t.created_by as parent_task_creator
    FROM SubTasks st
    JOIN Tasks t ON st.task_id = t.id
    WHERE st.id = ?
");
$stmt->execute([$subtaskId]);
$subtask = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$subtask) {
    die('Подзадача не найдена');
}

$canDelete = ($subtask['created_by'] == $_SESSION['user_id']) || ($subtask['parent_task_creator'] == $_SESSION['user_id']);

if (!$canDelete) {
    die('У вас нет прав для удаления этой подзадачи');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirm = $_POST['confirm'] ?? '';
    
    if ($confirm === 'DELETE') {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("DELETE FROM SubTaskAssignees WHERE subtask_id = ?");
            $stmt->execute([$subtaskId]);

            $stmt = $db->prepare("DELETE FROM SubTasks WHERE id = ?");
            $stmt->execute([$subtaskId]);
            
            $db->commit();
            
            $_SESSION['success_message'] = 'Подзадача успешно удалена';
            header("Location: task-view.php?id=" . $subtask['parent_task_id']);
            exit;
            
        } catch (PDOException $e) {
            $db->rollBack();
            $error = 'Ошибка при удалении подзадачи: ' . $e->getMessage();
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
    <title>Удалить подзадачу | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="task-view.php?id=<?= $subtask['parent_task_id'] ?>" class="btn btn-text">← Назад к задаче</a>
                <h1>Удалить подзадачу</h1>
            </div>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="project-form" style="border-color: var(--error);">
            <div class="alert alert-error" style="margin-bottom: 2rem;">
                <h3 style="color: var(--error); margin-bottom: 1rem;">Внимание!</h3>
                <p>Вы собираетесь удалить подзадачу <strong>"<?= htmlspecialchars($subtask['name']) ?>"</strong>.</p>
                <p>Родительская задача: <?= htmlspecialchars($subtask['parent_task_name']) ?></p>
                <p>Это действие <strong>необратимо</strong>. Будут удалены:</p>
                <ul style="margin: 1rem 0;">
                    <li>Сама подзадача</li>
                    <li>Назначения ответственных за эту подзадачу</li>
                </ul>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label>Для подтверждения введите слово <strong>DELETE</strong></label>
                    <input type="text" name="confirm" class="form-control" placeholder="DELETE" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn" style="background-color: var(--error); color: white;">
                        Удалить подзадачу
                    </button>
                    <a href="task-view.php?id=<?= $subtask['parent_task_id'] ?>" class="btn btn-outline">Отмена</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>