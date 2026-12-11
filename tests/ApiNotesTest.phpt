<?php

declare(strict_types=1);

use Tester\Assert;
use Tester\HttpAssert;

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../vendor/nette/tester/src/Framework/functions.php';

function expectApiJson(HttpAssert $response, int $status, ?array $expected = null): array
{
    $data = [];
    $response->expectCode($status)
        ->expectHeader('Content-Type', 'application/json; charset=utf-8')
        ->expectHeader('Cache-Control', 'no-store')
        ->expectBody(static function (string $body) use (&$data): bool {
            $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            return true;
        });
    if ($expected !== null) {
        Assert::equal($expected, $data);
    }
    return $data;
}

function readNoteRow(PDO $db, int $id): array|false
{
    $statement = $db->prepare('SELECT user_id, title, content, color, external_url, created_at, updated_at
        FROM notes WHERE id = ?');
    $statement->execute([$id]);
    return $statement->fetch(PDO::FETCH_ASSOC);
}

function expectStoredNote(PDO $db, int $ownerId, array $note): void
{
    $fields = $note;
    unset($fields['id'], $fields['owner_email']);
    Assert::equal(['user_id' => $ownerId] + $fields, readNoteRow($db, $note['id']));
}

withTestProject(static function (string $project): void {
    // Отдельная SQLite-база. Заметки 11 и 12 совпадают по дате, чтобы проверить порядок по ID.
    expectUsersCommandSuccess($project, 'init');
    $init = runProjectCommand($project, 'bin/init-db.php');
    Assert::same(0, $init['code'], $init['error']);
    $db = new PDO('sqlite:' . $project . '/data/notes.sqlite');

    $fields = ['title' => 'Демо-заметка', 'content' => 'Текст', 'color' => 'default', 'external_url' => null];
    $first = $fields + [
        'id' => 11,
        'owner_email' => 'user@example.com',
        'created_at' => '2026-12-09T00:00:00Z',
        'updated_at' => '2026-12-09T01:00:00Z',
    ];
    $second = ['id' => 12] + $first;
    $third = ['id' => 13, 'updated_at' => $first['created_at']] + $first;
    $anna = ['id' => 21, 'owner_email' => 'anna@example.com'] + $first;

    $insert = $db->prepare('INSERT INTO notes (id, user_id, title, content, color, external_url, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ([1 => [$first, $second, $third], 3 => [$anna]] as $ownerId => $notes) {
        foreach ($notes as $note) {
            $insert->execute([
                $note['id'],
                $ownerId,
                $note['title'],
                $note['content'],
                $note['color'],
                $note['external_url'],
                $note['created_at'],
                $note['updated_at']
            ]);
        }
    }

    withTestServer($project, static function (string $baseUrl) use ($db, $fields, $first, $second, $third, $anna): void {
        $collection = '/api/notes';
        $item = $collection . '/11';
        $encode = static fn(array $data): string => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        // Пустой заголовок подавляет Content-Type, который cURL иначе добавляет для тела запроса.
        $request = static fn(
            string $path,
            string $method = 'GET',
            array $cookies = [],
            ?string $body = null,
            ?string $contentType = 'application/json',
        ): HttpAssert => HttpAssert::fetch(
            $baseUrl . $path,
            method: $method,
            headers: ['X-Forwarded-For' => '192.0.2.1'] + match (true) {
                $contentType === null => ['Content-Type:'],
                $body !== null => ['Content-Type' => $contentType],
                default => [],
            },
            cookies: $cookies,
            body: $body,
        );

        // Вход может обновить PHPSESSID. Для дальнейших запросов используем последнюю cookie.
        $login = static function (string $email, string $password) use ($request, $encode): array {
            $sessionId = '';
            $request('/login', 'POST', body: $encode(['email' => $email, 'password' => $password]))
                ->expectCode(200)
                ->expectHeader('Set-Cookie', static function (string $header) use (&$sessionId): bool {
                    preg_match_all('~PHPSESSID=([^;,]+)~', $header, $matches);
                    $sessionId = end($matches[1]) ?: '';
                    return $sessionId !== '';
                });
            return ['PHPSESSID' => $sessionId];
        };

        $owner = $login('user@example.com', 'demo123');
        $reader = $login('anna@example.com', 'anna123');

        test('Сессия, права владельца и адреса API', static function () use (
            $request,
            $login,
            $encode,
            $collection,
            $item,
            $owner,
            $reader,
            $fields,
            $first,
            $db,
        ): void {
            $loginRequired = ['error' => 'Войдите, чтобы открыть заметки.'];
            $notFound = ['error' => 'Заметка не найдена.'];
            $payload = $encode($fields);

            // Без сессии все операции с заметками требуют входа.
            expectApiJson($request($collection), 401, $loginRequired);
            expectApiJson($request($collection, 'POST', body: $payload), 401, $loginRequired);
            foreach (['GET', 'PUT', 'DELETE'] as $method) {
                expectApiJson($request($item, $method, body: $method === 'PUT' ? $payload : null), 401, $loginRequired);
            }

            // Чужая, отсутствующая и недопустимая по числовому диапазону заметки одинаково недоступны.
            expectApiJson($request($item, cookies: $owner), 200, $first);
            foreach (['GET', 'PUT', 'DELETE'] as $method) {
                $body = $method === 'PUT' ? $payload : null;
                expectApiJson($request($item, $method, $reader, $body), 404, $notFound);
                foreach (['999', '-1', '99999999999999999999'] as $id) {
                    expectApiJson($request("$collection/$id", $method, $owner, $body), 404, $notFound);
                }
            }
            expectStoredNote($db, 1, $first);

            // Ошибки маршрута и HTTP-метода возвращают JSON. Выход аннулирует сессию.
            foreach (['/api/missing', "$collection/abc", "$collection/0"] as $path) {
                expectApiJson($request($path, cookies: $owner), 404, ['error' => 'Адрес API не найден.']);
            }
            $collectionOptions = $request($collection, 'OPTIONS', $owner)->expectHeader('Allow', 'GET,POST');
            $itemPost = $request($item, 'POST', $owner)->expectHeader('Allow', 'GET,PUT,DELETE');
            foreach ([$collectionOptions, $itemPost] as $response) {
                expectApiJson($response, 405, ['error' => 'Метод не поддерживается.']);
            }

            $session = $login('user@example.com', 'demo123');
            $request('/logout', 'POST', $session)->expectCode(200);
            expectApiJson($request($collection, cookies: $session), 401, $loginRequired);
        });

        test('Список отдаёт порции в порядке сортировки и только для владельца', static function () use (
            $request,
            $collection,
            $owner,
            $reader,
            $first,
            $second,
            $third,
            $anna,
        ): void {
            $cases = [
                ['?limit=2', $owner, [$second, $first], 3, true],
                ['?limit=2&offset=2', $owner, [$third], 3, false],
                ['?limit=1&offset=0&sort=updated_at&order=asc', $owner, [$third], 3, true],
                ['?limit=100&sort=title&order=desc', $owner, [$third, $second, $first], 3, false],
                ['', $reader, [$anna], 1, false],
            ];
            foreach ($cases as [$query, $cookies, $items, $total, $hasMore]) {
                expectApiJson($request($collection . $query, cookies: $cookies), 200, [
                    'items' => $items,
                    'total' => $total,
                    'has_more' => $hasMore,
                ]);
            }
        });

        test('Параметры списка проверяются по типу, диапазону и допустимым значениям', static function () use (
            $request,
            $collection,
            $owner,
        ): void {
            $cases = [
                'Укажите limit от 1 до 100 и неотрицательный offset.' => [
                    ['limit' => 0],
                    ['limit' => 101],
                    ['limit' => '1.5'],
                    ['limit' => [20]],
                    ['offset' => -1],
                    ['offset' => '0.5'],
                    ['offset' => [0]],
                ],
                'Параметры поиска и сортировки должны быть строками.' => [
                    ['q' => ['план']],
                    ['sort' => ['title']],
                    ['order' => ['asc']],
                ],
                'Неизвестное поле сортировки заметок.' => [['sort' => 'missing']],
                'Неизвестное направление сортировки заметок.' => [['order' => 'up']],
            ];
            foreach ($cases as $message => $queries) {
                foreach ($queries as $params) {
                    $response = $request($collection . '?' . http_build_query($params), cookies: $owner);
                    expectApiJson($response, 400, ['error' => $message]);
                }
            }
        });

        test('POST и PUT отклоняют неверный Content-Type, повреждённый JSON и JSON без объекта', static function () use (
            $request,
            $encode,
            $collection,
            $item,
            $owner,
            $db,
            $fields,
            $first,
        ): void {
            $cases = [
                [$encode($fields), 'text/plain'],
                [$encode($fields), null],
                ['', 'application/json'],
                ['{', 'application/json'],
                ['[]', 'application/json'],
                ['null', 'application/json'],
                ['"заметка"', 'application/json'],
                ['123', 'application/json'],
            ];
            foreach ($cases as [$body, $contentType]) {
                $error = ['error' => 'Отправьте поля заметки в формате JSON.'];
                expectApiJson($request($collection, 'POST', $owner, $body, $contentType), 400, $error);
                expectApiJson($request($item, 'PUT', $owner, $body, $contentType), 400, $error);
            }
            Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM notes')->fetchColumn());
            expectStoredNote($db, 1, $first);
        });

        test('POST и PUT сообщают об ошибках конкретных полей и сохраняют прежнее состояние базы', static function () use (
            $request,
            $encode,
            $collection,
            $item,
            $owner,
            $db,
            $fields,
            $first,
        ): void {
            // Отдельно проверяем отсутствие каждого обязательного поля.
            $cases = [];
            foreach (array_keys($fields) as $field) {
                $cases[] = [array_diff_key($fields, [$field => true]), [$field]];
            }

            // Затем проверяем неверные типы, длины и значения.
            $badValues = [
                'title' => ['', " \t\n", 7, null, str_repeat('я', 201)],
                'content' => [[], null, str_repeat('я', 50001)],
                'color' => ['pink', 1, null],
                'external_url' => [
                    42,
                    '',
                    '/notes/11',
                    'ftp://example.com/',
                    'https://',
                    'https://example.com/' . str_repeat('a', 2029)
                ],
            ];
            foreach ($badValues as $field => $values) {
                foreach ($values as $value) {
                    $cases[] = [[$field => $value] + $fields, [$field]];
                }
            }
            $cases[] = [['title' => ' ', 'color' => 'pink'] + $fields, ['title', 'color']];

            foreach ($cases as [$input, $expectedFields]) {
                $body = $encode($input);
                foreach (['POST' => $collection, 'PUT' => $item] as $method => $path) {
                    $response = expectApiJson($request($path, $method, $owner, $body), 400);
                    Assert::same('Проверьте заполнение полей.', $response['error']);
                    Assert::same($expectedFields, array_keys($response['fields']));
                    foreach ($response['fields'] as $message) {
                        Assert::type('string', $message);
                        Assert::notSame('', $message);
                    }
                    Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM notes')->fetchColumn());
                    expectStoredNote($db, 1, $first);
                }
            }
        });

        test('Создание, поиск, изменение и удаление согласованы с SQLite', static function () use (
            $request,
            $encode,
            $collection,
            $owner,
            $reader,
            $db,
        ): void {
            // Лишние поля не меняют владельца. Заголовок обрезается, даты возвращаются в UTC.
            $input = [
                'title' => '  Поездка  ',
                'content' => 'План полёта',
                'color' => 'pastel-2',
                'external_url' => 'http://example.com/notes'
            ];
            $body = $encode($input + ['owner_email' => 'anna@example.com', 'user_id' => 3]);
            $created = expectApiJson($request($collection, 'POST', $owner, $body, 'Application/JSON; charset=UTF-8'), 201)['note'];
            $id = $created['id'];
            $path = "$collection/$id";
            Assert::true(is_int($id) && $id > 0);
            Assert::same('user@example.com', $created['owner_email']);
            Assert::same($created['created_at'], $created['updated_at']);
            Assert::match('~^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$~', $created['created_at']);
            $input['title'] = 'Поездка';
            Assert::equal($input, array_intersect_key($created, $input));
            expectStoredNote($db, 1, $created);
            expectApiJson($request($path, cookies: $owner), 200, $created);

            // Поиск находит «полёта» по началу слова без учёта регистра и различия «ё»/«е».
            $search = $collection . '?' . http_build_query(['q' => 'ПОЛЕТ', 'sort' => 'title', 'order' => 'asc']);
            $emptyPage = ['items' => [], 'total' => 0, 'has_more' => false];
            expectApiJson($request($search, cookies: $owner), 200, [
                'items' => [$created],
                'total' => 1,
                'has_more' => false,
            ]);
            expectApiJson($request($search, cookies: $reader), 200, $emptyPage);

            // На верхней границе длины сервер принимает все поля и возвращает сохранённую версию.
            $maximum = [
                'title' => str_repeat('я', 200),
                'content' => str_repeat('я', 50000),
                'color' => 'pastel-8',
                'external_url' => 'https://example.com/' . str_repeat('a', 2028)
            ];
            $updated = expectApiJson($request($path, 'PUT', $owner, $encode($maximum)), 200)['note'];
            Assert::equal($maximum, array_intersect_key($updated, $maximum));
            Assert::same($id, $updated['id']);
            Assert::same($created['created_at'], $updated['created_at']);
            expectStoredNote($db, 1, $updated);
            expectApiJson($request($path, cookies: $owner), 200, $updated);
            expectApiJson($request($search, cookies: $owner), 200, $emptyPage);

            // Однобуквенный заголовок, пустой контент и явный null для ссылки тоже допустимы.
            $minimum = ['title' => 'Я', 'content' => '', 'color' => 'default', 'external_url' => null];
            $updated = expectApiJson($request($path, 'PUT', $owner, $encode($minimum)), 200)['note'];
            Assert::equal($minimum, array_intersect_key($updated, $minimum));
            expectStoredNote($db, 1, $updated);

            $request($path, 'DELETE', $owner)->expectCode(204)->expectBody('');
            Assert::false(readNoteRow($db, $id));
            expectApiJson($request($path, cookies: $owner), 404, ['error' => 'Заметка не найдена.']);
        });
    });
});
