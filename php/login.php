<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json(405, 'error', 'Method not allowed. Use POST.');
}

$input = get_request_input();

$rawIdentifier = $input['identifier'] ?? $input['email'] ?? $input['username'] ?? '';
$rawPassword = $input['password'] ?? '';
$identifier = is_string($rawIdentifier) ? trim($rawIdentifier) : '';
$password = is_string($rawPassword) ? $rawPassword : '';

if ($identifier === '' || $password === '') {
    send_json(400, 'error', 'Email or username and password are required.');
}

try {
    $pdo = get_mysql_pdo();
    $stmt = $pdo->prepare(
        'SELECT id, username, email, password_hash FROM users WHERE email = :email OR username = :username LIMIT 1'
    );
    $stmt->execute([
        ':email' => strtolower($identifier),
        ':username' => $identifier,
    ]);
    $user = $stmt->fetch();
} catch (\Throwable $e) {
    error_log('MySQL login query error: ' . $e->getMessage());
    send_json(500, 'error', 'Database error while verifying credentials.');
}

if (!$user || !password_verify($password, (string) $user['password_hash'])) {
    send_json(401, 'error', 'Invalid credentials.');
}

try {
    $token = bin2hex(random_bytes(32));
    $ttl = get_session_ttl();
    $sessionPayload = json_encode([
        'user_id' => (int) $user['id'],
        'username' => (string) $user['username'],
        'email' => (string) $user['email'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $redis = get_redis_client();
    $redis->setex("session:$token", $ttl, $sessionPayload);
} catch (\Throwable $e) {
    error_log('Redis session creation error: ' . $e->getMessage());
    send_json(500, 'error', 'Failed to create session.');
}

send_json(200, 'success', 'Login successful.', [
    'token' => $token,
    'expires_in' => $ttl,
    'user' => [
        'user_id' => (int) $user['id'],
        'username' => (string) $user['username'],
        'email' => (string) $user['email'],
    ],
]);
