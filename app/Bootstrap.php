<?php

declare(strict_types=1);

namespace App;

use Nette\Bootstrap\Configurator;
use Nette\Utils\FileSystem;

final class Bootstrap
{
    public static function boot(): Configurator
    {
        $rootDir = dirname(__DIR__);
        FileSystem::createDir($rootDir . '/temp/sessions');
        $configurator = new Configurator;

        $configurator->addStaticParameters([
            'appDir' => __DIR__,
            'wwwDir' => $rootDir . '/www',
        ]);
        $configurator->setTempDirectory($rootDir . '/temp');

        // Включаем режим разработчика в дебаггере если установлена кука 'debug'
        $configurator->setDebugMode($_COOKIE['debug'] ?? '');
        $configurator->enableTracy($rootDir . '/logs');

        // По умолчанию скрываем дебаг-бар, но его можно включить url-параметром ?_tracy_bar=1 
        $showBar = $_GET['_tracy_bar'] ?? $_COOKIE['_tracy_bar'] ?? null;
        if (isset($showBar)) {
            setcookie('_tracy_bar', $showBar);
        }
        \Tracy\Debugger::$showBar = (bool)$showBar;

        $configurator->addConfig($rootDir . '/config/config.neon');
        $usersConfig = $rootDir . '/config/users.neon';

        if (is_file($usersConfig)) {
            $configurator->addConfig($usersConfig);
        }

        return $configurator;
    }
}
