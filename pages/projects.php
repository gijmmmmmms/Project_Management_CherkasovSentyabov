<?php
require_once '../includes/config.php';
checkAuth();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_project'])) {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $isPublic = isset($_POST['is_public']) ? 1 : 0;
    
    try {
        $stmt = $db->prepare("INSERT INTO Projects (name, description, is_public, created_by, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$name, $description, $isPublic, $_SESSION['user_id']]);
        
        $projectId = $db->lastInsertId();
        
        $defaultColumns = [
            ['Новые', 1],
            ['В процессе', 2],
            ['На проверке', 3],
            ['Готово', 4]
        ];
        
        // Автоматически делаем пользователя создателем и участником
        $stmt = $db->prepare("INSERT INTO ProjectMembers (project_id, user_id, role_id, joined_at) VALUES (?, ?, 1, NOW())");
        $stmt->execute([$projectId, $_SESSION['user_id']]);

        foreach ($defaultColumns as $column) {
            $stmt = $db->prepare("INSERT INTO Columns (project_id, name, position, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$projectId, $column[0], $column[1]]);
        }
        
        redirect("project-view.php?id=$projectId");
    } catch (PDOException $e) {
        $error = "Ошибка при создании проекта: " . $e->getMessage();
    }
}

$stmt = $db->prepare("
    SELECT p.*, 
           (SELECT COUNT(*) FROM Tasks t WHERE t.project_id = p.id) as task_count,
           p.created_by = ? as is_creator
    FROM Projects p
    LEFT JOIN ProjectMembers pm ON p.id = pm.project_id
    WHERE pm.user_id = ? OR p.created_by = ?
    GROUP BY p.id
    ORDER BY p.created_at DESC
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
$projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($_GET['action']) ? 'Создать проект' : 'Мои проекты' ?> | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <?php if (!isset($_GET['action'])): ?>
            <div class="page-header">
                <h1>Мои проекты</h1>
                <a href="?action=create" class="btn btn-primary">
                    + Новый проект
                </a>
            </div>
            
            <?php if (empty($projects)): ?>
                <div class="empty-state">
                    <div class="empty-icon">
                        <i class="fas fa-folder-open"></i>
                    </div>
                    <h3>У вас пока нет проектов</h3>
                    <p>Создайте первый проект, чтобы начать работу</p>
                    <a href="?action=create" class="btn btn-primary">Создать проект</a>
                </div>
            <?php else: ?>
                <div class="projects-grid">
                    <?php foreach ($projects as $project): ?>
                        <div class="project-card">
                            <div class="project-header">
                                <h3><?= htmlspecialchars($project['name']) ?></h3>
                                <span class="project-badge <?= $project['is_public'] ? 'public' : 'private' ?>">
                                    <?= $project['is_public'] ? 'Публичный' : 'Приватный' ?>
                                </span>
                            </div>
                            
                            <p class="project-description"><?= htmlspecialchars($project['description']) ?></p>
                            
                            <div class="project-meta">
                                <span><i class="fas fa-tasks"></i> <?= $project['task_count'] ?> задач</span>
                                <span><i class="fas fa-calendar"></i> <?= date('d.m.Y', strtotime($project['created_at'])) ?></span>
                            </div>
                            
                            <div class="project-actions">
                                <a href="project-view.php?id=<?= $project['id'] ?>" class="btn btn-outline">Открыть</a>
                                <?php if ($project['is_creator']): ?>
                                    <a href="project-edit.php?id=<?= $project['id'] ?>" class="btn btn-outline">
                                        <i class="fas fa-edit"></i> Редактировать
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        
        <?php else: ?>
            <div class="form-container">
                <div class="form-header">
                    <a href="projects.php" class="btn btn-text">
                        <i class="fas fa-arrow-left"></i> Назад
                    </a>
                    <h1>Создать новый проект</h1>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-error"><?= $error ?></div>
                <?php endif; ?>
                
                <form method="POST" class="project-form">
                    <div class="form-group">
                        <label for="name">Название проекта</label>
                        <input type="text" id="name" name="name" required class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Описание (необязательно)</label>
                        <textarea id="description" name="description" rows="3" class="form-control"></textarea>
                    </div>
                    
                    <div class="form-group form-checkbox">
                        <input type="checkbox" id="is_public" name="is_public" checked>
                        <label for="is_public">Публичный проект (виден всем пользователям)</label>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="create_project" class="btn btn-primary">Создать проект</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>