<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Ensure PostgreSQL unaccent extension is available for integration tests
if (isset($_ENV['DATABASE_URL']) && str_starts_with($_ENV['DATABASE_URL'], 'postgresql')) {
    try {
        $parts = parse_url($_ENV['DATABASE_URL']);
        if (is_array($parts) && isset($parts['host'], $parts['path'])) {
            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                $parts['host'],
                $parts['port'] ?? 5432,
                ltrim($parts['path'], '/'),
            );
            $pdo = new PDO($dsn, $parts['user'] ?? '', $parts['pass'] ?? '');
            $pdo->exec('CREATE EXTENSION IF NOT EXISTS unaccent');
        }
    } catch (PDOException) {
        // Ignore — unit tests don't need a database
    }
}
