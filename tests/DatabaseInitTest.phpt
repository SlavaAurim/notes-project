<?php

declare(strict_types=1);

use Nette\Utils\FileSystem;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

withTestProject(static function (string $project): void {
    $databasePath = realpath($project) . '/data/notes.sqlite';
    $initialize = static fn (): array => runProjectCommand($project, 'bin/init-db.php');

    // Первый запуск создаёт файл SQLite с пустой таблицей заметок.
    $result = $initialize();
    Assert::same(0, $result['code'], $result['error']);
    Assert::contains($databasePath, $result['output']);
    Assert::true(is_file($databasePath));

    $database = new PDO('sqlite:' . $databasePath);
    Assert::same(0, (int) $database->query('SELECT COUNT(*) FROM notes')->fetchColumn());

    // Добавляем запись, чтобы проверить её сохранность при повторном запуске.
    $note = [
        'user_id' => 42,
        'title' => 'Ёлка',
        'content' => 'Строка для проверки сохранения',
        'color' => 'default',
        'external_url' => null,
        'created_at' => '2026-12-11T00:00:00Z',
        'updated_at' => '2026-12-11T00:00:00Z',
    ];
    $insert = $database->prepare(
        'INSERT INTO notes (user_id, title, content, color, external_url, created_at, updated_at)
        VALUES (:user_id, :title, :content, :color, :external_url, :created_at, :updated_at)',
    );
    $insert->execute($note);
    $id = (int) $database->lastInsertId();
    $insert = $database = null;

    // Повторный запуск проходит успешно и оставляет файл и запись прежними.
    $originalHash = hash_file('sha256', $databasePath);
    $result = $initialize();
    Assert::same(0, $result['code'], $result['error']);
    Assert::same($originalHash, hash_file('sha256', $databasePath));

    $database = new PDO('sqlite:' . $databasePath);
    Assert::same(['id' => $id] + $note + ['search_title' => '', 'search_content' => ''],
        $database->query('SELECT * FROM notes')->fetch(PDO::FETCH_ASSOC),
    );

    // Отсутствующий индекс приводит к ошибке схемы. Содержимое файла сохраняется.
    $database->exec('DROP INDEX notes_user_updated');
    $database = null;
    $incompatibleHash = hash_file('sha256', $databasePath);
    $result = $initialize();
    Assert::same(1, $result['code']);
    Assert::contains('Схема базы не соответствует', $result['error']);
    Assert::contains($databasePath, $result['error']);
    Assert::same($incompatibleHash, hash_file('sha256', $databasePath));

    // Для повреждённого файла команда сообщает об ошибке SQLite и оставляет его на месте.
    $corrupted = 'Повреждённый файл';
    FileSystem::write($databasePath, $corrupted);
    $result = $initialize();
    Assert::same(1, $result['code']);
    Assert::contains('Ошибка инициализации SQLite', $result['error']);
    Assert::same($corrupted, FileSystem::read($databasePath));
});
