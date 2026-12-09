
<?php

// ==========================================
// PINOYDEX DATABASE CONNECTION
// Local XAMPP + TiDB Cloud
// ==========================================

// Database configuration
$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'pinoydex';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') ?: '';
$port = getenv('DB_PORT') ?: '3306';

// Optional SSL certificate
$sslCa = getenv('DB_SSL_CA') ?: '';

try {

    // PDO connection options
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ];

    // Enable certificate verification for cloud connection
    if ($sslCa !== '') {

        if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
            throw new RuntimeException(
                'PDO MySQL SSL support is not available.'
            );
        }

        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;

        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    // Establish database connection
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

    $conn = new PDO(
        $dsn,
        $username,
        $password,
        $options
    );

} catch (Throwable $e) {

    error_log(
        "PinoyDex Database Error: " . $e->getMessage()
    );

    die(
        "Database connection failed. Please check the database configuration."
    );
}
