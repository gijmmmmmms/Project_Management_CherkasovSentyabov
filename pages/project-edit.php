<?php
require_once '../includes/config.php';
checkAuth();

$projectId = $_GET['id'] ?? 0;
$errors = [];
$successMessage = '';

$stmt = $db->prepare("SELECT * FROM Projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    die('Проект не найден');
}

$canEdit = $project['created_by'] == $_SESSION['user_id'];
if (!$canEdit) {
    die('У вас нет прав для редактирования этого проекта');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $isPublic = isset($_POST['is_public']) ? 1 : 0;

    if (empty($name)) {
        $errors[] = 'Название проекта обязательно';
    }

    if (empty($errors)) {
        try {
            $stmt = $db->prepare("
                UPDATE Projects 
                SET name = ?, description = ?, is_public = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$name, $description, $isPublic, $projectId]);
            
            $successMessage = 'Проект успешно обновлен!';

            $project['name'] = $name;
            $project['description'] = $description;
            $project['is_public'] = $isPublic;
            
        } catch (PDOException $e) {
            $errors[] = 'Ошибка при обновлении проекта: ' . $e->getMessage();
        }
    }
}

$name = $project['name'];
$description = $project['description'];
$isPublic = $project['is_public'];
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Редактировать проект | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="projects.php" class="btn btn-text">← Назад к проектам</a>
                <h1>Редактировать проект</h1>
                <p>Изменение настроек проекта: <?= htmlspecialchars($project['name']) ?></p>
            </div>
        </div>

        <?php if (!empty($successMessage)): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($successMessage) ?>
            </div>
        <?php endif; ?>
        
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
                    <label for="name">Название проекта *</label>
                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($name) ?>" required class="form-control">
                </div>

                <div class="form-group">
                    <label for="description">Описание</label>
                    <textarea id="description" name="description" rows="4" class="form-control"><?= htmlspecialchars($description) ?></textarea>
                </div>

                <div class="form-group form-checkbox">
                    <input type="checkbox" id="is_public" name="is_public" <?= $isPublic ? 'checked' : '' ?>>
                    <label for="is_public">Публичный проект (виден всем пользователям)</label>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Сохранить изменения</button>
                    <a href="project-view.php?id=<?= $projectId ?>" class="btn btn-outline">К проекту</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>