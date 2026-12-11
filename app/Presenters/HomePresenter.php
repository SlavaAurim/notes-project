<?php

declare(strict_types=1);

namespace App\Presenters;

use App\PageResponse;
use App\DemoUsers;
use Nette\Application\UI\Presenter;
use Nette\Assets\Registry;

final class HomePresenter extends Presenter
{
    public function __construct(
        private readonly bool $demoMode,
        private readonly Registry $assets,
        private readonly DemoUsers $demoUsers,
    ) {}

    public function actionDefault(): void
    {
        $user = $this->getUser();
        $currentUser = null;
        if ($user->isLoggedIn()) {
            $identity = $user->getIdentity();
            $roles = $identity?->getRoles() ?? [];
            $currentUser = [
                'email' => (string) $identity?->getId(),
                'name' => (string) ($identity?->getData()['name'] ?? $identity?->getId()),
                'role' => $roles[0] ?? 'user',
            ];
        }

        $this->sendResponse(new PageResponse(
            $this->assets,
            'Заметки',
            'Home.default.phtml',
            [
                'currentUser' => $currentUser,
                'demoMode' => $this->demoMode,
                'demoUsers' => $this->demoMode ? $this->demoUsers->options() : [],
            ],
        ));
    }
}
