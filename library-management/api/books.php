<?php

header('Content-Type: application/json');

require_once '../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

try {

    if ($method === 'GET') {

        $q = '%' . ($_GET['q'] ?? '') . '%';

        $sql = "
            SELECT *,
                   (quantity - issued) AS available
            FROM books
            WHERE (
                title ILIKE ?
                OR author ILIKE ?
                OR isbn ILIKE ?
            )
            ORDER BY id DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$q, $q, $q]);

        $books = $stmt->fetchAll();

        $status = $_GET['status'] ?? '';

        if ($status === 'available') {
            $books = array_values(array_filter(
                $books,
                fn($book) => $book['available'] > 0
            ));
        }

        if ($status === 'issued') {
            $books = array_values(array_filter(
                $books,
                fn($book) => $book['issued'] > 0
            ));
        }

        echo json_encode($books);
        exit;
    }

    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    if ($method === 'POST') {

        $stmt = $pdo->prepare("
            INSERT INTO books
            (title, author, isbn, category, quantity)
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $data['title'] ?? '',
            $data['author'] ?? '',
            $data['isbn'] ?? '',
            $data['category'] ?? '',
            max(1, (int)($data['quantity'] ?? 1))
        ]);

        echo json_encode(['success' => 1]);
        exit;
    }

    if ($method === 'PUT') {

        $stmt = $pdo->prepare("
            UPDATE books
            SET title = ?,
                author = ?,
                isbn = ?,
                category = ?,
                quantity = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $data['title'] ?? '',
            $data['author'] ?? '',
            $data['isbn'] ?? '',
            $data['category'] ?? '',
            (int)($data['quantity'] ?? 1),
            (int)($data['id'] ?? 0)
        ]);

        echo json_encode(['success' => 1]);
        exit;
    }

    if ($method === 'DELETE') {

        $id = (int)($_GET['id'] ?? 0);

        $stmt = $pdo->prepare("
            DELETE FROM books
            WHERE id = ?
            AND issued = 0
        ");

        $stmt->execute([$id]);

        if (!$stmt->rowCount()) {
            http_response_code(409);
            echo json_encode([
                'error' => 'Cannot delete a book with active loans or a book that does not exist.'
            ]);
        } else {
            echo json_encode(['success' => 1]);
        }

        exit;
    }

    http_response_code(405);

    echo json_encode([
        'error' => 'Method not allowed.'
    ]);

} catch (PDOException $e) {

    error_log('Library books API error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'error' => 'A database operation failed.'
    ]);
}
