<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    send_json(405, 'error', 'Method not allowed. Use POST.');
}

$input = get_request_input();

$username = is_string($input['username'] ?? null) ? trim($input['username']) : '';
$email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
    send_json(400, 'error', 'Username must be 3-30 characters using only letters, numbers, and underscores.');
}

if ($email === '' || str_len_utf8($email) > 120 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    send_json(400, 'error', 'Please provide a valid email address (max 120 characters).');
}

if (strlen($password) < 8 || strlen($password) > 128 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    send_json(400, 'error', 'Password must be at least 8 characters and include at least one letter and one number.');
}

try {
    $pdo = get_mysql_pdo();

    $checkStmt = $pdo->prepare('SELECT username, email FROM users WHERE username = :username OR email = :email LIMIT 1');
    $checkStmt->execute([
        ':username' => $username,
        ':email' => $email,
    ]);
    $existing = $checkStmt->fetch();

    if ($existing) {
        if (strcasecmp((string) $existing['email'], $email) === 0) {
            send_json(409, 'error', 'An account with this email already exists.');
        }
        send_json(409, 'error', 'This username is already taken.');
    }

    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    if ($passwordHash === false) {
        send_json(500, 'error', 'Failed to secure password.');
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO users (username, email, password_hash) VALUES (:username, :email, :password_hash)'
    );
    $insertStmt->execute([
        ':username' => $username,
        ':email' => $email,
        ':password_hash' => $passwordHash,
    ]);
    $userId = (int) $pdo->lastInsertId();
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        send_json(409, 'error', 'Username or email already exists.');
    }
    error_log('MySQL registration error: ' . $e->getMessage());
    send_json(500, 'error', 'Database error while creating account.');
} catch (\Throwable $e) {
    error_log('Registration error: ' . $e->getMessage());
    send_json(500, 'error', 'Unexpected error while creating account.');
}

try {
    $collection = get_mongo_collection();
    $collection->insertOne([
        'mysql_user_id' => $userId,
        'full_name' => '',
        'age' => null,
        'bio' => '',
        'interests' => [],
        'location' => '',
        'updated_at' => new \MongoDB\BSON\UTCDateTime(),
    ]);
} catch (\Throwable $e) {
    try {
        $rollbackStmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
        $rollbackStmt->execute([':id' => $userId]);
    } catch (\Throwable $rollbackError) {
        error_log('MySQL rollback failed after MongoDB error: ' . $rollbackError->getMessage());
    }
    error_log('MongoDB profile initialization error: ' . $e->getMessage());
    send_json(500, 'error', 'Failed to initialize user profile. Please try again.');
}

send_json(201, 'success', 'Account created successfully.', [
    'user_id' => $userId,
    'username' => $username,
    'email' => $email,
]);
