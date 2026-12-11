<?php

declare(strict_types=1);

use Nette\Utils\FileSystem;
use Tester\Assert;
use Tester\HttpAssert;

require __DIR__ . '/bootstrap.php';

withTestProject(static function (string $project): void {
    // Готовим заметки двух владельцев, в том числе две с одинаковым временем обновления.
    $fields = ['title' => 'Демо-заметка', 'content' => 'Текст', 'color' => 'default', 'external_url' => null];
    $first = $fields + [
        'id' => 11,
        'owner_email' => 'user@example.com',
        'created_at' => '2026-12-09T00:00:00Z',
        'updated_at' => '2026-12-09T01:00:00Z',
    ];
    $second = ['id' => 12] + $first;
    $third = ['id' => 13, 'updated_at' => '2026-12-09T00:00:00Z'] + $first;
    $anna = ['id' => 21, 'owner_email' => 'anna@example.com'] + $first;
    FileSystem::write($project . '/app/Note/fixtures/notes.json', json_encode([$first, $anna, $second, $third], JSON_THROW_ON_ERROR));

    expectUsersCommandSuccess($project, 'init');

    withTestServer($project, static function (string $baseUrl) use ($fields, $first, $second, $third, $anna): void {
        // Общий HTTP-запрос с поддержкой JSON и сессионных cookie.
        $request = static fn(string $path, string $method = 'GET', array $cookies = [], ?string $body = null): HttpAssert => HttpAssert::fetch(
            $baseUrl . $path,
            method: $method,
            headers: ['X-Forwarded-For' => '192.0.2.1'] + ($body !== null ? ['Content-Type' => 'application/json'] : []),
            cookies: $cookies,
            body: $body,
        );

        // После входа сохраняем последний PHPSESSID для следующих запросов.
        $login = static function (string $email, string $password) use ($request): array {
            $cookies = [];
            $body = json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR);
            $request('/login', 'POST', body: $body)->expectCode(200)
                ->expectHeader('Set-Cookie', static function (string $header) use (&$cookies): bool {
                    preg_match_all('~PHPSESSID=([^;,]+)~', $header, $matches);
                    $sessionId = end($matches[1]);
                    if ($sessionId === false) {
                        return false;
                    }
                    $cookies['PHPSESSID'] = $sessionId;
                    return true;
                });
            return $cookies;
        };

        // Проверяем статус, заголовки и содержимое JSON-ответа.
        $expectJson = static function (HttpAssert $response, int $status, array $expected): void {
            $response->expectCode($status)
                ->expectHeader('Content-Type', 'application/json; charset=utf-8')
                ->expectHeader('Cache-Control', 'no-store')
                ->expectBody(static function (string $body) use ($expected): bool {
                    Assert::equal($expected, json_decode($body, true, flags: JSON_THROW_ON_ERROR));
                    return true;
                });
        };

        // Список требует входа, а неизвестные адреса API возвращают 404.
        $expectJson($request('/api/notes'), 401, ['error' => 'Войдите, чтобы открыть заметки.']);
        $expectJson($request('/api/missing'), 404, ['error' => 'Адрес API не найден.']);
        $expectJson($request('/api/notes/abc'), 404, ['error' => 'Адрес API не найден.']);

        $cookies = $login('user@example.com', 'demo123');
        $annaCookies = $login('anna@example.com', 'anna123');

        // Проверяем порядок заметок, две страницы списка и выдачу для другого владельца.
        $pageOne = ['items' => [$second, $first], 'total' => 3, 'has_more' => true];
        $expectJson($request('/api/notes?limit=2', cookies: $cookies), 200, $pageOne);
        $expectJson($request('/api/notes?limit=2&offset=2', cookies: $cookies), 200, [
            'items' => [$third], 'total' => 3, 'has_more' => false,
        ]);
        $expectJson($request('/api/notes', cookies: $annaCookies), 200, [
            'items' => [$anna], 'total' => 1, 'has_more' => false,
        ]);

        // Владелец получает свою заметку. Для отсутствующей и чужой заметок API возвращает 404.
        $expectJson($request('/api/notes/11', cookies: $cookies), 200, $first);
        $expectJson($request('/api/notes/999', cookies: $cookies), 404, ['error' => 'Заметка не найдена.']);
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $expectJson($request('/api/notes/11', $method, $annaCookies), 404, ['error' => 'Заметка не найдена.']);
        }

        // При ответе 405 заголовок Allow перечисляет методы для списка и отдельной заметки.
        $request('/api/notes', 'OPTIONS', $cookies)
            ->expectCode(405)->expectHeader('Allow', 'GET,POST')
            ->expectHeader('Content-Type', 'application/json; charset=utf-8');
        $request('/api/notes/11', 'POST', $cookies)
            ->expectCode(405)->expectHeader('Allow', 'GET,PUT,DELETE');

        // Нулевой лимит и повреждённый JSON приводят к ответу 400.
        $expectJson($request('/api/notes?limit=0', cookies: $cookies), 400, [
            'error' => 'Укажите limit от 1 до 100 и неотрицательный offset.',
        ]);
        $expectJson($request('/api/notes', 'POST', $cookies, '{'), 400, ['error' => 'Отправьте поля заметки в формате JSON.']);

        // Демо-создание назначает владельца из сессии и выставляет одинаковые даты.
        $changed = ['title' => 'Новый заголовок'] + $fields;
        $writeBody = json_encode($changed + ['owner_email' => 'anna@example.com'], JSON_THROW_ON_ERROR);
        $request('/api/notes', 'POST', $cookies, $writeBody)->expectCode(200)
            ->expectHeader('Content-Type', 'application/json; charset=utf-8')
            ->expectBody(static function (string $body) use ($changed): bool {
                $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
                Assert::true($data['simulated']);
                Assert::same($changed + ['owner_email' => 'user@example.com'], array_diff_key($data['note'], array_flip(['created_at', 'updated_at'])));
                Assert::same($data['note']['created_at'], $data['note']['updated_at']);
                return true;
            });

        // Демо-редактирование возвращает новый заголовок, исходный ID и владельца.
        $request('/api/notes/11', 'PUT', $cookies, $writeBody)->expectCode(200)
            ->expectBody(static function (string $body): bool {
                $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
                Assert::true($data['simulated']);
                Assert::same(11, $data['note']['id']);
                Assert::same('Новый заголовок', $data['note']['title']);
                Assert::same('user@example.com', $data['note']['owner_email']);
                return true;
            });

        // API имитирует удаление исходной заметки и принимает временный ID для правок и удаления.
        $expectJson($request('/api/notes/11', 'DELETE', $cookies), 200, ['simulated' => true]);
        $request('/api/notes/-1', 'PUT', $cookies, $writeBody)->expectCode(200);
        $expectJson($request('/api/notes/-1', 'DELETE', $cookies), 200, ['simulated' => true]);

        // После имитации изменений API по-прежнему отдаёт исходные демо-данные.
        $expectJson($request('/api/notes/-1', cookies: $cookies), 404, ['error' => 'Заметка не найдена.']);
        $expectJson($request('/api/notes/11', cookies: $cookies), 200, $first);
        $expectJson($request('/api/notes?limit=2', cookies: $cookies), 200, $pageOne);

        // После выхода прежняя cookie даёт ответ 401 на запрос списка.
        $request('/logout', 'POST', $cookies)->expectCode(200);
        $expectJson($request('/api/notes', cookies: $cookies), 401, ['error' => 'Войдите, чтобы открыть заметки.']);
    });
});
