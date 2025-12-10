<?php
require_once '../../includes/config.php';
checkAuth();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$id = $input['id'] ?? 0;

if (!$id) {
    echo json_encode(['success' => false, 'message' => 'ID не передан']);
    exit;
}

try {
    $db->beginTransaction();

    // 1. Получаем ID проекта и проверяем права
    $stmt = $db->prepare("
        SELECT c.project_id, p.created_by, c.name 
        FROM Columns c 
        JOIN Projects p ON c.project_id = p.id 
        WHERE c.id = ?
    ");
    $stmt->execute([$id]);
    $colData = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$colData || $colData['created_by'] != $_SESSION['user_id']) {
        throw new Exception('Нет прав или колонка не найдена');
    }

    $projectId = $colData['project_id'];

    // 2. Ищем целевую колонку для переноса ("Новые" или первая доступная, кроме удаляемой)
    // Сначала пробуем найти колонку с именем "Новые"
    $stmt = $db->prepare("SELECT id FROM Columns WHERE project_id = ? AND name LIKE 'Новые' AND id != ? LIMIT 1");
    $stmt->execute([$projectId, $id]);
    $targetColumn = $stmt->fetch(PDO::FETCH_ASSOC);

    // Если "Новые" не найдена или это и есть удаляемая колонка, берем просто первую попавшуюся другую колонку
    if (!$targetColumn) {
        $stmt = $db->prepare("SELECT id FROM Columns WHERE project_id = ? AND id != ? ORDER BY position ASC LIMIT 1");
        $stmt->execute([$projectId, $id]);
        $targetColumn = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$targetColumn) {
        throw new Exception('Невозможно удалить единственную колонку в проекте');
    }

    $targetId = $targetColumn['id'];

    // 3. Переносим задачи
    $stmt = $db->prepare("UPDATE Tasks SET column_id = ? WHERE column_id = ?");
    $stmt->execute([$targetId, $id]);

    // 4. Удаляем колонку
    $stmt = $db->prepare("DELETE FROM Columns WHERE id = ?");
    $stmt->execute([$id]);

    $db->commit();
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>