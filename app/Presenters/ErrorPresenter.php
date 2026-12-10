<?php

declare(strict_types=1);

namespace App\Presenters;

use App\PageResponse;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Assets\Registry;

final class ErrorPresenter implements IPresenter
{
    public function __construct(private readonly Registry $assets) {}

    public function run(Request $request): Response
    {
        return new PageResponse($this->assets, 'Страница не найдена', 'Error.404.phtml');
    }
}
