<?php
require_once '../includes/config.php';
checkAuth();

$errors = [];
$success = '';

$stmt = $db->prepare("SELECT * FROM Users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $middleName = trim($_POST['middle_name'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        if (empty($firstName) || empty($lastName)) {
            $errors[] = 'Имя и фамилия обязательны для заполнения';
        } 
        elseif (!preg_match('/^[a-zA-Z]+$/', $firstName)) {
            $errors[] = 'Имя должно содержать только латинские буквы (без цифр и пробелов)';
        }
        elseif (!preg_match('/^[a-zA-Z]+$/', $lastName)) {
            $errors[] = 'Фамилия должна содержать только латинские буквы (без цифр и пробелов)';
        }
        elseif (!empty($middleName) && !preg_match('/^[a-zA-Z]+$/', $middleName)) {
            $errors[] = 'Отчество должно содержать только латинские буквы';
        }
        else {
            try {
                $stmt = $db->prepare("
                    UPDATE Users 
                    SET first_name = ?, last_name = ?, middle_name = ?, bio = ?
                    WHERE id = ?
                ");
                $stmt->execute([$firstName, $lastName, $middleName, $bio, $_SESSION['user_id']]);
                $success = 'Профиль успешно обновлен';
                $_SESSION['user_name'] = "$firstName $lastName";

                $user = array_merge($user, [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'middle_name' => $middleName,
                    'bio' => $bio
                ]);
                
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при обновлении профиля: ' . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['change_password'])) {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (!password_verify($currentPassword, $user['password_hash'])) {
            $errors[] = 'Текущий пароль неверен';
        } elseif (strlen($newPassword) < 6) {
            $errors[] = 'Новый пароль должен содержать минимум 6 символов';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'Пароли не совпадают';
        } else {
            try {
                $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
                $stmt = $db->prepare("UPDATE Users SET password_hash = ? WHERE id = ?");
                $stmt->execute([$hashedPassword, $_SESSION['user_id']]);
                $success = 'Пароль успешно изменен';
            } catch (PDOException $e) {
                $errors[] = 'Ошибка при изменении пароля: ' . $e->getMessage();
            }
        }
    }
    
    if (isset($_POST['delete_account'])) {
        $confirm = $_POST['confirm_delete'] ?? '';
        
        if ($confirm !== 'DELETE') {
            $errors[] = 'Подтверждение удаления неверно';
        } else {
            try {
                $db->beginTransaction();

                $stmt = $db->prepare("DELETE FROM TaskAssignees WHERE user_id = ?");
                $stmt->execute([$_SESSION['user_id']]);

                $stmt = $db->prepare("DELETE FROM ProjectMembers WHERE user_id = ?");
                $stmt->execute([$_SESSION['user_id']]);

                $stmt = $db->prepare("UPDATE Projects SET created_by = 1 WHERE created_by = ?");
                $stmt->execute([$_SESSION['user_id']]);

                $stmt = $db->prepare("DELETE FROM Users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                
                $db->commit();
                
                session_destroy();
                redirect('../pages/login.php');
                
            } catch (PDOException $e) {
                $db->rollBack();
                $errors[] = 'Ошибка при удалении аккаунта: ' . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Профиль | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <h1>Личный кабинет</h1>
        </div>
        
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <div><?= htmlspecialchars($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
        
        <div class="form-container">
            <form method="POST" class="project-form">
                <h2>Основная информация</h2>
                
                <div class="form-group">
                    <label>Имя</label>
                    <input type="text" name="first_name" value="<?= htmlspecialchars($user['first_name']) ?>" required class="form-control" pattern="[A-Za-z]+" title="Только латинские буквы">
                </div>
                
                <div class="form-group">
                    <label>Фамилия</label>
                    <input type="text" name="last_name" value="<?= htmlspecialchars($user['last_name']) ?>" required class="form-control" pattern="[A-Za-z]+" title="Только латинские буквы">
                </div>
                
                <div class="form-group">
                    <label>Отчество</label>
                    <input type="text" name="middle_name" value="<?= htmlspecialchars($user['middle_name'] ?? '') ?>" class="form-control" pattern="[A-Za-z]+" title="Только латинские буквы">
                </div>
                
                <div class="form-group">
                    <label>Биография</label>
                    <textarea name="bio" rows="4" class="form-control"><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_profile" class="btn btn-primary">Сохранить изменения</button>
                </div>
            </form>
            
            <form method="POST" class="project-form" style="margin-top: 2rem;">
                <h2>Смена пароля</h2>
                
                <div class="form-group">
                    <label>Текущий пароль</label>
                    <input type="password" name="current_password" required class="form-control">
                </div>
                
                <div class="form-group">
                    <label>Новый пароль</label>
                    <input type="password" name="new_password" required class="form-control">
                </div>
                
                <div class="form-group">
                    <label>Подтвердите новый пароль</label>
                    <input type="password" name="confirm_password" required class="form-control">
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="change_password" class="btn btn-primary">Сменить пароль</button>
                </div>
            </form>
            
            <form method="POST" class="project-form" style="margin-top: 2rem; border-color: var(--error);">
                <h2 style="color: var(--error);">Удаление аккаунта</h2>
                <p style="color: var(--text-secondary); margin-bottom: 1rem;">
                    Внимание! Это действие необратимо. Все ваши данные будут удалены. 
                    Для подтверждения введите слово <strong>DELETE</strong> в поле ниже.
                </p>
                
                <div class="form-group">
                    <label>Подтверждение удаления</label>
                    <input type="text" name="confirm_delete" class="form-control" placeholder="DELETE">
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="delete_account" class="btn" style="background-color: var(--error); color: white;">Удалить аккаунт</button>
                </div>
            </form>
        </div>
    </main>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>