
<?php

header('Content-Type: application/json');

require_once '../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

try {

    // GET: Fetch all members
    if ($method === 'GET') {

        $stmt = $pdo->query("
            SELECT *
            FROM members
            ORDER BY id DESC
        ");

        echo json_encode($stmt->fetchAll());
        exit;
    }

    // POST: Add a new member
    if ($method === 'POST') {

        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        if (empty($data['name'])) {
            http_response_code(400);

            echo json_encode([
                'error' => 'Member name is required.'
            ]);

            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO members (name, email, phone)
            VALUES (?, ?, ?)
        ");

        $stmt->execute([
            $data['name'],
            $data['email'] ?? '',
            $data['phone'] ?? ''
        ]);

        echo json_encode(['success' => 1]);
        exit;
    }

    // Unsupported HTTP method
    http_response_code(405);

    echo json_encode([
        'error' => 'Method not allowed.'
    ]);

} catch (PDOException $e) {

    error_log('Library members API error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'error' => 'A database operation failed.'
    ]);
}
