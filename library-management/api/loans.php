
<?php

header('Content-Type: application/json');

require_once '../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

try {

    // GET: Fetch all loans with book and member details
    if ($method === 'GET') {

        $stmt = $pdo->query("
            SELECT
                l.*,
                b.title AS book,
                m.name AS member
            FROM loans l
            JOIN books b ON b.id = l.book_id
            JOIN members m ON m.id = l.member_id
            ORDER BY l.id DESC
        ");

        echo json_encode($stmt->fetchAll());
        exit;
    }

    // Only POST is supported for issue and return actions
    if ($method !== 'POST') {
        http_response_code(405);

        echo json_encode([
            'error' => 'Method not allowed.'
        ]);

        exit;
    }

    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    // ISSUE BOOK
    if (($data['action'] ?? '') === 'issue') {

        $bookId = (int)($data['book_id'] ?? 0);
        $memberId = (int)($data['member_id'] ?? 0);
        $dueDate = $data['due_date'] ?? '';

        if ($bookId <= 0 || $memberId <= 0 || $dueDate === '') {
            http_response_code(400);

            echo json_encode([
                'error' => 'Book, member and due date are required.'
            ]);

            exit;
        }

        $pdo->beginTransaction();

        try {

            // Lock the selected book while issuing
            $stmt = $pdo->prepare("
                SELECT quantity, issued
                FROM books
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$bookId]);

            $book = $stmt->fetch();

            if (!$book) {
                throw new Exception('Book not found.');
            }

            if ((int)$book['issued'] >= (int)$book['quantity']) {
                throw new Exception('No available copy.');
            }

            // Create loan record
            $stmt = $pdo->prepare("
                INSERT INTO loans (book_id, member_id, due_date)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $bookId,
                $memberId,
                $dueDate
            ]);

            // Increase issued book count
            $stmt = $pdo->prepare("
                UPDATE books
                SET issued = issued + 1
                WHERE id = ?
            ");

            $stmt->execute([$bookId]);

            $pdo->commit();

            echo json_encode([
                'success' => 1
            ]);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            http_response_code(400);

            echo json_encode([
                'error' => $e->getMessage()
            ]);
        }

        exit;
    }

    // RETURN BOOK
    if (($data['action'] ?? '') === 'return') {

        $loanId = (int)($data['id'] ?? 0);

        if ($loanId <= 0) {
            http_response_code(400);

            echo json_encode([
                'error' => 'Valid loan ID is required.'
            ]);

            exit;
        }

        $pdo->beginTransaction();

        try {

            // Lock the loan record to prevent duplicate returns
            $stmt = $pdo->prepare("
                SELECT book_id
                FROM loans
                WHERE id = ?
                AND returned_at IS NULL
                FOR UPDATE
            ");

            $stmt->execute([$loanId]);

            $loan = $stmt->fetch();

            if (!$loan) {
                throw new Exception('Already returned or loan not found.');
            }

            // Mark loan as returned
            $stmt = $pdo->prepare("
                UPDATE loans
                SET returned_at = CURRENT_TIMESTAMP
                WHERE id = ?
                AND returned_at IS NULL
            ");

            $stmt->execute([$loanId]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('Unable to return this book.');
            }

            // Decrease issued book count
            $stmt = $pdo->prepare("
                UPDATE books
                SET issued = issued - 1
                WHERE id = ?
                AND issued > 0
            ");

            $stmt->execute([$loan['book_id']]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('Book issued count could not be updated.');
            }

            $pdo->commit();

            echo json_encode([
                'success' => 1
            ]);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            http_response_code(400);

            echo json_encode([
                'error' => $e->getMessage()
            ]);
        }

        exit;
    }

    // Invalid action
    http_response_code(400);

    echo json_encode([
        'error' => 'Invalid action. Use issue or return.'
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Library loans API error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'error' => 'A database operation failed.'
    ]);
}
