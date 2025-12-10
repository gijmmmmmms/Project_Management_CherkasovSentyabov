<?php
require_once '../../includes/config.php';
checkAuth();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

$id = $input['id'] ?? 0;
$name = trim($input['name'] ?? '');

if (!$id || empty($name)) {
    echo json_encode(['success' => false, 'message' => 'Некорректные данные']);
    exit;
}

// Проверка прав через владельца проекта
$stmt = $db->prepare("
    SELECT p.created_by 
    FROM Columns c 
    JOIN Projects p ON c.project_id = p.id 
    WHERE c.id = ?
");
$stmt->execute([$id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data || $data['created_by'] != $_SESSION['user_id']) {
    echo json_encode(['success' => false, 'message' => 'Нет прав на редактирование']);
    exit;
}

try {
    $stmt = $db->prepare("UPDATE Columns SET name = ? WHERE id = ?");
    $stmt->execute([$name, $id]);
    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>