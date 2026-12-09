<?php

header('Content-Type: application/json');
require_once '../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

try {

    // GET BOOKS
    if ($method === 'GET') {

        $q = '%' . ($_GET['q'] ?? '') . '%';
        $status = $_GET['status'] ?? '';

        $archiveCondition = ($status === 'archived') ? 'TRUE' : 'FALSE';

        $sql = "
            SELECT *,
                   (quantity - issued) AS available
            FROM books
            WHERE is_deleted = $archiveCondition
              AND (
                  title ILIKE ?
                  OR author ILIKE ?
                  OR isbn ILIKE ?
              )
            ORDER BY id DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$q, $q, $q]);

        $books = $stmt->fetchAll();

        if ($status === 'available') {
            $books = array_values(array_filter(
                $books,
                fn($book) => (int)$book['available'] > 0
            ));
        }

        if ($status === 'issued') {
            $books = array_values(array_filter(
                $books,
                fn($book) => (int)$book['issued'] > 0
            ));
        }

        echo json_encode($books);
        exit;
    }

    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    // ADD BOOK OR RESTORE ARCHIVED BOOK
    if ($method === 'POST') {

        if (($_GET['action'] ?? '') === 'restore') {

            $id = (int)($_GET['id'] ?? 0);

            $stmt = $pdo->prepare("
                UPDATE books
                SET is_deleted = FALSE
                WHERE id = ?
                  AND is_deleted = TRUE
            ");

            $stmt->execute([$id]);

            if (!$stmt->rowCount()) {
                http_response_code(404);
                echo json_encode([
                    'error' => 'Archived book not found.'
                ]);
            } else {
                echo json_encode([
                    'success' => 1,
                    'action' => 'restored'
                ]);
            }

            exit;
        }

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

    // UPDATE BOOK
    if ($method === 'PUT') {

        $stmt = $pdo->prepare("
            UPDATE books
            SET title = ?,
                author = ?,
                isbn = ?,
                category = ?,
                quantity = GREATEST(?, issued)
            WHERE id = ?
              AND is_deleted = FALSE
        ");

        $stmt->execute([
            $data['title'] ?? '',
            $data['author'] ?? '',
            $data['isbn'] ?? '',
            $data['category'] ?? '',
            max(1, (int)($data['quantity'] ?? 1)),
            (int)($data['id'] ?? 0)
        ]);

        echo json_encode(['success' => 1]);
        exit;
    }

    // DELETE OR ARCHIVE BOOK
    if ($method === 'DELETE') {

        $id = (int)($_GET['id'] ?? 0);

        $stmt = $pdo->prepare("
            SELECT
                issued,
                EXISTS (
                    SELECT 1
                    FROM loans
                    WHERE loans.book_id = books.id
                ) AS has_history
            FROM books
            WHERE id = ?
              AND is_deleted = FALSE
        ");

        $stmt->execute([$id]);
        $book = $stmt->fetch();

        if (!$book) {
            http_response_code(404);
            echo json_encode(['error' => 'Book not found.']);
            exit;
        }

        if ((int)$book['issued'] > 0) {
            http_response_code(409);
            echo json_encode([
                'error' => 'Return all active loans before archiving this book.'
            ]);
            exit;
        }

        if ($book['has_history']) {

            $stmt = $pdo->prepare("
                UPDATE books
                SET is_deleted = TRUE
                WHERE id = ?
                  AND issued = 0
            ");

            $stmt->execute([$id]);

            echo json_encode([
                'success' => 1,
                'action' => 'archived'
            ]);

        } else {

            $stmt = $pdo->prepare("
                DELETE FROM books
                WHERE id = ?
                  AND issued = 0
            ");

            $stmt->execute([$id]);

            if (!$stmt->rowCount()) {
                http_response_code(409);
                echo json_encode([
                    'error' => 'Book could not be deleted.'
                ]);
            } else {
                echo json_encode([
                    'success' => 1,
                    'action' => 'deleted'
                ]);
            }
        }

        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);

} catch (Throwable $e) {

    error_log('Library books API error: ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'error' => 'A database operation failed.'
    ]);
}
