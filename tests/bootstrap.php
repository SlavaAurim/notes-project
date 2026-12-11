<?php

declare(strict_types=1);

use Nette\Utils\FileSystem;
use Tester\Assert;
use Tester\Environment;

require dirname(__DIR__) . '/vendor/autoload.php';

Environment::setup();

/**
 * Даёт тесту временную копию проекта с отдельным конфигом, кешем и базой.
 *
 * @param Closure(string): void $test
 */
function withTestProject(Closure $test): void
{
    $source = dirname(__DIR__);
    $project = sys_get_temp_dir() . '/notes-test-' . bin2hex(random_bytes(8));

    try {
        foreach (['app', 'bin', 'vendor', 'www', 'local-router.php', 'config/config.neon', 'config/users.example.neon'] as $path) {
            FileSystem::copy($source . '/' . $path, $project . '/' . $path);
        }
        FileSystem::createDir($project . '/logs');

        $test($project);
    } finally {
        FileSystem::delete($project);
    }
}

/** @return array{code: int, output: string, error: string} */
function runUsersCommand(string $project, string ...$args): array
{
    return runProjectCommand($project, 'bin/users.php', ...$args);
}

/**
 * Запускает CLI-команду во временной копии проекта и собирает оба потока вывода.
 *
 * @return array{code: int, output: string, error: string}
 */
function runProjectCommand(string $project, string $script, string ...$args): array
{
    $process = proc_open(
        [PHP_BINARY, $script, ...$args],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $project,
    );

    if ($process === false) {
        throw new RuntimeException("Не удалось запустить $script.");
    }

    [$stdout, $stderr] = [$pipes[1], $pipes[2]];
    $output = stream_get_contents($stdout);
    $error = stream_get_contents($stderr);
    fclose($stdout);
    fclose($stderr);

    return ['code' => proc_close($process), 'output' => $output, 'error' => $error];
}

function expectUsersCommandSuccess(string $project, string ...$args): string
{
    $result = runUsersCommand($project, ...$args);
    Assert::same(0, $result['code'], $result['error']);
    return $result['output'];
}

/**
 * Запускает встроенный сервер PHP на свободном локальном порту,
 * чтобы HttpAssert отправлял HTTP-запросы к работающему приложению.
 * Передаёт тесту базовый URL сервера и останавливает сервер даже при ошибке теста.
 *
 * @param Closure(string): void $test
 */
function withTestServer(string $project, Closure $test): void
{
    $server = proc_open(
        [PHP_BINARY, '-d', 'short_open_tag=0', '-S', '127.0.0.1:0', '-t', 'www', 'local-router.php'],
        [2 => ['pipe', 'w']],
        $pipes,
        $project,
    );

    if ($server === false) {
        throw new RuntimeException('Не удалось запустить тестовый PHP-сервер.');
    }

    $stderr = $pipes[2];
    try {
        // Сервер сообщает выбранный порт в stderr после успешного запуска.
        stream_set_timeout($stderr, 5);
        $startup = trim((string) fgets($stderr));
        if (!preg_match('~\((http://127\.0\.0\.1:\d+)\) started$~', $startup, $matches)) {
            throw new RuntimeException('Тестовый PHP-сервер не запустился. ' . $startup);
        }

        $test($matches[1]);
    } finally {
        proc_terminate($server);
        fclose($stderr);
        proc_close($server);
    }
}
