<?php
declare(strict_types=1);

// Общие стили и навигация практических работ.
function journalTheme(): void
{
    if (!isset($_GET['theme']) || !is_string($_GET['theme'])) {
        return;
    }
    $theme = $_GET['theme'] === 'dark' ? 'dark' : 'light';
    setcookie('bughunter_theme', $theme, ['expires' => time() + 2592000, 'path' => '/', 'samesite' => 'Lax']);
    $query = $_GET;
    unset($query['theme']);
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
        $path = '/';
    }
    header('Location: ' . $path . ($query ? '?' . http_build_query($query) : ''), true, 303);
    exit;
}

function journalDark(): bool
{
    return ($_COOKIE['bughunter_theme'] ?? '') === 'dark';
}

function journalStyles(): void
{
    readfile(__DIR__ . '/journal.css');
}

function journalThemeLink(): void
{
    $query = $_GET;
    $query['theme'] = journalDark() ? 'light' : 'dark';
    echo '<a class="btn sm" href="?' . htmlspecialchars(http_build_query($query), ENT_QUOTES, 'UTF-8') . '">' .
        (journalDark() ? 'Светлая тема' : 'Тёмная тема') . '</a>';
}

function journalNav(?array $user, string $token, int $version): void
{
    echo '<div class="bg" aria-hidden="true"><i></i><i></i><i></i></div>';
    echo '<header class="nav"><a class="logo" href="/">bug<i>.</i>hunter<i>.</i></a><nav class="links" aria-label="Основное меню">';
    if ($user) {
        if ($version >= 19) { echo '<a href="/?page=dashboard">Dashboard</a>'; }
        if ($version >= 16) { echo '<a href="/?page=projects">Проекты</a>'; }
        echo '<a href="/?page=bugs">Дефекты</a>';
        if ($version < 20 || in_array($user['role'], ['tester', 'admin'], true)) {
            echo '<a href="/?page=' . ($version === 15 ? 'create' : 'bug-create') . '">Создать дефект</a>';
        }
    } else {
        echo '<a href="/?page=login">Вход</a><a href="/?page=register">Регистрация</a>';
    }
    echo '</nav><div class="acts">';
    journalThemeLink();
    if ($user) {
        echo '<span class="who">' . htmlspecialchars($user['full_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        echo '<form method="post" action="/?page=logout"><input type="hidden" name="csrf" value="' .
            htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '"><button class="btn sm">Выйти</button></form>';
    }
    echo '</div></header>';
}
