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

        // Включаем режим разработчика в дебаггере на локальном компьютере или если установлена кука 'debug'
        $configurator->setDebugMode($_COOKIE['debug'] ?? '');
        $configurator->enableTracy($rootDir . '/logs');

        $configurator->addConfig($rootDir . '/config/config.neon');
        $usersConfig = $rootDir . '/config/users.neon';
        if (is_file($usersConfig)) {
            $configurator->addConfig($usersConfig);
        }

        return $configurator;
    }
}
