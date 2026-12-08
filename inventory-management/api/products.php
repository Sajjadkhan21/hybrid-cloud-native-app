<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];

function out($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true) ?? [];

if (!is_array($payload)) {
    out(['error' => 'Invalid JSON payload.'], 400);
}

if ($method === 'GET') {
    $q = trim($_GET['q'] ?? '');

    if ($q !== '') {
        $stmt = $pdo->prepare(
            'SELECT * FROM products
             WHERE name ILIKE ? OR sku ILIKE ? OR category ILIKE ?
             ORDER BY id DESC'
        );
        $like = "%{$q}%";
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query('SELECT * FROM products ORDER BY id DESC');
    }

    out($stmt->fetchAll());
}

if ($method === 'POST') {
    foreach (['name', 'sku'] as $key) {
        if (trim((string)($payload[$key] ?? '')) === '') {
            out(['error' => "{$key} is required"], 422);
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO products
            (name, sku, category, quantity, price, low_stock_threshold)
         VALUES (?, ?, ?, ?, ?, ?)
         RETURNING id'
    );

    try {
        $stmt->execute([
            trim($payload['name']),
            trim($payload['sku']),
            trim($payload['category'] ?? ''),
            (int)($payload['quantity'] ?? 0),
            (float)($payload['price'] ?? 0),
            (int)($payload['low_stock_threshold'] ?? 5)
        ]);

        $id = $stmt->fetchColumn();
        out(['success' => true, 'id' => (int)$id], 201);
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {
            out(['error' => 'SKU already exists.'], 409);
        }

        error_log('Product insert failed: ' . $e->getMessage());
        out(['error' => 'Unable to create product.'], 500);
    }
}

if ($method === 'PUT') {
    if (empty($payload['id'])) {
        out(['error' => 'id is required'], 422);
    }

    foreach (['name', 'sku'] as $key) {
        if (trim((string)($payload[$key] ?? '')) === '') {
            out(['error' => "{$key} is required"], 422);
        }
    }

    $stmt = $pdo->prepare(
        'UPDATE products
         SET name = ?, sku = ?, category = ?, quantity = ?,
             price = ?, low_stock_threshold = ?
         WHERE id = ?'
    );

    try {
        $stmt->execute([
            trim($payload['name']),
            trim($payload['sku']),
            trim($payload['category'] ?? ''),
            (int)($payload['quantity'] ?? 0),
            (float)($payload['price'] ?? 0),
            (int)($payload['low_stock_threshold'] ?? 5),
            (int)$payload['id']
        ]);

        out(['success' => true, 'updated' => $stmt->rowCount() > 0]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {
            out(['error' => 'SKU already exists.'], 409);
        }

        error_log('Product update failed: ' . $e->getMessage());
        out(['error' => 'Unable to update product.'], 500);
    }
}

if ($method === 'DELETE') {
    $id = (int)($payload['id'] ?? 0);

    if ($id <= 0) {
        out(['error' => 'id is required'], 422);
    }

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$id]);

    out(['success' => true, 'deleted' => $stmt->rowCount() > 0]);
}

header('Allow: GET, POST, PUT, DELETE');
out(['error' => 'Method not allowed'], 405);
