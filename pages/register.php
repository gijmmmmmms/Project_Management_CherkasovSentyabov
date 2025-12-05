<?php
require_once '../includes/config.php';

if (isset($_SESSION['user_id'])) {
    redirect('../pages/dashboard.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $bio = trim($_POST['bio'] ?? '');

    if (empty($email)) {
        $errors['email'] = 'Email обязателен для заполнения';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Некорректный формат email';
    } else {
        $stmt = $db->prepare("SELECT id FROM Users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors['email'] = 'Этот email уже занят';
        }
    }

    if (empty($password)) {
        $errors['password'] = 'Пароль обязателен для заполнения';
    } elseif (strlen($password) < 6) {
        $errors['password'] = 'Пароль должен содержать минимум 6 символов';
    } elseif ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Пароли не совпадают';
    }

    if (empty($lastName)) {
        $errors['last_name'] = 'Фамилия обязательна для заполнения';
    }

    if (empty($firstName)) {
        $errors['first_name'] = 'Имя обязательно для заполнения';
    }

    if (empty($errors)) {
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        
        try {
            $stmt = $db->prepare("
                INSERT INTO Users 
                (email, password_hash, last_name, first_name, middle_name, bio, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $email,
                $hashedPassword,
                $lastName,
                $firstName,
                $middleName,
                $bio
            ]);
            
            $userId = $db->lastInsertId();
            
            $_SESSION['user_id'] = $userId;
            $_SESSION['user_name'] = "$firstName $lastName";
            
            redirect('../pages/dashboard.php');
            
        } catch (PDOException $e) {
            $errors['database'] = 'Ошибка при регистрации: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрация | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="auth-container">
        <div class="auth-card">
            <h1>Регистрация</h1>
            
            <?php if (!empty($errors['database'])): ?>
                <div class="alert alert-error"><?= $errors['database'] ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                    <?php if (!empty($errors['email'])): ?>
                        <span class="error-message"><?= $errors['email'] ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label>Пароль</label>
                    <input type="password" name="password" required>
                    <?php if (!empty($errors['password'])): ?>
                        <span class="error-message"><?= $errors['password'] ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label>Подтвердите пароль</label>
                    <input type="password" name="confirm_password" required>
                    <?php if (!empty($errors['confirm_password'])): ?>
                        <span class="error-message"><?= $errors['confirm_password'] ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label>Фамилия</label>
                    <input type="text" name="last_name" value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required>
                    <?php if (!empty($errors['last_name'])): ?>
                        <span class="error-message"><?= $errors['last_name'] ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label>Имя</label>
                    <input type="text" name="first_name" value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required>
                    <?php if (!empty($errors['first_name'])): ?>
                        <span class="error-message"><?= $errors['first_name'] ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label>Отчество (необязательно)</label>
                    <input type="text" name="middle_name" value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label>О себе (необязательно)</label>
                    <textarea name="bio" rows="3"><?= htmlspecialchars($_POST['bio'] ?? '') ?></textarea>
                </div>
                
                <button type="submit" class="btn btn-primary">Зарегистрироваться</button>
            </form>
            
            <div class="auth-links">
                Уже есть аккаунт? <a href="login.php">Войдите</a>
            </div>
        </div>
    </div>
</body>
</html>