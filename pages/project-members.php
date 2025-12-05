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
    die('У вас нет прав для управления участниками проекта');
}

$stmt = $db->prepare("SELECT * FROM ProjectRoles ORDER BY id");
$stmt->execute();
$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($roles)) {
    $roles = [
        ['id' => 1, 'name' => 'developer'],
        ['id' => 2, 'name' => 'designer'], 
        ['id' => 3, 'name' => 'tester']
    ];
}

$stmt = $db->prepare("
    SELECT pm.*, u.first_name, u.last_name, u.email, pr.name as role_name
    FROM ProjectMembers pm
    LEFT JOIN Users u ON pm.user_id = u.id
    LEFT JOIN ProjectRoles pr ON pm.role_id = pr.id
    WHERE pm.project_id = ?
    ORDER BY 
        CASE WHEN u.id = ? THEN 0 ELSE 1 END,
        pm.joined_at DESC
");
$stmt->execute([$projectId, $project['created_by']]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT u.id, u.first_name, u.last_name, u.email 
    FROM Users u 
    WHERE u.id != ? 
    AND u.id NOT IN (SELECT user_id FROM ProjectMembers WHERE project_id = ?)
    ORDER BY u.first_name, u.last_name
");
$stmt->execute([$_SESSION['user_id'], $projectId]);
$allUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_member'])) {
        $userId = $_POST['user_id'] ?? 0;
        $roleId = $_POST['role_id'] ?? 0;
        
        if (!$userId || !$roleId) {
            $errors[] = 'Выберите пользователя и роль';
        } else {
            try {
                $stmt = $db->prepare("SELECT id FROM ProjectMembers WHERE project_id = ? AND user_id = ?");
                $stmt->execute([$projectId, $userId]);
                if ($stmt->fetch()) {
                    $errors[] = 'Этот пользователь уже добавлен в проект';
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO ProjectMembers (project_id, user_id, role_id, joined_at) 
                        VALUES (?, ?, ?, NOW())
                    ");
                    $stmt->execute([$projectId, $userId, $roleId]);
                    header("Location: project-members.php?id=$projectId");
                    exit;
                }
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при добавлении участника: ' . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['remove_member'])) {
        $memberId = $_POST['member_id'] ?? 0;
        
        if ($memberId) {
            try {
                $stmt = $db->prepare("SELECT user_id FROM ProjectMembers WHERE id = ?");
                $stmt->execute([$memberId]);
                $member = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($member && $member['user_id'] == $project['created_by']) {
                    $errors[] = 'Нельзя удалить создателя проекта';
                } else {
                    $stmt = $db->prepare("DELETE FROM ProjectMembers WHERE id = ? AND project_id = ?");
                    $stmt->execute([$memberId, $projectId]);
                    header("Location: project-members.php?id=$projectId");
                    exit;
                }
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при удалении участника: ' . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['change_role'])) {
        $memberId = $_POST['member_id'] ?? 0;
        $newRoleId = $_POST['new_role_id'] ?? 0;
        
        if ($memberId && $newRoleId) {
            try {
                $stmt = $db->prepare("SELECT user_id FROM ProjectMembers WHERE id = ?");
                $stmt->execute([$memberId]);
                $member = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($member && $member['user_id'] == $project['created_by']) {
                    $errors[] = 'Нельзя изменить роль создателя проекта';
                } else {
                    $stmt = $db->prepare("UPDATE ProjectMembers SET role_id = ? WHERE id = ? AND project_id = ?");
                    $stmt->execute([$newRoleId, $memberId, $projectId]);
                    header("Location: project-members.php?id=$projectId");
                    exit;
                }
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при изменении роли: ' . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Участники проекта | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .role-badge {
            padding: 4px 12px;
            border-radius: 16px;
            font-size: 0.75rem;
            font-weight: 500;
            display: inline-block;
        }
        
        .role-developer { 
            background-color: rgba(0, 184, 148, 0.15); 
            color: var(--success);
            border: 1px solid rgba(0, 184, 148, 0.3);
        }
        .role-designer { 
            background-color: rgba(67, 97, 238, 0.15); 
            color: var(--primary);
            border: 1px solid rgba(67, 97, 238, 0.3);
        }
        .role-tester { 
            background-color: rgba(253, 203, 110, 0.15); 
            color: var(--warning);
            border: 1px solid rgba(253, 203, 110, 0.3);
        }
        .creator-badge {
            background-color: rgba(255, 71, 87, 0.15);
            color: var(--error);
            border: 1px solid rgba(255, 71, 87, 0.3);
        }
        
        .member-actions {
            display: flex;
            gap: 12px;
            align-items: center;
        }
        
        .role-select {
            padding: 6px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 0.875rem;
            background: white;
        }
        
        .member-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.25rem;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            background: var(--background);
            transition: var(--transition-fast);
        }
        
        .member-card:hover {
            box-shadow: var(--shadow-sm);
            border-color: var(--primary-light);
        }
        
        .member-info {
            flex: 1;
        }
        
        .member-name {
            font-size: 1.125rem;
            font-weight: 600;
            margin: 0 0 0.5rem 0;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .member-meta {
            color: var(--text-secondary);
            font-size: 0.875rem;
            margin: 0;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <div>
                <a href="project-view.php?id=<?= $projectId ?>" class="btn btn-text">← Назад к проекту</a>
                <h1>Участники проекта: <?= htmlspecialchars($project['name']) ?></h1>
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
            <h2>Добавить участника</h2>
            <form method="POST" style="margin-bottom: 2rem;">
                <div style="display: grid; grid-template-columns: 1fr 1fr auto; gap: 1rem; align-items: end;">
                    <div class="form-group">
                        <label>Пользователь</label>
                        <select name="user_id" required class="form-control">
                            <option value="">Выберите пользователя</option>
                            <?php foreach ($allUsers as $user): ?>
                                <option value="<?= $user['id'] ?>">
                                    <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name'] . ' (' . $user['email'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Роль</label>
                        <select name="role_id" required class="form-control">
                            <option value="">Выберите роль</option>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= $role['id'] ?>">
                                    <?= htmlspecialchars(getRoleDisplayName($role['name'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" name="add_member" class="btn btn-primary">Добавить</button>
                    </div>
                </div>
            </form>

            <h2>Текущие участники (<?= count($members) ?>)</h2>
            <?php if (!empty($members)): ?>
                <div class="members-list" style="display: flex; flex-direction: column; gap: 1rem;">
                    <?php foreach ($members as $member): 
                        $isCreator = $member['user_id'] == $project['created_by'];
                        $roleClass = 'role-' . $member['role_name'];
                    ?>
                        <div class="member-card">
                            <div class="member-info">
                                <div class="member-name">
                                    <?= htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) ?>
                                    
                                    <?php if ($isCreator): ?>
                                        <span class="role-badge creator-badge">Создатель</span>
                                    <?php else: ?>
                                        <span class="role-badge <?= $roleClass ?>">
                                            <?= htmlspecialchars(getRoleDisplayName($member['role_name'])) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <p class="member-meta">
                                    <?= htmlspecialchars($member['email']) ?> • 
                                    В проекте с: <?= date('d.m.Y', strtotime($member['joined_at'])) ?>
                                </p>
                            </div>
                            <div class="member-actions">
                                <?php if (!$isCreator): ?>
                                    <form method="POST" style="display: flex; gap: 8px; align-items: center;">
                                        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                                        <select name="new_role_id" class="role-select" onchange="this.form.submit()">
                                            <?php foreach ($roles as $role): ?>
                                                <option value="<?= $role['id'] ?>" <?= $member['role_name'] == $role['name'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars(getRoleDisplayName($role['name'])) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="hidden" name="change_role" value="1">
                                    </form>
                                    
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

<?php
function getRoleDisplayName($roleName) {
    $roleNames = [
        'developer' => 'Разработчик',
        'designer' => 'Дизайнер',
        'tester' => 'Тестировщик'
    ];
    return $roleNames[$roleName] ?? $roleName;
}
?>