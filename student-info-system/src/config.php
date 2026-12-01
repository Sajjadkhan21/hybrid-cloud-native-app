<?php
$url = getenv('DATABASE_URL');
if (!$url) {
    die('Database is not configured. Run the container with --env-file .env');
}

$p = parse_url($url);
$dsn = sprintf(
    'pgsql:host=%s;port=%d;dbname=%s;sslmode=require',
    $p['host'],
    $p['port'] ?? 5432,
    ltrim($p['path'], '/')
);

$pdo = new PDO($dsn, urldecode($p['user']), urldecode($p['pass']), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$pdo->exec("CREATE TABLE IF NOT EXISTS students (
    id        SERIAL PRIMARY KEY,
    roll_no   TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    email     TEXT,
    course    TEXT
)");

function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
