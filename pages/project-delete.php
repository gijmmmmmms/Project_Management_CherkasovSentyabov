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

$isCreator = $project['created_by'] == $_SESSION['user_id'];
if (!$isCreator) {
    die('У вас нет прав для удаления этого проекта');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirm = $_POST['confirm'] ?? '';
    
    if ($confirm === 'DELETE') {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                DELETE FROM SubTaskAssignees 
                WHERE subtask_id IN (
                    SELECT id FROM SubTasks 
                    WHERE task_id IN (SELECT id FROM Tasks WHERE project_id = ?)
                )
            ");
            $stmt->execute([$projectId]);

            $stmt = $db->prepare("
                DELETE FROM SubTasks 
                WHERE task_id IN (SELECT id FROM Tasks WHERE project_id = ?)
            ");
            $stmt->execute([$projectId]);

            $stmt = $db->prepare("
                DELETE FROM TaskAssignees 
                WHERE task_id IN (SELECT id FROM Tasks WHERE project_id = ?)
            ");
            $stmt->execute([$projectId]);

            $stmt = $db->prepare("DELETE FROM Tasks WHERE project_id = ?");
            $stmt->execute([$projectId]);

            $stmt = $db->prepare("DELETE FROM Columns WHERE project_id = ?");
            $stmt->execute([$projectId]);

            $stmt = $db->prepare("DELETE FROM ProjectMembers WHERE project_id = ?");
            $stmt->execute([$projectId]);

            $stmt = $db->prepare("DELETE FROM Projects WHERE id = ?");
            $stmt->execute([$projectId]);
            
            $db->commit();

            header("Location: dashboard.php");
            exit;
            
        } catch (PDOException $e) {
            $db->rollBack();
            $error = 'Ошибка при удалении проекта: ' . $e->getMessage();
        }
    } else {
        $error = 'Подтверждение удаления неверно. Введите слово DELETE.';
    }
}

$stmt = $db->prepare("SELECT COUNT(*) as count FROM Tasks WHERE project_id = ?");
$stmt->execute([$projectId]);
$taskCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $db->prepare("SELECT COUNT(*) as count FROM ProjectMembers WHERE project_id = ?");
$stmt->execute([$projectId]);
$memberCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Удалить проект | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="project-view.php?id=<?= $projectId ?>" class="btn btn-text">← Назад к проекту</a>
                <h1>Удалить проект</h1>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="project-form" style="border-color: var(--error);">
            <div class="alert alert-error" style="margin-bottom: 2rem;">
                <h3 style="color: var(--error); margin-bottom: 1rem;">ВНИМАНИЕ! ОПАСНОЕ ДЕЙСТВИЕ</h3>
                <p>Вы собираетесь полностью удалить проект <strong>"<?= htmlspecialchars($project['name']) ?>"</strong>.</p>
                <p>Это действие <strong>необратимо</strong>. Вместе с проектом будут безвозвратно удалены:</p>
                <ul style="margin: 1rem 0 1rem 1.5rem; list-style-type: disc;">
                    <li>Все задачи (<?= $taskCount ?> шт.) и их подзадачи</li>
                    <li>Все колонки канбан-доски</li>
                    <li>Все связи с участниками (<?= $memberCount ?> чел.)</li>
                    <li>Вся история активности и файлы</li>
                </ul>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label>Для подтверждения введите слово <strong>DELETE</strong></label>
                    <input type="text" name="confirm" class="form-control" placeholder="DELETE" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn" style="background-color: var(--error); color: white;">
                        Удалить проект навсегда
                    </button>
                    <a href="project-view.php?id=<?= $projectId ?>" class="btn btn-outline">Отмена</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>