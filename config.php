<?php
// Load environment variables from .env.local
function loadEnv($filePath = __DIR__ . '/.env.local')
{
    if (!file_exists($filePath)) {
        die('Error: .env.local file not found at ' . $filePath);
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        // Parse key=value
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Remove quotes if present
            if ((strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) ||
                (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1)
            ) {
                $value = substr($value, 1, -1);
            }

            // Set as environment variable
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

// Load environment variables
loadEnv();

// Get database configuration
$db_config = array(
    'host' => getenv('DB_HOST') ?: 'localhost',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
    'name' => getenv('DB_NAME') ?: 'testdb',
    'port' => getenv('DB_PORT') ?: 3306,
    'debug' => getenv('APP_DEBUG') ?: false,
);

// Database connection function
function getDBConnection($config)
{
    try {
        $conn = new mysqli();

        // Set options
        if (defined('MYSQLI_OPT_CONNECT_TIMEOUT')) {
            @$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
        }

        // Connect
        @$conn->real_connect(
            $config['host'],
            $config['user'],
            $config['pass'],
            $config['name'],
            (int)$config['port']
        );

        if ($conn->connect_error) {
            if ($config['debug']) {
                error_log('DB Connection Error: ' . $conn->connect_error);
            }
            return array('error' => $conn->connect_error);
        }

        // Ping check
        if (!$conn->ping()) {
            @$conn->real_connect(
                $config['host'],
                $config['user'],
                $config['pass'],
                $config['name'],
                (int)$config['port']
            );
        }

        // Set charset
        @$conn->set_charset("utf8mb4");

        return array('connection' => $conn);
    } catch (Exception $e) {
        if ($config['debug']) {
            error_log('DB Exception: ' . $e->getMessage());
        }
        return array('error' => $e->getMessage());
    }
}
