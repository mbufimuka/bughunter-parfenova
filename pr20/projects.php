<?php
declare(strict_types=1);

function listProjects(PDO $pdo): array
{
    return $pdo->query(
        'SELECT p.*, u.full_name AS owner_name,
                (SELECT COUNT(*) FROM bugs b WHERE b.project_id = p.project_id) AS bug_count
         FROM projects p LEFT JOIN users u ON u.user_id = p.owner_id
         ORDER BY p.project_id DESC'
    )->fetchAll();
}

function getProject(PDO $pdo, int $id): array
{
    $query = $pdo->prepare(
        'SELECT p.*, u.full_name AS owner_name,
                (SELECT COUNT(*) FROM bugs b WHERE b.project_id = p.project_id) AS bug_count
         FROM projects p LEFT JOIN users u ON u.user_id = p.owner_id WHERE p.project_id = ?'
    );
    $query->execute([$id]);
    $project = $query->fetch();
    if (!$project) {
        throw new OutOfBoundsException('Проект не найден.');
    }
    return $project;
}

function canManageProject(array $user, array $project): bool
{
    return isAdmin($user) || ($user['role'] === 'tester' && $project['owner_id'] !== null && (int) $project['owner_id'] === (int) $user['user_id']);
}

function projectFields(string $code, string $name, string $description): array
{
    $code = strtoupper(trim($code));
    $name = trim($name);
    $description = trim($description);
    if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/D', $code)
        || $name === '' || mb_strlen($name, 'UTF-8') > 120 || mb_strlen($description, 'UTF-8') > 2000) {
        throw new InvalidArgumentException('Код: 2–20 латинских букв, цифр или дефисов. Название: до 120 символов, описание: до 2000.');
    }
    return [$code, $name, $description];
}

function saveProject(PDO $pdo, array $user, ?int $id, string $code, string $name, string $description): int
{
    if (!in_array($user['role'], ['tester', 'admin'], true)) { throw new DomainException('Недостаточно прав.'); }
    [$code, $name, $description] = projectFields($code, $name, $description);
    if ($id !== null && !canManageProject($user, getProject($pdo, $id))) {
        throw new DomainException('Недостаточно прав.');
    }
    try {
        if ($id === null) {
            $query = $pdo->prepare('INSERT INTO projects (code, name, description, owner_id) VALUES (?, ?, ?, ?)');
            $query->execute([$code, $name, $description, $user['user_id']]);
            return (int) $pdo->lastInsertId();
        }
        $query = $pdo->prepare('UPDATE projects SET code = ?, name = ?, description = ? WHERE project_id = ?');
        $query->execute([$code, $name, $description, $id]);
        return $id;
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            throw new InvalidArgumentException('Код проекта уже используется.');
        }
        throw $error;
    }
}

function deleteProject(PDO $pdo, array $user, int $id): void
{
    $project = getProject($pdo, $id);
    if (!canManageProject($user, $project)) {
        throw new DomainException('Недостаточно прав.');
    }
    // Условие проверяется в самом DELETE. FK дополнительно защищает от гонки.
    $query = $pdo->prepare(
        'DELETE FROM projects WHERE project_id = :id
         AND NOT EXISTS (SELECT 1 FROM bugs WHERE project_id = :id)'
    );
    $query->execute(['id' => $id]);
    if ($query->rowCount() !== 1) {
        throw new InvalidArgumentException('Проект с дефектами удалить нельзя.');
    }
}
