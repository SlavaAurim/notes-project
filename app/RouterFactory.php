<?php

declare(strict_types=1);

namespace App;

use Nette\Application\Routers\RouteList;

final class RouterFactory
{
    public static function createRouter(): RouteList
    {
        $router = new RouteList;
        $router->addRoute('login', 'Auth:login');
        $router->addRoute('logout', 'Auth:logout');
        $router->addRoute('session', 'Auth:session');
        $router->addRoute('', 'Home:default');
        $router->addRoute('notes', 'Home:default');
        $router->addRoute('notes/<id \d+>', 'Home:default');

        return $router;
    }
}
