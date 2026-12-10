<?php

declare(strict_types=1);

use Tester\Environment;

require dirname(__DIR__) . '/vendor/autoload.php';

Environment::setup();

/**
 * Запускает встроенный сервер PHP на свободном локальном порту,
 * чтобы HttpAssert отправлял HTTP-запросы к работающему приложению.
 * Передаёт тесту базовый URL сервера и останавливает сервер даже при ошибке теста.
 *
 * @param Closure(string): void $test
 */
function withTestServer(Closure $test): void
{
    $server = proc_open(
        [PHP_BINARY, '-d', 'short_open_tag=0', '-S', '127.0.0.1:0', '-t', 'www', 'local-router.php'],
        [2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
    );
    if ($server === false) {
        throw new RuntimeException('Не удалось запустить тестовый PHP-сервер.');
    }

    $stderr = $pipes[2];
    try {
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
