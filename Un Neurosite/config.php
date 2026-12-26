<?php
declare(strict_types=1);

/**
 * Shared server-side configuration for the contact form and its admin panel.
 * Set these environment variables in the web-server configuration; never put
 * production credentials in files served by the website.
 */
function neurobotixPdo(): PDO
{
    $host = getenv('NEUROBOTIX_DB_HOST') ?: 'localhost';
    $database = getenv('NEUROBOTIX_DB_NAME') ?: 'neurobotix_contact';
    $username = getenv('NEUROBOTIX_DB_USER');
    $password = getenv('NEUROBOTIX_DB_PASSWORD');

    if ($username === false || $username === '') {
        throw new RuntimeException('Database credentials are not configured.');
    }

    return new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        $password === false ? '' : $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function neurobotixEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function neurobotixLog(Throwable $error): void
{
    error_log('[Neurobotix contact] ' . $error->getMessage());
}

