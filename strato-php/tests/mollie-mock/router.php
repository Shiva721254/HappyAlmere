<?php
declare(strict_types=1);

/**
 * Minimal local test double of the Mollie Payments API v2 (TEST USE ONLY, never deployed).
 * Run: php -S 0.0.0.0:8080 router.php. State lives in a JSON file in the system temp dir.
 *
 *   POST /v2/payments                     create payment (status "open"), returns 201
 *   GET  /v2/payments/{id}                read payment
 *   POST /_test/payments/{id}             test control: set status, amount value, amountRefunded, amountChargedBack and/or 'http' (answer reads with that error)
 *   GET  /checkout/{id}                   stand-in for Mollie's hosted checkout page
 */

$store = sys_get_temp_dir() . '/mollie-mock-payments.json';
$payments = is_file($store) ? (json_decode((string) file_get_contents($store), true) ?: []) : [];
$save = static function (array $p) use ($store): void {
    file_put_contents($store, json_encode($p), LOCK_EX);
};
$json = static function (int $code, array $body): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
};

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (str_starts_with($path, '/v2/')) {
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer test_[A-Za-z0-9]{20,}$/', $auth)) {
        $json(401, ['status' => 401, 'title' => 'Unauthorized Request']);
    }
}

if ($method === 'POST' && $path === '/v2/payments') {
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in) || !preg_match('/^\d+\.\d{2}$/', (string) ($in['amount']['value'] ?? ''))
        || empty($in['description']) || empty($in['redirectUrl'])) {
        $json(422, ['status' => 422, 'title' => 'Unprocessable Entity']);
    }
    $id = 'tr_' . bin2hex(random_bytes(5));
    $payments[$id] = [
        'resource' => 'payment', 'id' => $id, 'mode' => 'test', 'status' => 'open',
        'amount' => $in['amount'], 'description' => $in['description'],
        'redirectUrl' => $in['redirectUrl'], 'webhookUrl' => $in['webhookUrl'] ?? null,
        'metadata' => $in['metadata'] ?? null,
        '_links' => ['checkout' => ['href' => 'http://127.0.0.1:8090/checkout/' . $id, 'type' => 'text/html']],
    ];
    $save($payments);
    $json(201, $payments[$id]);
}

if (preg_match('#^/v2/payments/(tr_[A-Za-z0-9]+)$#', $path, $m) && $method === 'GET') {
    if (!empty($payments[$m[1]]['_http'])) {
        $json((int) $payments[$m[1]]['_http'], ['status' => (int) $payments[$m[1]]['_http'], 'title' => 'Test error']);
    }
    isset($payments[$m[1]]) ? $json(200, $payments[$m[1]]) : $json(404, ['status' => 404, 'title' => 'Not Found']);
}

if (preg_match('#^/_test/payments/(tr_[A-Za-z0-9]+)$#', $path, $m) && $method === 'POST') {
    if (!isset($payments[$m[1]])) {
        $json(404, ['status' => 404]);
    }
    if (!empty($_POST['status'])) {
        $payments[$m[1]]['status'] = (string) $_POST['status'];
        if ($payments[$m[1]]['status'] !== 'open') {
            unset($payments[$m[1]]['_links']['checkout']);
        }
    }
    if (!empty($_POST['value'])) {
        $payments[$m[1]]['amount']['value'] = (string) $_POST['value'];
    }
    foreach (['amountRefunded', 'amountChargedBack'] as $field) {
        if (!empty($_POST[$field])) {
            $payments[$m[1]][$field] = ['currency' => 'EUR', 'value' => (string) $_POST[$field]];
        }
    }
    if (isset($_POST['http'])) {
        $payments[$m[1]]['_http'] = (int) $_POST['http'];
    }
    $save($payments);
    $json(200, $payments[$m[1]]);
}

if (preg_match('#^/checkout/(tr_[A-Za-z0-9]+)$#', $path, $m)) {
    header('Content-Type: text/plain');
    echo 'Mollie test checkout for ' . $m[1];
    exit;
}

$json(404, ['status' => 404, 'title' => 'Not Found']);
