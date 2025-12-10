<?php
require_once '../includes/config.php';
checkAuth();

$stmt = $db->prepare("
    SELECT 
        t.*,
        p.name as project_name,
        p.id as project_id,
        c.name as column_name,
        GROUP_CONCAT(DISTINCT CONCAT(u_assign.first_name, ' ', u_assign.last_name) SEPARATOR ', ') as assignees,
        u_creator.first_name as creator_first_name,
        u_creator.last_name as creator_last_name
    FROM Tasks t
    LEFT JOIN Projects p ON t.project_id = p.id
    LEFT JOIN Columns c ON t.column_id = c.id
    LEFT JOIN TaskAssignees ta ON t.id = ta.task_id
    LEFT JOIN Users u_assign ON ta.user_id = u_assign.id
    LEFT JOIN Users u_creator ON t.created_by = u_creator.id
    WHERE t.created_by = ? OR ta.user_id = ?
    GROUP BY t.id
    ORDER BY t.due_date IS NULL, t.due_date ASC, t.created_at DESC
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN t.due_date < NOW() THEN 1 ELSE 0 END) as overdue,
        SUM(CASE WHEN t.due_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as due_soon
    FROM Tasks t
    LEFT JOIN TaskAssignees ta ON t.id = ta.task_id
    WHERE t.created_by = ? OR ta.user_id = ?
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$filter = $_GET['filter'] ?? 'all';
$search = $_GET['search'] ?? '';

if ($search) {
    $filteredTasks = array_filter($tasks, function($task) use ($search) {
        return stripos($task['name'], $search) !== false || 
               stripos($task['description'], $search) !== false ||
               stripos($task['project_name'], $search) !== false;
    });
} else {
    $filteredTasks = $tasks;
}

if ($filter === 'overdue') {
    $filteredTasks = array_filter($filteredTasks, function($task) {
        return $task['due_date'] && strtotime($task['due_date']) < time();
    });
} elseif ($filter === 'due_soon') {
    $filteredTasks = array_filter($filteredTasks, function($task) {
        return $task['due_date'] && 
               strtotime($task['due_date']) > time() && 
               strtotime($task['due_date']) <= strtotime('+7 days');
    });
} elseif ($filter === 'my_tasks') {
    $filteredTasks = array_filter($filteredTasks, function($task) {
        $assignees = explode(', ', $task['assignees'] ?? '');
        $userName = $_SESSION['user_name'] ?? '';
        return in_array($userName, $assignees);
    });
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мои задачи | TaskMaster</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .tasks-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-md);
            margin-bottom: var(--space-xl);
        }
        
        .stat-card {
            background: var(--surface);
            border-radius: var(--radius-md);
            padding: var(--space-lg);
            text-align: center;
            border: 1px solid var(--border);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 600;
            margin-bottom: var(--space-sm);
        }
        
        .stat-label {
            color: var(--text-secondary);
            font-size: 0.875rem;
        }
        
        .tasks-filters {
            display: flex;
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
            flex-wrap: wrap;
            align-items: center;
        }
        
        .filter-btn {
            padding: var(--space-sm) var(--space-md);
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            background: var(--background);
            color: var(--text-primary);
            cursor: pointer;
            transition: var(--transition-fast);
        }
        
        .filter-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .filter-btn:hover {
            border-color: var(--primary);
        }
        
        .search-box {
            flex: 1;
            max-width: 300px;
        }
        
        .task-item {
            background: var(--background);
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            padding: var(--space-lg);
            margin-bottom: var(--space-md);
            transition: var(--transition-fast);
        }
        
        .task-item:hover {
            box-shadow: var(--shadow-md);
            border-color: var(--primary-light);
        }
        
        .task-header {
            display: flex;
            justify-content: between;
            align-items: start;
            margin-bottom: var(--space-md);
        }
        
        .task-title {
            font-size: 1.125rem;
            font-weight: 600;
            margin: 0;
            flex: 1;
        }
        
        .task-meta {
            display: flex;
            gap: var(--space-lg);
            color: var(--text-secondary);
            font-size: 0.875rem;
            margin-bottom: var(--space-md);
        }
        
        .task-description {
            color: var(--text-secondary);
            margin-bottom: var(--space-md);
            line-height: 1.5;
        }
        
        .task-actions {
            display: flex;
            gap: var(--space-sm);
            justify-content: flex-end;
        }
        
        .priority-high {
            border-left: 4px solid var(--error);
        }
        
        .priority-medium {
            border-left: 4px solid var(--warning);
        }
        
        .priority-low {
            border-left: 4px solid var(--success);
        }
        
        .overdue {
            background-color: rgba(255, 71, 87, 0.05);
            border-color: var(--error);
        }
        
        .due-soon {
            background-color: rgba(253, 203, 110, 0.05);
            border-color: var(--warning);
        }
        
        .empty-state {
            text-align: center;
            padding: var(--space-xl);
            color: var(--text-secondary);
        }
        
        @media (max-width: 768px) {
            .task-header {
                flex-direction: column;
                gap: var(--space-md);
            }
            
            .task-meta {
                flex-direction: column;
                gap: var(--space-sm);
            }
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <main class="container">
        <div class="page-header">
            <h1>Мои задачи</h1>
        </div>

        <div class="tasks-stats">
            <div class="stat-card">
                <div class="stat-number"><?= $stats['total'] ?? 0 ?></div>
                <div class="stat-label">Всего задач</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: var(--error);"><?= $stats['overdue'] ?? 0 ?></div>
                <div class="stat-label">Просрочено</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: var(--warning);"><?= $stats['due_soon'] ?? 0 ?></div>
                <div class="stat-label">Скоро дедлайн</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= count($filteredTasks) ?></div>
                <div class="stat-label">Показано задач</div>
            </div>
        </div>

        <div class="tasks-filters">
            <a href="?filter=all" class="filter-btn <?= $filter === 'all' ? 'active' : '' ?>">Все задачи</a>
            <a href="?filter=my_tasks" class="filter-btn <?= $filter === 'my_tasks' ? 'active' : '' ?>">Мои задачи</a>
            <a href="?filter=overdue" class="filter-btn <?= $filter === 'overdue' ? 'active' : '' ?>">Просроченные</a>
            <a href="?filter=due_soon" class="filter-btn <?= $filter === 'due_soon' ? 'active' : '' ?>">Скоро дедлайн</a>
            
            <form method="GET" class="search-box" style="display: flex; gap: var(--space-sm);">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                       placeholder="Поиск по задачам..." class="form-control" style="flex: 1;">
                <button type="submit" class="btn btn-primary">Найти</button>
                <?php if ($search): ?>
                    <a href="tasks.php" class="btn btn-outline">Сбросить</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($filteredTasks)): ?>
            <div class="empty-state">
                <h3>Задачи не найдены</h3>
                <p><?= $search ? 'Попробуйте изменить поисковый запрос' : 'Создайте первую задачу в одном из проектов' ?></p>
                <a href="projects.php" class="btn btn-primary">Перейти к проектам</a>
            </div>
        <?php else: ?>
            <div class="tasks-list">
                <?php foreach ($filteredTasks as $task): 
                    $isOverdue = $task['due_date'] && strtotime($task['due_date']) < time();
                    $isDueSoon = $task['due_date'] && 
                                strtotime($task['due_date']) > time() && 
                                strtotime($task['due_date']) <= strtotime('+7 days');
                    $taskClass = $isOverdue ? 'overdue' : ($isDueSoon ? 'due-soon' : '');
                ?>
                    <div class="task-item <?= $taskClass ?>">
                        <div class="task-header">
                            <h3 class="task-title">
                                <a href="task-view.php?id=<?= $task['id'] ?>" style="color: inherit; text-decoration: none;">
                                    <?= htmlspecialchars($task['name']) ?>
                                </a>
                            </h3>
                            <div style="display: flex; gap: var(--space-sm); align-items: center;">
                                <span class="badge <?= $task['column_name'] === 'Готово' ? 'badge-success' : 'badge-secondary' ?>">
                                    <?= htmlspecialchars($task['column_name']) ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="task-meta">
                            <span>
                                <strong>Проект:</strong> 
                                <a href="project-view.php?id=<?= $task['project_id'] ?>"><?= htmlspecialchars($task['project_name']) ?></a>
                            </span>
                            <span>
                                <strong>Статус:</strong> <?= htmlspecialchars($task['column_name']) ?>
                            </span>
                            <?php if ($task['due_date']): ?>
                                <span class="<?= $isOverdue ? 'text-error' : ($isDueSoon ? 'text-warning' : '') ?>">
                                    <strong>Дедлайн:</strong> <?= date('d.m.Y H:i', strtotime($task['due_date'])) ?>
                                </span>
                            <?php endif; ?>
                            <span>
                                <strong>Создатель:</strong> <?= htmlspecialchars($task['creator_first_name'] . ' ' . $task['creator_last_name']) ?>
                            </span>
                        </div>
                        
                        <?php if ($task['description']): ?>
                            <div class="task-description">
                                <?= htmlspecialchars(mb_strimwidth($task['description'], 0, 200, '...')) ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($task['assignees']): ?>
                            <div class="task-meta">
                                <span><strong>Ответственные:</strong> <?= htmlspecialchars($task['assignees']) ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <div class="task-actions">
                            <a href="task-view.php?id=<?= $task['id'] ?>" class="btn btn-outline btn-sm">Подробнее</a>
                            <a href="project-view.php?id=<?= $task['project_id'] ?>" class="btn btn-text btn-sm">В проект</a>
                            <?php if ($task['created_by'] == $_SESSION['user_id']): ?>
                            <a href="task-edit.php?id=<?= $task['id'] ?>" class="btn btn-text btn-sm">Редактировать</a>
                            <a href="task-delete.php?id=<?= $task['id'] ?>" class="btn btn-text btn-sm" style="color: var(--error);">Удалить</a>
                            <?php else: ?>
                            <?php 
                            $isAssignee = in_array($_SESSION['user_name'], explode(', ', $task['assignees'] ?? ''));
                                if ($isAssignee): ?>
                            <a href="task-edit.php?id=<?= $task['id'] ?>" class="btn btn-text btn-sm">Редактировать</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
    
    <?php include '../includes/footer.php'; ?>
    
    <script>
        const style = document.createElement('style');
        style.textContent = `
            .badge {
                padding: 4px 8px;
                border-radius: 12px;
                font-size: 0.75rem;
                font-weight: 500;
            }
            .badge-success {
                background-color: rgba(0, 184, 148, 0.1);
                color: var(--success);
            }
            .badge-secondary {
                background-color: rgba(128, 128, 128, 0.1);
                color: var(--text-secondary);
            }
            .text-error { color: var(--error); }
            .text-warning { color: var(--warning); }
            .btn-sm { padding: 6px 12px; font-size: 0.875rem; height: auto; }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>