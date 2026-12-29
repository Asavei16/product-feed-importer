<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected PDO $connection;

    protected function setUp(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/database.php';

        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['charset']
        );

        $server = new PDO(
            $dsn,
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        $server->exec(
            'CREATE DATABASE IF NOT EXISTS product_feed_importer_test
             CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        $this->connection = new PDO(
            $dsn . ';dbname=product_feed_importer_test',
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        $this->connection->exec('DROP TABLE IF EXISTS import_logs');
        $this->connection->exec('DROP TABLE IF EXISTS products');

        $this->connection->exec(
            'CREATE TABLE products (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                sku VARCHAR(100) NOT NULL UNIQUE,
                name VARCHAR(255) NOT NULL,
                price DECIMAL(12, 2) NOT NULL,
                stock INT UNSIGNED NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );

        $this->connection->exec(
            'CREATE TABLE import_logs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                filename VARCHAR(255) NOT NULL,
                total_rows INT UNSIGNED NOT NULL DEFAULT 0,
                imported_rows INT UNSIGNED NOT NULL DEFAULT 0,
                failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(30) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );
    }

    protected function tearDown(): void
    {
        unset($this->connection);
    }
}