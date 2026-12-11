<?php

declare(strict_types=1);

use App\Note\NoteColor;
use Tester\Assert;
use Tester\HttpAssert;

require __DIR__ . '/bootstrap.php';

withTestProject(static function (string $project): void {
    withTestServer($project, static function (string $baseUrl): void {
        // Все адреса SPA доступны при прямом переходе, в том числе без сессии.
        foreach (['/', '/notes', '/notes/', '/notes/new', '/notes/25'] as $path) {
            HttpAssert::fetch($baseUrl . $path)
                ->expectCode(200)
                ->expectHeader('X-Powered-By', 'Nette Framework 3')
                ->expectBody(contains: 'id="app"')
                ->expectBody(contains: 'Войти в заметки')
                ->expectBody(static function (string $html): bool {
                    // Палитра в HTML должна совпадать с палитрой NoteColor.
                    Assert::same(1, preg_match('~<script id="note-colors" type="application/json">(.*?)</script>~s', $html, $matches));
                    Assert::same(NoteColor::options(), json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR));
                    return true;
                });
        }

        // Неизвестные адреса и неверные пути заметок открывают страницу ошибки 404.
        foreach (['/unknown', '/notes/0', '/notes/abc', '/notes/25/edit'] as $path) {
            HttpAssert::fetch($baseUrl . $path)
                ->expectCode(404)
                ->expectBody(contains: 'Страница не найдена')
                ->denyBody(contains: 'id="app"');
        }
    });
});
