<?php

declare(strict_types=1);

use Tester\HttpAssert;

require dirname(__DIR__) . '/bootstrap.php';

withTestProject(static function (string $project): void {
    withTestServer($project, static function (string $baseUrl): void {
        foreach (['/', '/notes/', '/notes/25'] as $path) {
            HttpAssert::fetch($baseUrl . $path)
                ->expectCode(200)
                ->expectHeader('X-Powered-By', 'Nette Framework 3')
                ->expectBody(contains: 'id="app"')
                ->expectBody(contains: 'Войти в заметки');
        }

        foreach (['/unknown', '/notes/abc', '/notes/25/edit'] as $path) {
            HttpAssert::fetch($baseUrl . $path)
                ->expectCode(404)
                ->expectBody(contains: 'Страница не найдена')
                ->denyBody(contains: 'id="app"');
        }
    });
});
