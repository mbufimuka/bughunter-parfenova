<?php
declare(strict_types=1);

function searchBugs(PDO $pdo, array $input, array $user): array
{
    $read = static function (string $key, string $default = '') use ($input): string {
        if (!isset($input[$key])) { return $default; }
        if (!is_string($input[$key])) { throw new InvalidArgumentException('Некорректный параметр поиска.'); }
        return trim($input[$key]);
    };
    $filters = [
        'q' => $read('q'), 'project' => $read('project'), 'status' => $read('status'),
        'priority' => $read('priority'), 'sort' => $read('sort', 'date'),
        'dir' => $read('dir', 'desc'), 'p' => $read('p', '1'),
    ];
    $statuses = ['New','Review','Confirmed','Rejected','In Progress','Fixed','Closed'];
    $priorities = ['Low','Medium','High','Critical'];
    $sorts = [
        'date' => 'b.created_at',
        'priority' => "CASE b.priority WHEN 'Low' THEN 1 WHEN 'Medium' THEN 2 WHEN 'High' THEN 3 WHEN 'Critical' THEN 4 END",
        'status' => 'b.status',
    ];
    if (mb_strlen($filters['q'], 'UTF-8') > 200
        || ($filters['status'] !== '' && !in_array($filters['status'], $statuses, true))
        || ($filters['priority'] !== '' && !in_array($filters['priority'], $priorities, true))
        || !isset($sorts[$filters['sort']]) || !in_array($filters['dir'], ['asc','desc'], true)) {
        throw new InvalidArgumentException('Проверьте параметры поиска.');
    }
    $page = filter_var($filters['p'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($page === false) { throw new InvalidArgumentException('Некорректная страница.'); }
    $where = $params = [];
    if ($user['role'] === 'developer') {
        $where[] = 'b.assignee_id = ?';
        $params[] = (int) $user['user_id'];
    }
    if ($filters['q'] !== '') {
        $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
        $where[] = "(b.title LIKE ? ESCAPE '!' OR b.description LIKE ? ESCAPE '!' OR b.steps LIKE ? ESCAPE '!')";
        array_push($params, ...array_fill(0, 3, '%' . $literal . '%'));
    }
    if ($filters['project'] !== '') {
        $project = filter_var($filters['project'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($project === false) { throw new InvalidArgumentException('Некорректный проект.'); }
        $where[] = 'b.project_id = ?'; $params[] = $project;
    }
    foreach (['status', 'priority'] as $key) {
        if ($filters[$key] !== '') { $where[] = "b.$key = ?"; $params[] = $filters[$key]; }
    }
    $condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $count = $pdo->prepare('SELECT COUNT(*) FROM bugs b' . $condition);
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $size = 10;
    $pages = max(1, (int) ceil($total / $size));
    $page = min($page, $pages);
    $sql = bugSelect() . $condition . ' ORDER BY ' . $sorts[$filters['sort']] . ' '
        . strtoupper($filters['dir']) . ', b.bug_id DESC LIMIT ? OFFSET ?';
    $query = $pdo->prepare($sql);
    foreach ($params as $i => $value) { $query->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR); }
    $query->bindValue(count($params) + 1, $size, PDO::PARAM_INT);
    $query->bindValue(count($params) + 2, ($page - 1) * $size, PDO::PARAM_INT);
    $query->execute();
    $filters['p'] = (string) $page;
    return [$query->fetchAll(), $filters, $total, $page, $pages];
}

function dashboardStats(PDO $pdo, array $user): array
{
    $scope = $user['role'] === 'developer' ? ' WHERE assignee_id = ?' : '';
    $params = $scope === '' ? [] : [(int) $user['user_id']];
    $run = static function (string $sql) use ($pdo, $scope, $params): PDOStatement {
        $query = $pdo->prepare('WITH visible AS (SELECT * FROM bugs' . $scope . ') ' . $sql);
        $query->execute($params);
        return $query;
    };
    $summary = $run("SELECT COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END), 0) AS closed,
        AVG(CASE priority WHEN 'Low' THEN 1 WHEN 'Medium' THEN 2 WHEN 'High' THEN 3 WHEN 'Critical' THEN 4 END) AS avg_priority
        FROM visible")->fetch();
    return [
        'summary' => $summary,
        'status' => $run('SELECT status AS label, COUNT(*) AS n FROM visible GROUP BY status ORDER BY status')->fetchAll(),
        'priority' => $run('SELECT priority AS label, COUNT(*) AS n FROM visible GROUP BY priority ORDER BY priority')->fetchAll(),
        'project' => $run('SELECT p.name AS label, COUNT(b.bug_id) AS n FROM projects p
            LEFT JOIN visible b ON b.project_id = p.project_id GROUP BY p.project_id, p.name ORDER BY n DESC, p.name')->fetchAll(),
    ];
}
