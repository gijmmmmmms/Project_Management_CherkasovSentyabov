<?php
$data = json_decode(file_get_contents('php://input'), true);
file_put_contents('debug.log', print_r($_POST, true));
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../../includes/config.php';
checkAuth();

header('Content-Type: application/json');

$name = $data['name'] ?? null;
$description = $data['description'] ?? null;
$column_id = $data['column_id'] ?? null;
// ИЗМЕНЕНИЕ: Ожидаем массив ID, а не один ID
$assignees = $data['assignees'] ?? []; 
$due_date = $data['due_date'] ?? null;
$project_id = $data['project_id'] ?? null;

if (!$name || !$column_id || !$project_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Не все обязательные поля заполнены (название, колонка, ID проекта)']);
    exit;
}

$created_by = $_SESSION['user_id'] ?? 1;
if (!$created_by) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Пользователь не авторизован']);
    exit;
}

// *** ПРОВЕРКА ПРАВ НА СОЗДАНИЕ ЗАДАЧИ ***
// Проверяем, является ли пользователь создателем или участником проекта.
$stmt = $db->prepare("
    SELECT p.id
    FROM Projects p
    LEFT JOIN ProjectMembers pm ON p.id = pm.project_id
    WHERE p.id = ? 
    AND (p.created_by = ? OR pm.user_id = ?)
");
$stmt->execute([$project_id, $created_by, $created_by]);
$hasPermission = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$hasPermission) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'У вас нет прав для создания задач в этом проекте. Только создатель или участник проекта может создавать задачи.']);
    exit;
}
// *** КОНЕЦ ПРОВЕРКИ ***

try {
    $db->beginTransaction();

    // 1. Создание задачи
    $stmt = $db->prepare("
        INSERT INTO Tasks (project_id, column_id, name, description, due_date, created_by)
        VALUES (?, ?, ?, ?, ?, ?)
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

    // 2. ИЗМЕНЕНИЕ: Добавление нескольких ответственных
    if (!empty($assignees) && is_array($assignees)) {
        // Запрос для вставки ответственных
        $assigneeSql = "INSERT INTO TaskAssignees (task_id, user_id) VALUES (?, ?)";
        $stmtAssignee = $db->prepare($assigneeSql);

        foreach ($assignees as $userId) {
            // Перед добавлением можно добавить проверку, что пользователь действительно существует
            // и является участником проекта, но для простоты пока ограничимся вставкой.
            $stmtAssignee->execute([$task_id, $userId]);
        }
    }

    $db->commit();

    echo json_encode([
        'success' => true, 
        'message' => 'Задача успешно создана', 
        'task_id' => $task_id,
        'name' => $name,
        'description' => $description
    ]);

} catch (PDOException $e) {
    $db->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Ошибка базы данных: ' . $e->getMessage()]);
}