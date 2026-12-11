<?php

declare(strict_types=1);

use Nette\Utils\FileSystem;

require dirname(__DIR__) . '/vendor/autoload.php';

$path = dirname(__DIR__) . '/data/notes.sqlite';

try {
    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('Включите расширение PHP pdo_sqlite.');
    }

    $schema = FileSystem::read(__DIR__ . '/schema.sql');
    if (file_exists($path) || is_link($path) || !createDatabase($path, $schema)) {
        checkDatabase($path, $schema);
        echo "База SQLite уже инициализирована: $path. Схема проверена." . PHP_EOL;
    } else {
        echo "Создана пустая база SQLite: $path." . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Ошибка инициализации SQLite ($path): " . $e->getMessage() . PHP_EOL);
    exit(1);
}

function createDatabase(string $path, string $schema): bool
{
    $directory = dirname($path);
    FileSystem::createDir($directory);
    $temporaryPath = @tempnam($directory, basename($path) . '.');
    if ($temporaryPath === false) {
        throw new RuntimeException('Не удалось создать временный файл базы.');
    }

    try {
        $database = new PDO('sqlite:' . $temporaryPath);
        $database->exec($schema);
        $database = null;

        // Готовый файл публикуется только если другой процесс ещё не создал базу.
        if (@link($temporaryPath, $path)) {
            return true;
        }
        clearstatcache(true, $path);
        if (file_exists($path) || is_link($path)) {
            return false;
        }

        throw new RuntimeException('Не удалось сохранить файл базы.');
    } finally {
        $database = null;
        FileSystem::delete($temporaryPath);
    }
}

function checkDatabase(string $path, string $schema): void
{
    if (!is_file($path)) {
        throw new RuntimeException('Ожидался файл базы.');
    }

    $options = class_exists(Pdo\Sqlite::class)
        ? [Pdo\Sqlite::ATTR_OPEN_FLAGS => Pdo\Sqlite::OPEN_READONLY]
        : [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY];
    $database = new PDO('sqlite:' . $path, options: $options);
    if ($database->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
        throw new RuntimeException('Проверка целостности базы не прошла.');
    }

    $expected = new PDO('sqlite::memory:');
    $expected->exec($schema);
    $query = "SELECT type, name, tbl_name, sql FROM sqlite_schema WHERE substr(name, 1, 7) <> 'sqlite_' ORDER BY type, name";
    if ($database->query($query)->fetchAll(PDO::FETCH_ASSOC) !== $expected->query($query)->fetchAll(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('Схема базы не соответствует bin/schema.sql.');
    }
}
