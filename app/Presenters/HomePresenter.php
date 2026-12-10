<?php

declare(strict_types=1);

namespace App\Presenters;

use App\PageResponse;
use Nette\Application\UI\Presenter;
use Nette\Assets\Registry;

final class HomePresenter extends Presenter
{
    public function __construct(private readonly Registry $assets)
    {
    }

    public function actionDefault(): void
    {
        $this->sendResponse(new PageResponse($this->assets, 'Заметки', 'Home.default.phtml'));
    }
}
