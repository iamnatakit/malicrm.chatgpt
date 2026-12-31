<?php
declare(strict_types=1);
namespace App\Database;
use PDO;
final class Connection {
    public static function open(): PDO {
        return new PDO((string)getenv('DATABASE_DSN'), (string)getenv('DATABASE_USER'), (string)getenv('DATABASE_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
        ]);
    }
}
