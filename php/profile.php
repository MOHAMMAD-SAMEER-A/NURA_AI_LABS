<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Fetch and merge user data from MySQL and MongoDB for a given user ID.
 */
function build_merged_profile(int $userId, int $ttl): array
{
    $pdo = get_mysql_pdo();
    $stmt = $pdo->prepare('SELECT id, username, email, created_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $userRow = $stmt->fetch();

    if (!$userRow) {
        send_json(401, 'error', 'User account no longer exists.');
    }

    $collection = get_mongo_collection();
    $doc = $collection->findOne(['mysql_user_id' => $userId]);

    $interests = [];
    if ($doc !== null && isset($doc['interests'])) {
        foreach ($doc['interests'] as $item) {
            $itemStr = trim((string) $item);
            if ($itemStr !== '') {
                $interests[] = $itemStr;
            }
        }
    }

    $updatedAt = null;
    if ($doc !== null && isset($doc['updated_at'])) {
        if ($doc['updated_at'] instanceof \MongoDB\BSON\UTCDateTime) {
            $updatedAt = $doc['updated_at']->toDateTime()->format(DATE_ATOM);
        } elseif (is_string($doc['updated_at'])) {
            $updatedAt = $doc['updated_at'];
        }
    }

    $age = null;
    if ($doc !== null && isset($doc['age']) && $doc['age'] !== null && $doc['age'] !== '') {
        $age = (int) $doc['age'];
    }

    $createdAt = (string) $userRow['created_at'];
    try {
        $createdAt = (new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC')))->format(DATE_ATOM);
    } catch (\Throwable $e) {
        // Keep raw timestamp if parsing fails.
    }

    return [
        'user_id' => (int) $userRow['id'],
        'username' => (string) $userRow['username'],
        'email' => (string) $userRow['email'],
        'created_at' => $createdAt,
        'full_name' => $doc !== null ? (string) ($doc['full_name'] ?? '') : '',
        'age' => $age,
        'bio' => $doc !== null ? (string) ($doc['bio'] ?? '') : '',
        'interests' => $interests,
        'location' => $doc !== null ? (string) ($doc['location'] ?? '') : '',
        'updated_at' => $updatedAt,
        'session_ttl' => $ttl,
    ];
}

/**
 * Revoke the active Redis session token and send logout JSON response.
 */
function handle_logout(): void
{
    $auth = authenticate_request();

    try {
        $redis = get_redis_client();
        $redis->del(["session:{$auth['token']}"]);
    } catch (\Throwable $e) {
        error_log('Redis logout error: ' . $e->getMessage());
        send_json(500, 'error', 'Failed to end session.');
    }

    send_json(200, 'success', 'Logged out successfully.', null);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'DELETE') {
    handle_logout();
}

if ($method === 'GET') {
    $auth = authenticate_request();
    $ttl = get_session_ttl();

    try {
        $redis = get_redis_client();
        $redis->expire("session:{$auth['token']}", $ttl);
        $profile = build_merged_profile($auth['user_id'], $ttl);
    } catch (\Throwable $e) {
        error_log('Profile fetch error: ' . $e->getMessage());
        send_json(500, 'error', 'Failed to retrieve profile.');
    }

    send_json(200, 'success', 'Profile retrieved successfully.', $profile);
}

if ($method === 'POST' || $method === 'PUT') {
    $input = get_request_input();
    $actionRaw = $input['action'] ?? $_GET['action'] ?? '';
    $action = is_string($actionRaw) ? strtolower(trim($actionRaw)) : '';

    if ($action === 'logout') {
        handle_logout();
    }

    $auth = authenticate_request();

    $setFields = [
        'mysql_user_id' => $auth['user_id'],
        'updated_at' => new \MongoDB\BSON\UTCDateTime(),
    ];

    if (array_key_exists('full_name', $input)) {
        if ($input['full_name'] !== null && !is_string($input['full_name'])) {
            send_json(400, 'error', 'Full name must be a string.');
        }
        $rawFullName = sanitize_text($input['full_name'] ?? '', 101);
        if (str_len_utf8($rawFullName) > 100) {
            send_json(400, 'error', 'Full name must be 100 characters or fewer.');
        }
        $setFields['full_name'] = $rawFullName;
    }

    if (array_key_exists('age', $input)) {
        $rawAge = $input['age'];
        if ($rawAge === null || $rawAge === '') {
            $setFields['age'] = null;
        } elseif (!is_int($rawAge) && !is_string($rawAge)) {
            send_json(400, 'error', 'Age must be an integer between 13 and 120.');
        } else {
            $ageStr = is_int($rawAge) ? (string) $rawAge : trim($rawAge);
            if (!preg_match('/^\d+$/', $ageStr)) {
                send_json(400, 'error', 'Age must be an integer between 13 and 120.');
            }
            $ageInt = (int) $ageStr;
            if ($ageInt < 13 || $ageInt > 120) {
                send_json(400, 'error', 'Age must be an integer between 13 and 120.');
            }
            $setFields['age'] = $ageInt;
        }
    }

    if (array_key_exists('bio', $input)) {
        if ($input['bio'] !== null && !is_string($input['bio'])) {
            send_json(400, 'error', 'Bio must be a string.');
        }
        $rawBio = sanitize_text($input['bio'] ?? '', 501);
        if (str_len_utf8($rawBio) > 500) {
            send_json(400, 'error', 'Bio must be 500 characters or fewer.');
        }
        $setFields['bio'] = $rawBio;
    }

    if (array_key_exists('location', $input)) {
        if ($input['location'] !== null && !is_string($input['location'])) {
            send_json(400, 'error', 'Location must be a string.');
        }
        $rawLocation = sanitize_text($input['location'] ?? '', 101);
        if (str_len_utf8($rawLocation) > 100) {
            send_json(400, 'error', 'Location must be 100 characters or fewer.');
        }
        $setFields['location'] = $rawLocation;
    }

    if (array_key_exists('interests', $input)) {
        $rawInterests = $input['interests'];
        if ($rawInterests === null) {
            $items = [];
        } elseif (is_string($rawInterests)) {
            $items = explode(',', $rawInterests);
        } elseif (is_array($rawInterests)) {
            $items = $rawInterests;
        } else {
            send_json(400, 'error', 'Interests must be an array or comma-separated string.');
        }

        $cleanInterests = [];
        $seen = [];
        foreach ($items as $item) {
            if (is_array($item) || is_object($item)) {
                send_json(400, 'error', 'Each interest must be a text value.');
            }
            $cleaned = sanitize_text((string) $item, 41);
            if ($cleaned === '') {
                continue;
            }
            if (str_len_utf8($cleaned) > 40) {
                send_json(400, 'error', 'Each interest must be 40 characters or fewer.');
            }
            $dedupKey = function_exists('mb_strtolower') ? mb_strtolower($cleaned, 'UTF-8') : strtolower($cleaned);
            if (isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;
            $cleanInterests[] = $cleaned;
            if (count($cleanInterests) > 20) {
                send_json(400, 'error', 'You can specify at most 20 interests.');
            }
        }
        $setFields['interests'] = $cleanInterests;
    }

    $defaultInsertFields = [
        'full_name' => '',
        'age' => null,
        'bio' => '',
        'interests' => [],
        'location' => '',
    ];
    $setOnInsert = [];
    foreach ($defaultInsertFields as $key => $defaultValue) {
        if (!array_key_exists($key, $setFields)) {
            $setOnInsert[$key] = $defaultValue;
        }
    }

    $updateDoc = ['$set' => $setFields];
    if (!empty($setOnInsert)) {
        $updateDoc['$setOnInsert'] = $setOnInsert;
    }

    $ttl = get_session_ttl();

    try {
        $collection = get_mongo_collection();
        $collection->updateOne(
            ['mysql_user_id' => $auth['user_id']],
            $updateDoc,
            ['upsert' => true]
        );

        $redis = get_redis_client();
        $redis->expire("session:{$auth['token']}", $ttl);

        $profile = build_merged_profile($auth['user_id'], $ttl);
    } catch (\Throwable $e) {
        error_log('Profile update error: ' . $e->getMessage());
        send_json(500, 'error', 'Failed to update profile.');
    }

    send_json(200, 'success', 'Profile updated successfully.', $profile);
}

send_json(405, 'error', 'Method not allowed. Use GET, POST, PUT, or DELETE.');
