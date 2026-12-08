
<?php



$host = getenv('DB_HOST') ?: '';
$user = getenv('DB_USER') ?: '';
$pass = getenv('DB_PASS') ?: '';
$db   = getenv('DB_NAME') ?: 'neondb';
$port = getenv('DB_PORT') ?: '5432';

$endpoint = getenv('DB_ENDPOINT') ?: 'ep-bitter-night-bi5fhcal-pooler';

if ($host === '' || $user === '' || $pass === '') {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Database configuration is missing.'
    ]);

    exit;
}

try {
    $dsn = "pgsql:host={$host};port={$port};dbname={$db};sslmode=require;options='endpoint={$endpoint}'";

    $pdo = new PDO(
        $dsn,
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    // Use the Expense application's separate schema.
    $pdo->exec('SET search_path TO expense');

} catch (PDOException $e) {

    // Log the actual connection error for debugging.
    error_log('Neon DB connection error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed.'
    ]);

    exit;
}
