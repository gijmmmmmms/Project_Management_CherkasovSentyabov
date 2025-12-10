<?php
require_once '../../includes/config.php';
checkAuth();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

$project_id = $input['project_id'] ?? 0;
$name = trim($input['name'] ?? '');

if (!$project_id || empty($name)) {
    echo json_encode(['success' => false, 'message' => 'Некорректные данные']);
    exit;
}

// Проверка прав (только создатель проекта может добавлять колонки)
$stmt = $db->prepare("SELECT created_by FROM Projects WHERE id = ?");
$stmt->execute([$project_id]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project || $project['created_by'] != $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Нет прав на добавление колонок']);
    exit;
}

try {
    // Получаем максимальную позицию
    $stmt = $db->prepare("SELECT MAX(position) as max_pos FROM Columns WHERE project_id = ?");
    $stmt->execute([$project_id]);
    $res = $stmt->fetch(PDO::FETCH_ASSOC);
    $position = ($res['max_pos'] ?? 0) + 1;

    $stmt = $db->prepare("INSERT INTO Columns (project_id, name, position, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$project_id, $name, $position]);

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>