<?php
declare(strict_types=1);

function bugSelect(): string
{
    return 'SELECT b.*, p.name AS project_name, u.full_name AS author_name,
                   a.full_name AS assignee_name
            FROM bugs b JOIN projects p ON p.project_id = b.project_id
            JOIN users u ON u.user_id = b.author_id
            LEFT JOIN users a ON a.user_id = b.assignee_id';
}

function listBugCards(PDO $pdo, array $user): array
{
    $sql = bugSelect() . (isAdmin($user) ? '' : ' WHERE b.author_id = ?') . ' ORDER BY b.bug_id DESC';
    $statement = $pdo->prepare($sql);
    $statement->execute(isAdmin($user) ? [] : [$user['user_id']]);
    return $statement->fetchAll();
}

function getBugCard(PDO $pdo, array $user, int $id): array
{
    $statement = $pdo->prepare(bugSelect() . ' WHERE b.bug_id = ?');
    $statement->execute([$id]);
    $bug = $statement->fetch();
    if (!$bug) { throw new OutOfBoundsException('Дефект не найден.'); }
    if (!canManageBug($user, $bug)) { throw new DomainException('Недостаточно прав.'); }
    return $bug;
}

function canManageBug(array $user, array $bug): bool
{
    return isAdmin($user) || ($user['role'] === 'tester' && (int) $user['user_id'] === (int) $bug['author_id']);
}

function saveBugCard(PDO $pdo, array $user, ?int $id, array $data): int
{
    if (!in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
    if ($id !== null) { getBugCard($pdo, $user, $id); }
    $project = filter_var($data['project'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $check = $pdo->prepare('SELECT 1 FROM projects WHERE project_id = ?');
    $check->execute([$project ?: 0]);
    if (!$project || !$check->fetchColumn()) { throw new InvalidArgumentException('Выберите существующий проект.'); }
    $assignee = null;
    if ($data['assignee'] !== '') {
        $assignee = filter_var($data['assignee'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $check = $pdo->prepare('SELECT 1 FROM users WHERE user_id = ?');
        $check->execute([$assignee ?: 0]);
        if (!$assignee || !$check->fetchColumn()) { throw new InvalidArgumentException('Исполнитель не найден.'); }
    }
    foreach (['title' => 160, 'description' => 4000, 'steps' => 4000,
              'expected_result' => 4000, 'actual_result' => 4000] as $key => $limit) {
        $data[$key] = trim($data[$key]);
        if ($data[$key] === '' || mb_strlen($data[$key], 'UTF-8') > $limit) {
            throw new InvalidArgumentException('Заполните все поля карточки в пределах допустимой длины.');
        }
    }
    if (!in_array($data['priority'], ['Low','Medium','High','Critical'], true)) {
        throw new InvalidArgumentException('Недопустимый приоритет.');
    }
    $values = [$project, $assignee, $data['title'], $data['description'], $data['steps'],
        $data['expected_result'], $data['actual_result'], $data['priority']];
    if ($id === null) {
        $statement = $pdo->prepare('INSERT INTO bugs
            (project_id, assignee_id, title, description, steps, expected_result, actual_result, priority, author_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([...$values, $user['user_id']]);
        return (int) $pdo->lastInsertId();
    }
    $statement = $pdo->prepare('UPDATE bugs SET project_id = ?, assignee_id = ?, title = ?,
        description = ?, steps = ?, expected_result = ?, actual_result = ?, priority = ? WHERE bug_id = ?');
    $statement->execute([...$values, $id]);
    return $id;
}
