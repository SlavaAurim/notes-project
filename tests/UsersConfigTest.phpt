<?php

declare(strict_types=1);

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

withTestProject(static function (string $project): void {
    $configFile = $project . '/config/users.neon';
    expectUsersCommandSuccess($project, 'init');
    $config = Neon::decodeFile($configFile);

    Assert::true($config['parameters']['demoMode']);
    Assert::same([
        'user@example.com',
        'admin@example.com',
        'anna@example.com',
    ], array_keys($config['security']['users']));

    $demoUsers = [
        'user@example.com' => ['Вячеслав', 'user', 'demo123'],
        'admin@example.com' => ['Администратор', 'admin', 'admin123'],
        'anna@example.com' => ['Анна', 'user', 'anna123'],
    ];
    $idComment = '# Не меняйте и не переиспользуйте назначенные ID пользователей.';
    Assert::contains($idComment, FileSystem::read($configFile));
    $demoIds = [];
    foreach ($demoUsers as $email => [$name, $role, $password]) {
        $user = $config['security']['users'][$email];
        $id = $user['data']['id'];
        Assert::type('int', $id);
        Assert::true($id > 0);
        $demoIds[$email] = $id;
        Assert::same($name, $user['data']['name']);
        Assert::same([$role], $user['roles']);
        Assert::true(password_verify($password, $user['password']));
    }
    Assert::count(3, array_unique($demoIds));

    $original = FileSystem::read($configFile);
    Assert::same(1, runUsersCommand($project, 'init')['code']);
    Assert::same($original, FileSystem::read($configFile));
    FileSystem::write($configFile, "parameters:\n    demoMode: false\n");
    Assert::same(1, runUsersCommand($project, 'init')['code']);
    Assert::same("parameters:\n    demoMode: false\n", FileSystem::read($configFile));
    expectUsersCommandSuccess($project, 'init', '--force');
    $config = Neon::decodeFile($configFile);

    $config['security']['users']['Mixed@example.com'] = [
        'password' => 'plain-demo',
        'roles' => 'admin',
        'data' => ['name' => 'Пользователь', 'custom' => 'значение'],
    ];
    FileSystem::write($configFile, Neon::encode($config, blockMode: true));

    expectUsersCommandSuccess($project, 'set', 'new@example.com', '--name=Новый', '--password=new-demo');
    $newId = Neon::decodeFile($configFile)['security']['users']['new@example.com']['data']['id'];
    Assert::true($newId > max($demoIds));
    expectUsersCommandSuccess($project, 'set', 'mixed@example.com', '--name=Новое имя');
    $users = Neon::decodeFile($configFile)['security']['users'];
    $mixedId = $users['Mixed@example.com']['data']['id'];
    Assert::true($mixedId > $newId);
    Assert::false(isset($users['mixed@example.com']));
    Assert::same([
        'password' => 'plain-demo',
        'roles' => 'admin',
        'data' => ['name' => 'Новое имя', 'custom' => 'значение', 'id' => $mixedId],
    ], $users['Mixed@example.com']);
    Assert::true(password_verify('new-demo', $users['new@example.com']['password']));
    Assert::contains('Mixed@example.com | Новое имя | роль: admin | открытый пароль', expectUsersCommandSuccess($project, 'list'));
    expectUsersCommandSuccess($project, 'set', 'new@example.com', '--name=Другое имя', '--role=admin');
    Assert::same($newId, Neon::decodeFile($configFile)['security']['users']['new@example.com']['data']['id']);

    expectUsersCommandSuccess($project, 'password', 'MIXED@EXAMPLE.COM', '--password=changed-demo');
    $users = Neon::decodeFile($configFile)['security']['users'];
    Assert::same('admin', $users['Mixed@example.com']['roles']);
    Assert::same('Новое имя', $users['Mixed@example.com']['data']['name']);
    Assert::same($mixedId, $users['Mixed@example.com']['data']['id']);
    Assert::true(password_verify('changed-demo', $users['Mixed@example.com']['password']));
    Assert::contains($idComment, FileSystem::read($configFile));
    foreach (array_keys($demoUsers) as $email) {
        Assert::same($config['security']['users'][$email], $users[$email]);
    }

    $config['security']['users'] = $users + ['mixed@example.com' => 'duplicate'];
    FileSystem::write($configFile, Neon::encode($config, blockMode: true));
    $duplicate = FileSystem::read($configFile);
    foreach ([
        ['set', 'mixed@example.com', '--name=Дубликат'],
        ['password', 'mixed@example.com', '--password=changed-demo'],
        ['remove', 'mixed@example.com'],
    ] as $args) {
        $result = runUsersCommand($project, ...$args);
        Assert::same(1, $result['code']);
        Assert::contains('несколько записей', $result['error']);
        Assert::same($duplicate, FileSystem::read($configFile));
    }

    unset($config['security']['users']['mixed@example.com']);
    FileSystem::write($configFile, Neon::encode($config, blockMode: true));
    expectUsersCommandSuccess($project, 'remove', 'mixed@example.com');
    Assert::false(isset(Neon::decodeFile($configFile)['security']['users']['Mixed@example.com']));
    expectUsersCommandSuccess($project, 'set', 'later@example.com', '--name=Следующий', '--password=next-demo');
    $laterId = Neon::decodeFile($configFile)['security']['users']['later@example.com']['data']['id'];
    Assert::true($laterId > $mixedId);

    expectUsersCommandSuccess($project, 'remove', 'anna@example.com');
    expectUsersCommandSuccess($project, 'init', '--force');
    $users = Neon::decodeFile($configFile)['security']['users'];
    Assert::same($demoIds['user@example.com'], $users['user@example.com']['data']['id']);
    Assert::same($demoIds['admin@example.com'], $users['admin@example.com']['data']['id']);
    Assert::true($users['anna@example.com']['data']['id'] > $laterId);
    Assert::contains($idComment, FileSystem::read($configFile));

    // Подменяем файл каталогом, чтобы получить ошибку записи независимо от прав тестового процесса.
    FileSystem::delete($configFile);
    FileSystem::createDir($configFile);
    $failed = runUsersCommand($project, 'init', '--force');
    Assert::same(1, $failed['code']);
    Assert::same('', $failed['output']);
    Assert::true(is_dir($configFile));
});
