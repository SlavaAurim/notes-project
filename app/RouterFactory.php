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
        $router->addRoute('api/notes', 'ApiNotes:collection');
        $router->addRoute('api/notes/<id -?[1-9]\d*>', 'ApiNotes:item');
        $router->addRoute('', 'Home:default');
        $router->addRoute('notes', 'Home:default');
        $router->addRoute('notes/new', 'Home:default');
        $router->addRoute('notes/<id [1-9]\d*>', 'Home:default');

        return $router;
    }
}
