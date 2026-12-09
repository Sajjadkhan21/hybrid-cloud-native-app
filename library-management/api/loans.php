<?php

header('Content-Type: application/json');
require_once '../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

try {

    // GET LOAN HISTORY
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

    // ISSUE OR RETURN BOOK
    if ($method === 'POST') {

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $action = $data['action'] ?? '';

        // ISSUE BOOK
        if ($action === 'issue') {

            $bookId = (int)($data['book_id'] ?? 0);
            $memberId = (int)($data['member_id'] ?? 0);
            $dueDate = $data['due_date'] ?? '';

            if ($bookId < 1 || $memberId < 1 || !$dueDate) {
                http_response_code(400);
                echo json_encode([
                    'error' => 'Book, member and due date are required.'
                ]);
                exit;
            }

            $date = DateTime::createFromFormat('Y-m-d', $dueDate);

            if (!$date || $date->format('Y-m-d') !== $dueDate) {
                http_response_code(400);
                echo json_encode([
                    'error' => 'Invalid due date. Use YYYY-MM-DD.'
                ]);
                exit;
            }

            /*
             * One atomic PostgreSQL statement:
             * - checks member exists
             * - checks book is available
             * - increases issued count
             * - creates loan record
             */

            $stmt = $pdo->prepare("
                WITH updated_book AS (
                    UPDATE books
                    SET issued = issued + 1
                    WHERE id = ?
                      AND is_deleted = FALSE
                      AND issued < quantity
                      AND EXISTS (
                          SELECT 1
                          FROM members
                          WHERE id = ?
                      )
                    RETURNING id
                )
                INSERT INTO loans (book_id, member_id, due_date)
                SELECT id, ?, ?
                FROM updated_book
                RETURNING id
            ");

            $stmt->execute([
                $bookId,
                $memberId,
                $memberId,
                $dueDate
            ]);

            $loanId = $stmt->fetchColumn();

            if (!$loanId) {
                http_response_code(409);
                echo json_encode([
                    'error' => 'Book is unavailable, or the member does not exist.'
                ]);
                exit;
            }

            echo json_encode([
                'success' => 1,
                'loan_id' => $loanId
            ]);
            exit;
        }

        // RETURN BOOK
        if ($action === 'return') {

            $loanId = (int)($data['id'] ?? 0);

            $stmt = $pdo->prepare("
                WITH returned_loan AS (
                    UPDATE loans
                    SET returned_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                      AND returned_at IS NULL
                    RETURNING book_id
                ),
                updated_book AS (
                    UPDATE books
                    SET issued = GREATEST(issued - 1, 0)
                    WHERE id IN (
                        SELECT book_id FROM returned_loan
                    )
                    RETURNING id
                )
                SELECT id FROM updated_book
            ");

            $stmt->execute([$loanId]);

            if (!$stmt->fetchColumn()) {
                http_response_code(409);
                echo json_encode([
                    'error' => 'Loan not found or already returned.'
                ]);
                exit;
            }

            echo json_encode(['success' => 1]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Invalid loan action.']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);

} catch (Throwable $e) {

    error_log('Library loans API error: ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'error' => 'Loan operation failed.'
    ]);
}
