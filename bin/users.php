<?php

declare(strict_types=1);

use Nette\Neon\Neon;
use Nette\Security\Passwords;
use Nette\Utils\FileSystem;

require dirname(__DIR__) . '/vendor/autoload.php';

$configFile = dirname(__DIR__) . '/config/users.neon';
$args = array_slice($argv, 1);

if ($args === [] || in_array($args[0], ['-h', '--help', 'help'], true)) {
    printHelp();
    exit(0);
}

$command = array_shift($args);

try {
    if ($command === 'list') {
        cmdList($configFile);
        exit(0);
    }

    $handler = match ($command) {
        'init' => cmdInit(...),
        'set' => cmdSet(...),
        'password' => cmdPassword(...),
        'remove' => cmdRemove(...),
        default => throw new RuntimeException("Неизвестная команда: $command. Запустите без параметров для справки."),
    };

    $tempDir = dirname($configFile, 2) . '/temp';
    FileSystem::createDir($tempDir);
    $lock = FileSystem::open($tempDir . '/users.lock', 'c');
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Не удалось заблокировать конфигурацию для записи.');
        }

        $handler($configFile, $args);
    } finally {
        fclose($lock);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Ошибка: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

function printHelp(): void
{
    echo <<<HELP
Управление пользователями в config/users.neon

Использование:
  php bin/users.php <команда> [аргументы] [опции]

Команды:
  init [--force]
      Создать config/users.neon с 3 демо-пользователями и demoMode: true.
      Без --force не перезаписывает существующий файл.

  set <email> --name="Имя" [--role=user|admin] [--password="..."]
      Добавить нового или обновить существующего пользователя.
      Для нового пользователя запросить пароль, если не указан --password.
      При обновлении сохранить пароль, если не указан --password.

  password <email> [--password="..."]
      Сменить пароль существующему пользователю, не меняя имя и роль.

  list
      Показать список пользователей из config/users.neon.

  remove <email>
      Удалить пользователя из config/users.neon.

Примеры:
  php bin/users.php init
  php bin/users.php set ivan@example.com --name="Иван" --role=user --password="secret"
  php bin/users.php password user@example.com --password="newpassword"
  php bin/users.php list
  php bin/users.php remove ivan@example.com

HELP;
}

/**
 * @param list<string> $args
 * @return array{positional: list<string>, options: array<string, string|true>}
 */
function parseArgs(array $args): array
{
    $positional = [];
    $options = [];

    foreach ($args as $arg) {
        if (str_starts_with($arg, '--')) {
            $eqPos = strpos($arg, '=');
            if ($eqPos !== false) {
                $key = substr($arg, 2, $eqPos - 2);
                $options[$key] = substr($arg, $eqPos + 1);
            } else {
                $options[substr($arg, 2)] = true;
            }
        } else {
            $positional[] = $arg;
        }
    }

    return ['positional' => $positional, 'options' => $options];
}

/**
 * @return array<string, mixed>
 */
function loadConfig(string $configFile): array
{
    if (!is_file($configFile)) {
        return [];
    }

    $data = Neon::decode(FileSystem::read($configFile));
    if ($data !== null && !is_array($data)) {
        throw new RuntimeException("Файл $configFile должен содержать конфигурацию NEON.");
    }

    return $data ?? [];
}

/**
 * @param array<string, mixed> $config
 */
function saveConfig(string $configFile, array $config): void
{
    $config['parameters']['lastUserId'] = lastUserId($config);
    $mode = is_file($configFile) ? fileperms($configFile) & 0777 : 0666 & ~umask();
    $comment = '# Не меняйте и не переиспользуйте назначенные ID пользователей. К ним привязаны заметки.';
    FileSystem::writeAtomic($configFile, $comment . "\n" . Neon::encode($config, blockMode: true), mode: $mode);

    $cacheDir = dirname($configFile, 2) . '/temp/cache/nette.configurator';
    try {
        clearContainerCache($cacheDir);
    } catch (Throwable $e) {
        throw new RuntimeException(
            'Конфигурация записана, но кеш контейнера не очищен. Удалите temp/cache/nette.configurator вручную.',
            previous: $e,
        );
    }
}

function clearContainerCache(string $cacheDir): void
{
    if (!is_dir($cacheDir)) {
        return;
    }

    $containers = [];
    foreach (new FilesystemIterator($cacheDir) as $entry) {
        if (preg_match('~^(Container_[^.]+\.php)(?:\.(?:lock|meta))?$~D', $entry->getFilename(), $matches)) {
            $containers[$matches[1]] = $cacheDir . '/' . $matches[1];
        }
    }

    // Nette использует эти же блокировки при сборке контейнеров.
    foreach ($containers as $container) {
        $lock = FileSystem::open($container . '.lock', 'c');
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать кеш контейнера.');
            }

            FileSystem::delete($container . '.meta');
            FileSystem::delete($container);
        } finally {
            fclose($lock);
        }
    }
}

function promptPassword(string $prompt = 'Введите пароль: '): string
{
    if (function_exists('posix_isatty') && @posix_isatty(STDIN) && DIRECTORY_SEPARATOR === '/') {
        echo $prompt;
        system('stty -echo');
        $password = fgets(STDIN);
        system('stty echo');
        echo PHP_EOL;
    } else {
        echo $prompt;
        $password = fgets(STDIN);
    }

    $password = trim((string) $password, "\r\n");
    if ($password === '') {
        throw new RuntimeException('Пароль не может быть пустым.');
    }

    return $password;
}

function normalizeEmail(string $email): string
{
    $email = strtolower(trim($email));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException("Некорректный email: $email");
    }
    return $email;
}

/** @param array<string, mixed> $users */
function findUserKey(array $users, string $email): ?string
{
    $found = null;
    foreach (array_keys($users) as $key) {
        if (strcasecmp((string) $key, $email) !== 0) {
            continue;
        }
        if ($found !== null) {
            throw new RuntimeException("В конфигурации несколько записей для $email. Исправьте дубликат вручную.");
        }
        $found = $key;
    }

    return $found;
}

/** @param array<string, mixed> $config */
function lastUserId(array $config): int
{
    $lastId = $config['parameters']['lastUserId'] ?? 0;
    if (!is_int($lastId) || $lastId < 0) {
        throw new RuntimeException('Параметр lastUserId должен быть неотрицательным целым числом.');
    }

    $seenIds = [];
    foreach ($config['security']['users'] ?? [] as $email => $user) {
        $id = $user['data']['id'] ?? null;
        if ($id === null) {
            continue;
        }
        if (!is_int($id) || $id < 1) {
            throw new RuntimeException("ID пользователя $email должен быть положительным целым числом.");
        }
        if (isset($seenIds[$id])) {
            throw new RuntimeException("ID $id назначен нескольким пользователям.");
        }
        $seenIds[$id] = true;
        $lastId = max($lastId, $id);
    }

    return $lastId;
}

function nextUserId(int $lastId): int
{
    if ($lastId === PHP_INT_MAX) {
        throw new RuntimeException('Исчерпаны числовые ID пользователей.');
    }

    return $lastId + 1;
}

/**
 * @param list<string> $args
 */
function cmdInit(string $configFile, array $args): void
{
    $parsed = parseArgs($args);
    $force = ($parsed['options']['force'] ?? false) === true;

    if (!$force && (file_exists($configFile) || is_link($configFile))) {
        throw new RuntimeException('Файл config/users.neon уже существует. Используйте --force для перезаписи.');
    }

    $passwords = new Passwords;
    $config = Neon::decodeFile(dirname($configFile) . '/users.example.neon');
    $previousConfig = loadConfig($configFile);
    $previousUsers = $previousConfig['security']['users'] ?? [];
    $lastId = lastUserId($previousConfig);
    $hasAssignedIds = $lastId > 0;
    foreach ($config['security']['users'] as $email => $user) {
        if ($hasAssignedIds) {
            $previousKey = findUserKey($previousUsers, $email);
            $id = $previousKey === null ? null : ($previousUsers[$previousKey]['data']['id'] ?? null);
            if ($id === null) {
                $lastId = nextUserId($lastId);
                $id = $lastId;
            }
            $config['security']['users'][$email]['data']['id'] = $id;
        }
        $config['security']['users'][$email]['password'] = $passwords->hash($user['password']);
    }
    $config['parameters']['lastUserId'] = max($config['parameters']['lastUserId'], $lastId);

    saveConfig($configFile, $config);
    echo 'Создан config/users.neon с 3 демо-пользователями (demoMode: true).' . PHP_EOL;
}

/**
 * @param list<string> $args
 */
function cmdSet(string $configFile, array $args): void
{
    $parsed = parseArgs($args);
    $emailRaw = $parsed['positional'][0] ?? '';
    if ($emailRaw === '') {
        throw new RuntimeException('Укажите email пользователя: php bin/users.php set <email> --name="Имя"');
    }
    $email = normalizeEmail($emailRaw);

    $config = loadConfig($configFile);
    $users = $config['security']['users'] ?? [];
    $existingKey = findUserKey($users, $email);
    $existing = $existingKey === null ? [] : $users[$existingKey];
    if (is_string($existing)) {
        $existing = ['password' => $existing];
    }

    $name = $parsed['options']['name'] ?? ($existing['data']['name'] ?? '');
    if (!is_string($name) || trim($name) === '') {
        throw new RuntimeException('Укажите имя пользователя через --name="Имя".');
    }
    $name = trim($name);

    $roles = $existing['roles'] ?? ['user'];
    if (isset($parsed['options']['role'])) {
        $role = is_string($parsed['options']['role']) ? trim($parsed['options']['role']) : '';
        if (!in_array($role, ['user', 'admin'], true)) {
            throw new RuntimeException('Укажите роль user или admin.');
        }
        $roles = [$role];
    }

    $passwordOpt = $parsed['options']['password'] ?? null;
    if (is_string($passwordOpt)) {
        if ($passwordOpt === '') {
            throw new RuntimeException('Пароль не может быть пустым.');
        }
        $passwordHash = (new Passwords)->hash($passwordOpt);
    } elseif (isset($existing['password'])) {
        $passwordHash = $existing['password'];
    } else {
        $passwordHash = (new Passwords)->hash(promptPassword());
    }

    $existing['password'] = $passwordHash;
    $existing['roles'] = $roles;
    $existing['data']['name'] = $name;
    $existing['data']['id'] ??= nextUserId(lastUserId($config));
    $key = $existingKey ?? $email;
    $config['security']['users'][$key] = $existing;

    saveConfig($configFile, $config);
    $action = $existingKey === null ? 'Добавлен' : 'Обновлён';
    echo "$action пользователь $key ($name, роль: " . implode(', ', (array) $roles) . ').' . PHP_EOL;
}

/**
 * @param list<string> $args
 */
function cmdPassword(string $configFile, array $args): void
{
    $parsed = parseArgs($args);
    $emailRaw = $parsed['positional'][0] ?? '';
    if ($emailRaw === '') {
        throw new RuntimeException('Укажите email пользователя: php bin/users.php password <email>');
    }
    $email = normalizeEmail($emailRaw);

    $config = loadConfig($configFile);
    $key = findUserKey($config['security']['users'] ?? [], $email);
    if ($key === null) {
        throw new RuntimeException("Пользователь $email не найден в config/users.neon.");
    }

    $passwordOpt = $parsed['options']['password'] ?? null;
    $plainPassword = is_string($passwordOpt) ? $passwordOpt : promptPassword('Введите новый пароль: ');
    if ($plainPassword === '') {
        throw new RuntimeException('Пароль не может быть пустым.');
    }

    $hash = (new Passwords)->hash($plainPassword);
    if (is_array($config['security']['users'][$key])) {
        $config['security']['users'][$key]['password'] = $hash;
    } else {
        $config['security']['users'][$key] = $hash;
    }
    saveConfig($configFile, $config);
    echo "Пароль для $key обновлён." . PHP_EOL;
}

function cmdList(string $configFile): void
{
    $config = loadConfig($configFile);
    $users = $config['security']['users'] ?? [];
    $demoMode = !empty($config['parameters']['demoMode']) ? 'true' : 'false';

    echo "demoMode: $demoMode" . PHP_EOL;
    if ($users === []) {
        echo 'Пользователи не заданы.' . PHP_EOL;
        return;
    }

    foreach ($users as $email => $data) {
        $data = is_array($data) ? $data : ['password' => $data];
        $name = $data['data']['name'] ?? '—';
        $role = implode(', ', (array) ($data['roles'] ?? 'user'));
        $pass = (string) ($data['password'] ?? '');
        $passType = preg_match('~^\$[^$]+\$.{20,}~', $pass) ? 'хеш' : 'открытый пароль';
        echo "- $email | $name | роль: $role | $passType" . PHP_EOL;
    }
}

/**
 * @param list<string> $args
 */
function cmdRemove(string $configFile, array $args): void
{
    $parsed = parseArgs($args);
    $emailRaw = $parsed['positional'][0] ?? '';
    if ($emailRaw === '') {
        throw new RuntimeException('Укажите email пользователя: php bin/users.php remove <email>');
    }
    $email = normalizeEmail($emailRaw);

    $config = loadConfig($configFile);
    $key = findUserKey($config['security']['users'] ?? [], $email);
    if ($key === null) {
        throw new RuntimeException("Пользователь $email не найден в config/users.neon.");
    }

    $config['parameters']['lastUserId'] = lastUserId($config);
    unset($config['security']['users'][$key]);
    saveConfig($configFile, $config);
    echo "Пользователь $key удалён." . PHP_EOL;
}
