<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';

$passed = 0;
$failed = 0;
function check(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        if ($test() !== true) {
            throw new RuntimeException('Условие не выполнено');
        }
        ++$passed;
        echo "[OK] $name\n";
    } catch (Throwable $error) {
        ++$failed;
        echo "[FAIL] $name: {$error->getMessage()}\n";
    }
}
function rejects(callable $operation): bool
{
    try {
        $operation();
        return false;
    } catch (PDOException $error) {
        return $error->getCode() === '23000';
    }
}

$pdo = connectDatabase(':memory:');
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
$pdo->exec("INSERT INTO users (full_name,email,password_hash) VALUES ('Тест','test@example.test','test-hash')");
$pdo->exec("INSERT INTO projects (code,name) VALUES ('T1','Тестовый проект')");
$pdo->exec("INSERT INTO bugs (project_id,author_id,title) VALUES (1,1,'Ошибка 100%')");

check('Внешние ключи включены', fn() => (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() === 1);
check('Выборка объединяет три таблицы', fn() => count(findBugs($pdo)) === 1 && findBugs($pdo)[0]['project_name'] === 'Тестовый проект');
check('Статус и приоритет по умолчанию', fn() => findBugs($pdo)[0]['status'] === 'New' && findBugs($pdo)[0]['priority'] === 'Medium');
check('Email уникален', fn() => rejects(fn() => $pdo->exec("INSERT INTO users (full_name,email,password_hash) VALUES ('Другой','test@example.test','hash')")));
check('Обязательный автор', fn() => rejects(fn() => $pdo->exec("INSERT INTO bugs (project_id,author_id,title) VALUES (1,NULL,'Ошибка')")));
check('Несуществующий проект отклоняется', fn() => rejects(fn() => $pdo->exec("INSERT INTO bugs (project_id,author_id,title) VALUES (999,1,'Ошибка')")));
check('Несуществующий автор отклоняется', fn() => rejects(fn() => $pdo->exec("INSERT INTO bugs (project_id,author_id,title) VALUES (1,999,'Ошибка')")));
check('Недопустимый статус отклоняется', fn() => rejects(fn() => $pdo->exec("UPDATE bugs SET status='Unknown' WHERE bug_id=1")));
check('Недопустимый приоритет отклоняется', fn() => rejects(fn() => $pdo->exec("UPDATE bugs SET priority='Urgent' WHERE bug_id=1")));
check('Пустое название отклоняется', fn() => rejects(fn() => $pdo->exec("INSERT INTO bugs (project_id,author_id,title) VALUES (1,1,'  ')")));
check('Проект с дефектом нельзя удалить', fn() => rejects(fn() => $pdo->exec('DELETE FROM projects WHERE project_id=1')));
check('Процент ищется буквально', fn() => count(findBugs($pdo, '100%')) === 1 && count(findBugs($pdo, '_')) === 0);
check('SQL в поиске остаётся данными', fn() => count(findBugs($pdo, "' OR 1=1 --")) === 0);

echo "Успешно $passed, ошибок $failed\n";
exit($failed === 0 ? 0 : 1);
