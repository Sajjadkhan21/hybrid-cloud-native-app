<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';

function out(
    bool $ok,
    string $message = '',
    array $data = [],
    int $status = 200
): void {
    http_response_code($status);

    echo json_encode([
        'success' => $ok,
        'message' => $message,
        'data' => $data
    ]);

    exit;
}

function body(): array
{
    $value = json_decode(file_get_contents('php://input'), true);

    return is_array($value) ? $value : $_POST;
}

function monthRange(string $month): ?array
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        return null;
    }

    $start = DateTimeImmutable::createFromFormat('!Y-m', $month);

    if (!$start) {
        return null;
    }

    $end = $start->modify('+1 month');

    return [
        $start->format('Y-m-d'),
        $end->format('Y-m-d')
    ];
}

$method = $_SERVER['REQUEST_METHOD'];

/* =========================
   GET: Fetch transactions
========================= */

if ($method === 'GET') {

    $month = trim((string)($_GET['month'] ?? ''));
    $search = trim((string)($_GET['search'] ?? ''));

    $range = $month !== '' ? monthRange($month) : null;

    if ($month !== '' && $range === null) {
        out(false, 'Invalid month format. Use YYYY-MM.', [], 422);
    }

    $where = [];
    $params = [];

    if ($range !== null) {
        $where[] = 'transaction_date >= ? AND transaction_date < ?';
        $params[] = $range[0];
        $params[] = $range[1];
    }

    if ($search !== '') {
        $where[] = '(title ILIKE ? OR category ILIKE ? OR notes ILIKE ?)';

        $term = '%' . $search . '%';

        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
    }

    $filter = $where
        ? ' WHERE ' . implode(' AND ', $where)
        : '';

    $stmt = $pdo->prepare(
        "SELECT id, title, amount, type, category,
                transaction_date, notes, created_at
         FROM transactions
         $filter
         ORDER BY transaction_date DESC, id DESC"
    );

    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Calculate income, expenses and balance.
    $sumWhere = '';
    $sumParams = [];

    if ($range !== null) {
        $sumWhere = ' WHERE transaction_date >= ? AND transaction_date < ?';
        $sumParams = $range;
    }

    $sumStmt = $pdo->prepare(
        "SELECT
            COALESCE(
                SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END),
                0
            ) AS income,
            COALESCE(
                SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END),
                0
            ) AS expenses
         FROM transactions
         $sumWhere"
    );

    $sumStmt->execute($sumParams);
    $totals = $sumStmt->fetch();

    $totals['income'] = (float)$totals['income'];
    $totals['expenses'] = (float)$totals['expenses'];
    $totals['balance'] = $totals['income'] - $totals['expenses'];

    // Calculate expense totals by category.
    $categoryWhere = " WHERE type = 'expense'";
    $categoryParams = [];

    if ($range !== null) {
        $categoryWhere .= ' AND transaction_date >= ? AND transaction_date < ?';
        $categoryParams = $range;
    }

    $categoryStmt = $pdo->prepare(
        "SELECT category, SUM(amount) AS total
         FROM transactions
         $categoryWhere
         GROUP BY category
         ORDER BY total DESC"
    );

    $categoryStmt->execute($categoryParams);

    out(true, '', [
        'transactions' => $rows,
        'totals' => $totals,
        'categories' => $categoryStmt->fetchAll()
    ]);
}

/* =========================
   POST: Add or update
========================= */

if ($method === 'POST') {

    $d = body();

    $id = (int)($d['id'] ?? 0);
    $title = trim((string)($d['title'] ?? ''));
    $amount = filter_var($d['amount'] ?? null, FILTER_VALIDATE_FLOAT);
    $type = (string)($d['type'] ?? '');
    $category = trim((string)($d['category'] ?? ''));
    $date = (string)($d['transaction_date'] ?? '');
    $notes = trim((string)($d['notes'] ?? ''));

    $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $validDate = $dateObject && $dateObject->format('Y-m-d') === $date;

    if (
        $title === '' ||
        $amount === false ||
        $amount <= 0 ||
        !in_array($type, ['income', 'expense'], true) ||
        $category === '' ||
        !$validDate
    ) {
        out(
            false,
            'Please enter a title, valid positive amount, type, category and date.',
            [],
            422
        );
    }

    // Update existing transaction.
    if ($id > 0) {

        $stmt = $pdo->prepare(
            "UPDATE transactions
             SET title = ?,
                 amount = ?,
                 type = ?,
                 category = ?,
                 transaction_date = ?,
                 notes = ?
             WHERE id = ?"
        );

        $stmt->execute([
            $title,
            $amount,
            $type,
            $category,
            $date,
            $notes !== '' ? $notes : null,
            $id
        ]);

        if (!$stmt->rowCount()) {

            $check = $pdo->prepare(
                'SELECT id FROM transactions WHERE id = ?'
            );

            $check->execute([$id]);

            if (!$check->fetch()) {
                out(false, 'Transaction not found.', [], 404);
            }
        }

        out(true, 'Transaction updated successfully.');
    }

    // Insert new transaction.
    $stmt = $pdo->prepare(
        "INSERT INTO transactions
         (title, amount, type, category, transaction_date, notes)
         VALUES (?, ?, ?, ?, ?, ?)
         RETURNING id"
    );

    $stmt->execute([
        $title,
        $amount,
        $type,
        $category,
        $date,
        $notes !== '' ? $notes : null
    ]);

    $newId = $stmt->fetchColumn();

    out(
        true,
        'Transaction added successfully.',
        ['id' => (int)$newId],
        201
    );
}

/* =========================
   DELETE: Remove transaction
========================= */

if ($method === 'DELETE') {

    $d = body();

    $id = (int)($d['id'] ?? $_GET['id'] ?? 0);

    if ($id < 1) {
        out(false, 'Invalid transaction.', [], 422);
    }

    $stmt = $pdo->prepare(
        'DELETE FROM transactions WHERE id = ?'
    );

    $stmt->execute([$id]);

    if (!$stmt->rowCount()) {
        out(false, 'Transaction not found.', [], 404);
    }

    out(true, 'Transaction deleted successfully.');
}

header('Allow: GET, POST, DELETE');

out(false, 'Method not allowed.', [], 405);
