<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getBody(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function validateProduct(array $data): array
{
    $errors = [];

    $name = $data['name'] ?? null;
    $price = $data['price'] ?? null;
    $stock = $data['stock'] ?? 0;

    if (!is_string($name) || strlen(trim($name)) < 1 || strlen(trim($name)) > 100) {
        $errors['name'] = 'Name is required and must be 1-100 characters.';
    }

    if (!is_numeric($price) || is_bool($price) || (float)$price < 0) {
        $errors['price'] = 'Price must be a number >= 0.';
    }

    if (
        !(is_int($stock) || (is_string($stock) && preg_match('/^\d+$/', $stock)))
        || (int)$stock < 0
    ) {
        $errors['stock'] = 'Stock must be an integer >= 0.';
    }

    return $errors;
}

$id = $_GET['id'] ?? null;
$validId = filter_var($id, FILTER_VALIDATE_INT);

switch ($method) {

    case 'GET':

        if ($id === null) {
            $stmt = $pdo->prepare('SELECT * FROM products ORDER BY id ASC');
            $stmt->execute();
            respond(200, $stmt->fetchAll());
        }

        if ($validId === false || $validId < 1) {
            respond(404, ['error' => 'not_found']);
        }

        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$validId]);
        $product = $stmt->fetch();

        if (!$product) {
            respond(404, ['error' => 'not_found']);
        }

        respond(200, $product);
        break;

    case 'POST':

        $data = getBody();
        $errors = validateProduct($data);

        if ($errors) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock) VALUES (?, ?, ?)'
        );

        $stmt->execute([
            trim($data['name']),
            $data['price'],
            (int)($data['stock'] ?? 0)
        ]);

        $newId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$newId]);

        respond(201, $stmt->fetch());
        break;

    case 'PUT':

        if ($validId === false || $validId === null || $validId < 1) {
            respond(404, ['error' => 'not_found']);
        }

        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$validId]);

        if (!$stmt->fetch()) {
            respond(404, ['error' => 'not_found']);
        }

        $data = getBody();
        $errors = validateProduct($data);

        if ($errors) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $stmt = $pdo->prepare(
            'UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?'
        );

        $stmt->execute([
            trim($data['name']),
            $data['price'],
            (int)($data['stock'] ?? 0),
            $validId
        ]);

        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$validId]);

        respond(200, $stmt->fetch());
        break;

    case 'DELETE':

        if ($validId === false || $validId === null || $validId < 1) {
            respond(404, ['error' => 'not_found']);
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$validId]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not_found']);
        }

        respond(200, ['deleted' => true]);
        break;

    default:
        respond(405, ['error' => 'method_not_allowed']);
}
