<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);
$initDbScript = $rootDir . '/bin/init-db.php';
$usersScript = $rootDir . '/bin/users.php';

$isInteractive = stream_isatty(STDIN) && stream_isatty(STDOUT);
$resetUsers = in_array('--reset-users', $argv, true);
$nonInteractive = in_array('--non-interactive', $argv, true);

if (in_array('--help', $argv, true) || in_array('-h', $argv, true)) {
    echo "Использование: php bin/install.php [--non-interactive] [--reset-users]\n\n";
    echo "  --non-interactive  Не задавать вопросы в консоли (безопасный режим по умолчанию)\n";
    echo "  --reset-users      Пересоздать/инициализировать пользователей через bin/users.php init\n";
    exit(0);
}

echo "=== Инициализация приложения «Заметки» ===\n\n";

// 1. Базовые проверки окружения
$errors = [];
if (PHP_VERSION_ID < 80200) {
    $errors[] = 'Требуется PHP 8.2 или выше (текущая версия: ' . PHP_VERSION . ').';
}
if (!extension_loaded('pdo_sqlite')) {
    $errors[] = 'Не установлено расширение PHP pdo_sqlite.';
}
if (!extension_loaded('intl')) {
    $errors[] = 'Не установлено расширение PHP intl (нужно для сортировки и нормализации текста).';
}
if (!is_file($initDbScript)) {
    $errors[] = 'Не найден скрипт инициализации БД: bin/init-db.php';
}
if (!is_file($usersScript)) {
    $errors[] = 'Не найден скрипт управления пользователями: bin/users.php';
}

if ($errors !== []) {
    fwrite(STDERR, "Ошибка проверки окружения:\n");
    foreach ($errors as $err) {
        fwrite(STDERR, "  - {$err}\n");
    }
    exit(1);
}

// 2. Подготовка директорий
foreach (['data', 'temp', 'logs'] as $dir) {
    $path = $rootDir . '/' . $dir;
    if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
        fwrite(STDERR, "Не удалось создать директорию: {$dir}/\n");
        exit(1);
    }
}
echo "[1/2] Директории data/, temp/, logs/ готовы.\n";

// 3. Инициализация базы данных SQLite
$runCommand = static function (string $cmd): int {
    $exitCode = 0;
    passthru($cmd, $exitCode);
    return $exitCode;
};

echo "[2/2] Инициализация базы данных SQLite (bin/init-db.php)...\n";
$code = $runCommand(PHP_BINARY . ' ' . escapeshellarg($initDbScript));
if ($code !== 0) {
    fwrite(STDERR, "Ошибка при инициализации базы данных (код {$code}).\n");
    exit($code);
}

// 4. Инициализация пользователей (осторожно, чтобы не затереть существующих)
$usersFile = $rootDir . '/config/users.neon';
$usersExist = is_file($usersFile);

if ($resetUsers) {
    echo "Инициализируем конфиг с демо-пользователями (--reset-users)...\n";
    $code = $runCommand(PHP_BINARY . ' ' . escapeshellarg($usersScript) . ' init');
    if ($code !== 0) {
        fwrite(STDERR, "Ошибка при инициализации пользователей (код {$code}).\n");
        exit($code);
    }
} elseif (!$usersExist) {
    $shouldInitUsers = true;
    if ($isInteractive && !$nonInteractive) {
        echo "Файл config/users.neon не найден. Инициализировать демо-пользователей сейчас? [Y/n]: ";
        $answer = trim((string) fgets(STDIN));
        $shouldInitUsers = ($answer === '' || in_array(mb_strtolower($answer), ['y', 'yes', 'д', 'да'], true));
    }

    if ($shouldInitUsers) {
        $code = $runCommand(PHP_BINARY . ' ' . escapeshellarg($usersScript) . ' init');
        if ($code !== 0) {
            fwrite(STDERR, "Ошибка при инициализации пользователей (код {$code}).\n");
            exit($code);
        }
    } else {
        echo "Инициализация пользователей пропущена. Вы можете выполнить её позже: php bin/users.php init\n";
    }
} else {
    echo "Файл config/users.neon уже существует — пропускаем перезапись пользователей (для сброса используйте --reset-users).\n";
}

echo "\nГотово! Приложение установлено.\n";
echo "Команда для запуска локального сервера: php -S 127.0.0.1:8000 -t www local-router.php\n";
echo "После этой команды приложение доступно по адерсу: http://localhost:8000\n";
exit(0);
