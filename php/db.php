<?php

declare(strict_types=1);

ini_set('display_errors', '0');

require_once __DIR__ . '/vendor/autoload.php';

Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();

/**
 * Retrieve an environment variable from $_ENV, $_SERVER, or getenv().
 *
 * @param string $key
 * @param mixed $default
 * @return mixed
 */
function env_val(string $key, $default = null)
{
    if (array_key_exists($key, $_ENV) && $_ENV[$key] !== '' && $_ENV[$key] !== null) {
        return $_ENV[$key];
    }
    if (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== '' && $_SERVER[$key] !== null) {
        return $_SERVER[$key];
    }
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }
    return $default;
}

/**
 * Return a shared PDO instance connected to MySQL.
 */
function get_mysql_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) env_val('MYSQL_HOST', '127.0.0.1');
    $port = (string) env_val('MYSQL_PORT', '3306');
    $dbname = (string) env_val('MYSQL_DATABASE', 'nura_auth');
    $user = (string) env_val('MYSQL_USER', 'nura_user');
    $pass = (string) env_val('MYSQL_PASSWORD', '');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    $sslCa = env_val('MYSQL_SSL_CA', null);
    if (is_string($sslCa) && $sslCa !== '') {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $sslVerify = env_val('MYSQL_SSL_VERIFY', 'true');
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = filter_var($sslVerify, FILTER_VALIDATE_BOOLEAN);
        }
    }

    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

/**
 * Return the MongoDB profiles collection and ensure unique index on mysql_user_id.
 */
function get_mongo_collection(): \MongoDB\Collection
{
    static $collection = null;
    if ($collection instanceof \MongoDB\Collection) {
        return $collection;
    }

    $uri = (string) env_val('MONGO_URI', 'mongodb://127.0.0.1:27017');
    $dbName = (string) env_val('MONGO_DB', 'nura_auth');

    $client = new \MongoDB\Client($uri);
    $collection = $client->selectDatabase($dbName)->selectCollection('profiles');

    try {
        $collection->createIndex(['mysql_user_id' => 1], ['unique' => true]);
    } catch (\MongoDB\Driver\Exception\CommandException $e) {
        error_log('MongoDB ensure index warning: ' . $e->getMessage());
    }

    return $collection;
}

/**
 * Return a shared Predis client supporting REDIS_URL (including rediss:// TLS) or host/port config.
 */
function get_redis_client(): \Predis\Client
{
    static $redis = null;
    if ($redis instanceof \Predis\Client) {
        return $redis;
    }

    $redisUrl = env_val('REDIS_URL', null);
    if (is_string($redisUrl) && $redisUrl !== '') {
        $isTls = stripos($redisUrl, 'rediss://') === 0;
        $options = $isTls ? ['parameters' => ['ssl' => ['verify_peer' => true]]] : [];
        $redis = new \Predis\Client($redisUrl, $options);
        return $redis;
    }

    $host = (string) env_val('REDIS_HOST', '127.0.0.1');
    $port = (int) env_val('REDIS_PORT', 6379);
    $password = env_val('REDIS_PASSWORD', null);
    $tls = filter_var(env_val('REDIS_TLS', 'false'), FILTER_VALIDATE_BOOLEAN);

    $params = [
        'scheme' => $tls ? 'tls' : 'tcp',
        'host' => $host,
        'port' => $port,
    ];

    if (is_string($password) && $password !== '') {
        $params['password'] = $password;
    }

    if ($tls) {
        $params['ssl'] = ['verify_peer' => true];
    }

    $redis = new \Predis\Client($params);
    return $redis;
}

/**
 * Get configured session TTL in seconds.
 */
function get_session_ttl(): int
{
    $ttl = (int) env_val('SESSION_TTL', 86400);
    return $ttl > 0 ? $ttl : 86400;
}

/**
 * Send a standardized JSON response with security headers and exit.
 *
 * @param int $httpCode
 * @param string $status
 * @param string $message
 * @param mixed $data
 */
function send_json(int $httpCode, string $status, string $message, $data = null): void
{
    if (!headers_sent()) {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Cache-Control: no-store');
    }

    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Parse JSON request body or $_POST form parameters seamlessly.
 */
function get_request_input(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return is_array($_POST) ? $_POST : [];
}

/**
 * Safely compute UTF-8 string length.
 */
function str_len_utf8(string $val): int
{
    return function_exists('mb_strlen') ? mb_strlen($val, 'UTF-8') : strlen($val);
}

/**
 * Safely slice a UTF-8 string.
 */
function str_sub_utf8(string $val, int $start, int $length): string
{
    return function_exists('mb_substr')
        ? mb_substr($val, $start, $length, 'UTF-8')
        : substr($val, $start, $length);
}

/**
 * Trim, strip HTML tags and control characters, and enforce max length.
 */
function sanitize_text(?string $val, int $maxLen = 255): string
{
    if ($val === null) {
        return '';
    }
    $cleaned = strip_tags($val);
    $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $cleaned);
    $cleaned = trim($cleaned ?? '');
    if ($maxLen > 0 && str_len_utf8($cleaned) > $maxLen) {
        $cleaned = str_sub_utf8($cleaned, 0, $maxLen);
    }
    return $cleaned;
}

/**
 * Extract Bearer token from Authorization header across Apache/FastCGI/SAPI variants.
 */
function get_bearer_token(): ?string
{
    $candidates = [];

    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $candidates[] = $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $candidates[] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0 && is_string($value)) {
                    $candidates[] = $value;
                }
            }
        }
    }

    foreach ($candidates as $header) {
        if (preg_match('/^\s*Bearer\s+([^\s]+)\s*$/i', (string) $header, $matches)) {
            return $matches[1];
        }
    }

    return null;
}

/**
 * Authenticate the current request via Redis Bearer token.
 * Sends 401 JSON and exits if unauthenticated.
 */
function authenticate_request(): array
{
    $token = get_bearer_token();
    if ($token === null || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
        send_json(401, 'error', 'Authentication required. Missing or invalid bearer token.');
    }

    $token = strtolower($token);

    try {
        $redis = get_redis_client();
        $raw = $redis->get("session:$token");
    } catch (\Throwable $e) {
        error_log('Redis auth lookup failed: ' . $e->getMessage());
        send_json(500, 'error', 'Authentication service temporarily unavailable.');
    }

    if (!is_string($raw) || $raw === '') {
        send_json(401, 'error', 'Session expired or invalid. Please log in again.');
    }

    $session = json_decode($raw, true);
    if (!is_array($session) || empty($session['user_id'])) {
        send_json(401, 'error', 'Invalid session state. Please log in again.');
    }

    return [
        'token' => $token,
        'user_id' => (int) $session['user_id'],
        'username' => (string) ($session['username'] ?? ''),
        'email' => (string) ($session['email'] ?? ''),
    ];
}
