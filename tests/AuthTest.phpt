<?php

declare(strict_types=1);

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tester\Assert;
use Tester\HttpAssert;

require __DIR__ . '/bootstrap.php';

withTestProject(static function (string $project): void {
    withTestServer($project, static function (string $baseUrl) use ($project): void {
        // С этим заголовком Nette работает без автообновления контейнера на localhost.
        $request = static fn(string $route, string $method = 'GET', array $headers = [], ?string $body = null): HttpAssert => HttpAssert::fetch(
            $baseUrl . $route,
            method: $method,
            headers: ['X-Forwarded-For' => '192.0.2.1'] + $headers,
            body: $body,
        );

        $login = static fn(string $email, string $password): HttpAssert => $request(
            '/login',
            method: 'POST',
            headers: ['Content-Type' => 'application/json'],
            body: json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR),
        );

        // Главная страница передаёт приложению пользователя и флаг деморежима.
        $expectHome = static function (array $initialSession, array $headers = []) use ($request): void {
            $request('/', headers: $headers)
                ->expectCode(200)
                ->expectBody(static function (string $html) use ($initialSession): bool {
                    $found = preg_match('~<script id="initial-session" type="application/json">(.*?)</script>~s', $html, $matches);
                    Assert::same(1, $found);
                    Assert::same($initialSession, json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR));
                    return true;
                });
        };

        $guest = ['authenticated' => false, 'user' => null];

        // Без конфига пользователей открывается гостевая страница, а вход возвращает 503.
        $expectHome(['user' => null, 'demoMode' => false, 'demoUsers' => []]);
        $request('/session')
            ->expectCode(401)
            ->expectHeader('Content-Type', 'application/json; charset=utf-8')
            ->expectBody(json_encode($guest, JSON_THROW_ON_ERROR));
        $login('user@example.com', 'demo123')
            ->expectCode(503)
            ->expectBody(contains: 'Пользователи не настроены');

        // Маршруты входа, выхода и сессии возвращают 405 и указывают допустимый метод.
        foreach (['login' => ['GET', 'POST'], 'logout' => ['GET', 'POST'], 'session' => ['POST', 'GET']] as $route => [$method, $allow]) {
            $request('/' . $route, method: $method)
                ->expectCode(405)
                ->expectHeader('Allow', $allow);
        }

        // В деморежиме список кнопок берётся из серверного конфига, а пароль может быть любым.
        expectUsersCommandSuccess($project, 'init');
        $demoUsers = [
            ['email' => 'user@example.com', 'name' => 'Вячеслав'],
            ['email' => 'admin@example.com', 'name' => 'Администратор'],
            ['email' => 'anna@example.com', 'name' => 'Анна'],
        ];
        $expectHome(['user' => null, 'demoMode' => true, 'demoUsers' => $demoUsers]);
        $login('unknown@example.com', 'demo123')->expectCode(401)->expectBody(contains: '"field":"email"');
        $login('user@example.com', 'wrong')->expectCode(200);
        $login('user@example.com', '')->expectCode(422)->expectBody(contains: '"field":"password"');

        // Все демопользователи входят с email в верхнем регистре и получают свою роль и cookie сессии.
        $demoCredentials = [
            ['admin@example.com', 'admin123', 'Администратор', 'admin'],
            ['anna@example.com', 'anna123', 'Анна', 'user'],
            ['user@example.com', 'demo123', 'Вячеслав', 'user'],
        ];
        $cookieHeader = [];
        foreach ($demoCredentials as [$email, $password, $name, $role]) {
            $user = ['email' => $email, 'name' => $name, 'role' => $role];
            $login(strtoupper($email), $password)
                ->expectCode(200)
                ->expectHeader('Set-Cookie', static function (string $value) use (&$cookieHeader): bool {
                    preg_match_all('~PHPSESSID=([^;,]+)~', $value, $matches);
                    $sessionId = end($matches[1]);
                    if ($sessionId === false) {
                        return false;
                    }
                    $cookieHeader = ['Cookie' => 'PHPSESSID=' . $sessionId];
                    return true;
                })
                ->expectBody(static fn(string $body): bool => json_decode($body, true, flags: JSON_THROW_ON_ERROR) === ['user' => $user]);
        }

        // Проверяем данные последнего вошедшего пользователя на главной и в /session.
        $expectHome(['user' => $user, 'demoMode' => true, 'demoUsers' => $demoUsers], $cookieHeader);
        $request('/session', headers: $cookieHeader)
            ->expectCode(200)
            ->expectBody(static fn(string $body): bool => json_decode($body, true, flags: JSON_THROW_ON_ERROR) === [
                'authenticated' => true,
                'user' => $user,
            ]);

        // Выход завершает сессию, и прежняя cookie больше не даёт к ней доступ.
        $request('/logout', method: 'POST', headers: $cookieHeader)
            ->expectCode(200)
            ->expectBody('{"ok":true}');
        $request('/session', headers: $cookieHeader)->expectCode(401);

        // Сервер подхватывает новый пароль после команды CLI без пересборки контейнера.
        expectUsersCommandSuccess($project, 'password', 'USER@EXAMPLE.COM', '--password=updated-demo');
        $login('user@example.com', 'demo123')->expectCode(200);
        $login('user@example.com', 'updated-demo')->expectCode(200);

        // Удалённый пользователь теряет доступ. После удаления всех учётных записей вход возвращает 503.
        expectUsersCommandSuccess($project, 'remove', 'user@example.com');
        $login('user@example.com', 'updated-demo')->expectCode(401)->expectBody(contains: '"field":"email"');
        expectUsersCommandSuccess($project, 'remove', 'admin@example.com');
        expectUsersCommandSuccess($project, 'remove', 'anna@example.com');
        $expectHome(['user' => null, 'demoMode' => true, 'demoUsers' => []]);
        $login('anna@example.com', 'anna123')->expectCode(503);

        // После ручной правки конфига флаг деморежима обновляется при очистке кеша.
        FileSystem::write($project . '/config/users.neon', Neon::encode([
            'parameters' => ['demoMode' => false],
            'security' => ['users' => ['Local@example.com' => 'plain-demo']],
        ], blockMode: true));
        $expectHome(['user' => null, 'demoMode' => true, 'demoUsers' => [['email' => 'Local@example.com', 'name' => 'Local@example.com']]]);
        FileSystem::delete($project . '/temp/cache/nette.configurator');
        $expectHome(['user' => null, 'demoMode' => false, 'demoUsers' => []]);

        // Пользователь из рабочего конфига может войти с указанным паролем.
        $login('local@example.com', 'wrong')->expectCode(401)->expectBody(contains: '"field":"password"');
        $login('local@example.com', 'plain-demo')->expectCode(200)->expectBody(contains: 'Local@example.com');
    });
});
