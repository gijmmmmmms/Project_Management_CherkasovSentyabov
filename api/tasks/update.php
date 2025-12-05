<?php
require_once '../../includes/config.php';
checkAuth();

header('Content-Type: application/json');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['success' => false, 'message' => 'Невалидный JSON']);
    exit;
}

$task_id = $data['id'] ?? 0;
$new_column_id = $data['column_id'] ?? 0;

if (!$task_id || !$new_column_id) {
    echo json_encode(['success' => false, 'message' => 'Некорректные данные: id или column_id отсутствуют']);
    exit;
}

try {
    $stmt = $db->prepare("
        SELECT t.* 
        FROM Tasks t 
        LEFT JOIN Projects p ON t.project_id = p.id 
        LEFT JOIN ProjectMembers pm ON p.id = pm.project_id 
        WHERE t.id = ? AND (t.created_by = ? OR pm.user_id = ? OR p.created_by = ?)
    ");
    $stmt->execute([$task_id, $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$task) {
        echo json_encode(['success' => false, 'message' => 'Задача не найдена или нет прав доступа']);
        exit;
    }

    $stmt = $db->prepare("SELECT id FROM Columns WHERE id = ? AND project_id = ?");
    $stmt->execute([$new_column_id, $task['project_id']]);
    $column = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$column) {
        echo json_encode(['success' => false, 'message' => 'Колонка не найдена в проекте']);
        exit;
    }

    $stmt = $db->prepare("UPDATE Tasks SET column_id = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$new_column_id, $task_id]);

    if ($stmt->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Задача не найдена']);
        exit;
    }

    echo json_encode([
        'success' => true, 
        'message' => 'Задача успешно перемещена',
        'task_id' => $task_id,
        'new_column_id' => $new_column_id
    ]);
    
} catch (PDOException $e) {
    error_log('Ошибка при обновлении задачи: ' . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Ошибка при обновлении задачи: ' . $e->getMessage()
    ]);
}