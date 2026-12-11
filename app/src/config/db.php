<?php
declare(strict_types=1);

$envFallback = [];
$envFile = __DIR__ . '/env.php';
if (is_file($envFile)) {
    $loaded = require $envFile;
    if (is_array($loaded)) {
        $envFallback = $loaded;
    }
}

$getConfig = static function (string $key, ?string $default = null) use ($envFallback): string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string) $val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string) $_SERVER[$key];
    }
    if (isset($envFallback[$key]) && $envFallback[$key] !== '') {
        return (string) $envFallback[$key];
    }
    if ($default !== null) {
        return $default;
    }
    throw new RuntimeException("Missing database configuration key: {$key}");
};

$dbHost = $getConfig('DB_HOST');
$dbName = $getConfig('DB_NAME');
$dbUser = $getConfig('DB_USER');
$dbPass = $getConfig('DB_PASS', '');

$dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";

$pdo = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

return $pdo;
