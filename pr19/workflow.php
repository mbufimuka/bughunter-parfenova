<?php
declare(strict_types=1);

function workflowBugs(PDO $pdo): array
{
    return $pdo->query(bugSelect() . ' ORDER BY b.bug_id DESC')->fetchAll();
}

function workflowBug(PDO $pdo, int $id): array
{
    $query = $pdo->prepare(bugSelect() . ' WHERE b.bug_id = ?');
    $query->execute([$id]);
    $bug = $query->fetch();
    if (!$bug) { throw new OutOfBoundsException('Дефект не найден.'); }
    return $bug;
}

function allowedStatuses(string $status, string $role): array
{
    $transitions = [
        'New' => ['Review' => 'tester'],
        'Review' => ['Confirmed' => 'tester', 'Rejected' => 'tester'],
        'Confirmed' => ['In Progress' => 'developer'],
        'In Progress' => ['Fixed' => 'developer'],
        'Fixed' => ['Closed' => 'tester', 'In Progress' => 'tester'],
    ];
    return array_keys(array_filter($transitions[$status] ?? [],
        static fn(string $required): bool => $role === 'admin' || $role === $required));
}

function transitionBug(PDO $pdo, array $user, int $id, string $next): void
{
    $pdo->beginTransaction();
    try {
        $bug = workflowBug($pdo, $id);
        $old = $bug['status'];
        if (!in_array($next, allowedStatuses($old, $user['role']), true)) {
            throw new DomainException('Переход статуса запрещён.');
        }
        $update = $pdo->prepare('UPDATE bugs SET status = ? WHERE bug_id = ? AND status = ?');
        $update->execute([$next, $id, $old]);
        if ($update->rowCount() !== 1) { throw new RuntimeException('Статус изменился. Обновите страницу.'); }
        $history = $pdo->prepare('INSERT INTO bug_history (bug_id, changed_by, old_status, new_status) VALUES (?, ?, ?, ?)');
        $history->execute([$id, $user['user_id'], $old, $next]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $error;
    }
}

function addBugComment(PDO $pdo, array $user, int $id, string $body): void
{
    workflowBug($pdo, $id);
    $body = trim($body);
    if ($body === '' || mb_strlen($body, 'UTF-8') > 4000) {
        throw new InvalidArgumentException('Введите комментарий длиной до 4000 символов.');
    }
    $query = $pdo->prepare('INSERT INTO comments (bug_id, user_id, body) VALUES (?, ?, ?)');
    $query->execute([$id, $user['user_id'], $body]);
}

function bugDiscussion(PDO $pdo, int $id): array
{
    $comments = $pdo->prepare('SELECT c.*, u.full_name FROM comments c JOIN users u ON u.user_id = c.user_id
        WHERE c.bug_id = ? ORDER BY c.comment_id');
    $comments->execute([$id]);
    $history = $pdo->prepare('SELECT h.*, u.full_name FROM bug_history h JOIN users u ON u.user_id = h.changed_by
        WHERE h.bug_id = ? ORDER BY h.history_id');
    $history->execute([$id]);
    return [$comments->fetchAll(), $history->fetchAll()];
}
