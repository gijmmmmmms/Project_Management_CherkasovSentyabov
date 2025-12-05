<?php
$data = json_decode(file_get_contents('php://input'), true);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../includes/config.php';
checkAuth();

header('Content-Type: application/json');

$name = $data['name'] ?? null;
$description = $data['description'] ?? null;
$column_id = $data['column_id'] ?? null;
$assignees = $data['assignees'] ?? [];
$due_date = $data['due_date'] ?? null;
$project_id = $data['project_id'] ?? null;

if (!$name || !$column_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не все обязательные поля заполнены']);
    exit;
}

$created_by = $_SESSION['user_id'] ?? 1;
if (!$created_by) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Пользователь не авторизован']);
    exit;
}

try {
    $db->beginTransaction();

    $stmt = $db->prepare("
        INSERT INTO Tasks (project_id, column_id, name, description, due_date, created_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $project_id,
        $column_id,
        $name,
        $description,
        $due_date,
        $created_by
    ]);
    $task_id = $db->lastInsertId();

    if (!empty($assignees) && is_array($assignees)) {
        foreach ($assignees as $assignee_id) {
            $stmt = $db->prepare("
                INSERT INTO TaskAssignees (task_id, user_id, assigned_at)
                VALUES (?, ?, NOW())
            ");
            $stmt->execute([$task_id, $assignee_id]);
        }
    }

    $db->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Задача успешно создана',
        'task_id' => $task_id,
        'assignees' => $assignees
    ]);

} catch (PDOException $e) {
    $db->rollBack();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ошибка при создании задачи: ' . $e->getMessage()
    ]);
}
?>