<?php
require_once '../includes/config.php';
checkAuth();

$stmt = $db->prepare("
    SELECT p.* FROM Projects p
    LEFT JOIN ProjectMembers pm ON p.id = pm.project_id
    WHERE pm.user_id = ? OR p.created_by = ?
    GROUP BY p.id
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мои проекты | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Главная</h1>
            <a href="projects.php?action=create" class="btn btn-primary">Создать проект</a>
        </div>
        
        <?php if (empty($projects)): ?>
            <div class="empty-state">
                <h3>У вас пока нет проектов</h3>
                <p>Создайте свой первый проект, чтобы начать работу</p>
                <a href="projects.php?action=create" class="btn btn-primary">Создать проект</a>
            </div>
        <?php else: ?>
            <div class="projects-grid">
                <?php foreach ($projects as $project): ?>
                    <div class="project-card">
                        <h3><?= htmlspecialchars($project['name']) ?></h3>
                        <p><?= htmlspecialchars($project['description']) ?></p>
                        <div class="project-meta">
                            <span class="badge <?= $project['is_public'] ? 'badge-public' : 'badge-private' ?>">
                                <?= $project['is_public'] ? 'Публичный' : 'Приватный' ?>
                            </span>
                        </div>
                        <a href="project-view.php?id=<?= $project['id'] ?>" class="btn btn-outline">Открыть</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>