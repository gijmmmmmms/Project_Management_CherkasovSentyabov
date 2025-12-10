<?php
require_once '../includes/config.php';
checkAuth();

$projectId = $_GET['id'] ?? 0;
$errors = [];
$successMessage = '';
$searchQuery = trim($_POST['search_email'] ?? '');

$stmt = $db->prepare("SELECT * FROM Projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project) {
    die('Проект не найден');
}

$isCreator = $project['created_by'] == $_SESSION['user_id'];
if (!$isCreator) {
    die('У вас нет прав для управления участниками проекта');
}

$stmt = $db->prepare("SELECT id, display_name FROM ProjectRoles WHERE name != 'creator' ORDER BY id");
$stmt->execute();
$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_member_submit'])) {
        $memberId = $_POST['user_id'] ?? 0;
        $roleId = $_POST['role_id'] ?? 3; // По умолчанию 'Пользователь' (ID 3)

        if ($memberId && $roleId) {
            try {
                // Проверяем, не является ли уже участником
                $stmt = $db->prepare("SELECT 1 FROM ProjectMembers WHERE project_id = ? AND user_id = ?");
                $stmt->execute([$projectId, $memberId]);
                
                if ($stmt->fetch()) {
                    $errors[] = 'Пользователь уже является участником проекта.';
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO ProjectMembers (project_id, user_id, role_id, joined_at)
                        VALUES (?, ?, ?, NOW())
                    ");
                    $stmt->execute([$projectId, $memberId, $roleId]);
                    $successMessage = 'Участник успешно добавлен.';
                }
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при добавлении участника: ' . $e->getMessage();
            }
        } else {
             $errors[] = 'Выберите пользователя и роль.';
        }
    }

    // B) Смена роли
    if (isset($_POST['change_role']) && isset($_POST['member_id']) && isset($_POST['new_role_id'])) {
        $memberId = $_POST['member_id'];
        $newRoleId = $_POST['new_role_id'];

        if ($memberId == $project['created_by']) {
            $errors[] = 'Нельзя изменить роль Создателя проекта.';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE ProjectMembers 
                    SET role_id = ? 
                    WHERE project_id = ? AND user_id = ?
                ");
                $stmt->execute([$newRoleId, $projectId, $memberId]);
                $successMessage = 'Роль участника успешно изменена.';
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при смене роли: ' . $e->getMessage();
            }
        }
    }

    if (isset($_POST['remove_member']) && isset($_POST['member_id'])) {
        $memberId = $_POST['member_id'];
        
        if ($memberId == $project['created_by']) {
             $errors[] = 'Нельзя удалить Создателя проекта.';
        } else {
            try {
                $stmt = $db->prepare("DELETE FROM ProjectMembers WHERE project_id = ? AND user_id = ?");
                $stmt->execute([$projectId, $memberId]);
                $successMessage = 'Участник успешно удален.';
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при удалении участника: ' . $e->getMessage();
            }
        }
    }
}

$stmt = $db->prepare("
    SELECT 
        pm.user_id as id, 
        u.first_name, 
        u.last_name, 
        u.email, 
        pr.id as role_id, 
        pr.display_name as role_name
    FROM ProjectMembers pm
    JOIN Users u ON pm.user_id = u.id
    JOIN ProjectRoles pr ON pm.role_id = pr.id
    WHERE pm.project_id = ?
    ORDER BY FIELD(pr.name, 'creator', 'admin', 'user'), u.last_name, u.first_name
");
$stmt->execute([$projectId]);
$projectMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$foundUsers = [];
if (!empty($searchQuery)) {
    $searchTerm = "%$searchQuery%";
    $stmt = $db->prepare("
        SELECT id, first_name, last_name, email 
        FROM Users 
        WHERE (email LIKE ? OR first_name LIKE ? OR last_name LIKE ?)
        AND id NOT IN (SELECT user_id FROM ProjectMembers WHERE project_id = ?)
        LIMIT 10
    ");
    $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $projectId]);
    $foundUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Участники проекта | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .members-grid {
            display: grid;
            gap: 1rem;
        }
        .member-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            background: var(--surface);
        }
        .member-info {
            flex-grow: 1;
        }
        .member-info h4 {
            margin: 0 0 0.25rem;
        }
        .member-info p {
            margin: 0;
            color: var(--text-secondary);
            font-size: 0.875rem;
        }
        .member-role {
            font-weight: 500;
            padding: 0 1rem;
        }
        .member-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .search-results {
            margin-top: 1rem;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
        }
        .result-item {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .result-item:last-child {
            border-bottom: none;
        }
        .result-info {
            flex-grow: 1;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="project-view.php?id=<?= $projectId ?>" class="btn btn-text">← Назад к проекту</a>
                <h1>Управление участниками</h1>
                <p>Проект: <?= htmlspecialchars($project['name']) ?></p>
            </div>
        </div>

        <?php if (!empty($successMessage)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($successMessage) ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <div><?= htmlspecialchars($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Блок добавления участника -->
        <div class="project-form" style="margin-bottom: 2rem;">
            <h2>Добавить нового участника</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Поиск по Email, Имени или Фамилии</label>
                    <input type="text" name="search_email" value="<?= htmlspecialchars($searchQuery) ?>" 
                           placeholder="Введите Email или ФИО пользователя" class="form-control" required>
                </div>
                <button type="submit" name="search_user" class="btn btn-secondary">Найти</button>
            </form>
            
            <?php if (!empty($searchQuery) && empty($foundUsers)): ?>
                 <p class="alert alert-warning" style="margin-top: 1rem;">Пользователь "<?= htmlspecialchars($searchQuery) ?>" не найден или уже в проекте.</p>
            <?php endif; ?>

            <?php if (!empty($foundUsers)): ?>
                <div class="search-results">
                    <h3>Результаты поиска (<?= count($foundUsers) ?>)</h3>
                    <?php foreach ($foundUsers as $user): ?>
                        <div class="result-item">
                            <div class="result-info">
                                <h4><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                                <p><?= htmlspecialchars($user['email']) ?></p>
                            </div>
                            <form method="POST" class="member-actions" style="margin: 0; padding: 0;">
                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                <select name="role_id" class="form-control" required>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?= $role['id'] ?>"><?= htmlspecialchars($role['display_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" name="add_member_submit" class="btn btn-primary btn-sm">
                                    Добавить
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Список участников -->
        <div class="project-form">
            <h2>Участники проекта (<?= count($projectMembers) ?>)</h2>
            
            <?php if (!empty($projectMembers)): ?>
                <div class="members-grid">
                    <?php foreach ($projectMembers as $member): ?>
                        <div class="member-card">
                            <div class="member-info">
                                <h4><?= htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) ?></h4>
                                <p><?= htmlspecialchars($member['email']) ?></p>
                            </div>

                            <div class="member-actions">
                                <span class="member-role"><?= htmlspecialchars($member['role_name']) ?></span>
                                
                                <!-- Действия доступны всем, кроме Создателя проекта -->
                                <?php if ($member['id'] != $project['created_by']): ?>
                                    
                                    <!-- Форма смены роли -->
                                    <form method="POST" onchange="this.submit()">
                                        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                                        <select name="new_role_id" class="form-control" style="width: 150px;">
                                            <?php foreach ($roles as $role): ?>
                                                <option value="<?= $role['id'] ?>" <?= $member['role_id'] == $role['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($role['display_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="hidden" name="change_role" value="1">
                                    </form>
                                    
                                    <!-- Форма удаления -->
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                                        <button type="submit" name="remove_member" class="btn btn-text" style="color: var(--error);" 
                                                onclick="return confirm('Удалить участника <?= htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) ?> из проекта?')">
                                            Удалить
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p><em>В проекте пока нет участников</em></p>
            <?php endif; ?>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>