<?php
/**
 * CampusVote - Database Configuration & PDO Connection
 *
 * Centralized database settings for XAMPP (MySQL / MariaDB).
 * Uses PDO with prepared statements enabled and exceptions for error handling.
 */

declare(strict_types=1);

// Prevent leaking PHP errors, paths, or credentials in browser responses
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// Centralized database credentials (default XAMPP settings)
define('DB_HOST', 'localhost');
define('DB_NAME', 'campusvote');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a configured PDO instance for the CampusVote database.
 *
 * @throws RuntimeException When the database connection cannot be established.
 */
function getDatabaseConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        // Log the detailed error server-side without leaking credentials to the user
        error_log('[CampusVote DB Error] ' . $e->getMessage());
        throw new RuntimeException(
            'Unable to connect to the CampusVote database. Please verify that MySQL is running and the database exists.',
            0,
            $e
        );
    }
}
