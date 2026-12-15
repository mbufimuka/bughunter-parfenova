<?php
declare(strict_types=1);

function visibleBugs(PDO $pdo, array $user): array
{
    $sql = 'SELECT b.bug_id, b.title, b.description, b.status, b.priority,
                   p.name AS project_name, u.full_name AS author_name
            FROM bugs b JOIN projects p ON p.project_id = b.project_id
            JOIN users u ON u.user_id = b.author_id';
    if (!isAdmin($user)) {
        $sql .= ' WHERE b.author_id = :author';
    }
    $sql .= ' ORDER BY b.bug_id DESC';
    $query = $pdo->prepare($sql);
    $query->execute(isAdmin($user) ? [] : ['author' => $user['user_id']]);
    return $query->fetchAll();
}

function createBug(PDO $pdo, array $user, int $project, string $title, string $description): void
{
    if ($project < 1 || trim($title) === '' || mb_strlen($title, 'UTF-8') > 160
        || mb_strlen($description, 'UTF-8') > 4000) {
        throw new InvalidArgumentException('Проверьте проект, название и описание.');
    }
    $exists = $pdo->prepare('SELECT 1 FROM projects WHERE project_id = ?');
    $exists->execute([$project]);
    if (!$exists->fetchColumn()) {
        throw new InvalidArgumentException('Проект не найден.');
    }
    $query = $pdo->prepare('INSERT INTO bugs (project_id, author_id, title, description) VALUES (?, ?, ?, ?)');
    $query->execute([$project, $user['user_id'], trim($title), trim($description)]);
}

function updateStatus(PDO $pdo, array $user, int $bug, string $status): void
{
    if (!isAdmin($user)) {
        throw new DomainException('Недостаточно прав.');
    }
    if (!in_array($status, ['New', 'Assigned', 'In Progress', 'Fixed', 'Closed', 'Reopened'], true)) {
        throw new InvalidArgumentException('Недопустимый статус.');
    }
    $query = $pdo->prepare('UPDATE bugs SET status = ? WHERE bug_id = ?');
    $query->execute([$status, $bug]);
    if ($query->rowCount() === 0) {
        throw new InvalidArgumentException('Дефект не найден.');
    }
}
