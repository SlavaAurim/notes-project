<?php

declare(strict_types=1);

namespace App\Presenters;

use App\PageResponse;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Assets\Registry;
use Nette\Http\IRequest;
use Nette\Http\IResponse;

final class ErrorPresenter implements IPresenter
{
    public function __construct(
        private readonly Registry $assets,
        private readonly IRequest $httpRequest,
        private readonly IResponse $httpResponse,
    ) {}

    public function run(Request $request): Response
    {
        $url = $this->httpRequest->getUrl();
        $path = substr($url->getPath(), strlen($url->getBasePath()));
        if ($path === 'api' || str_starts_with($path, 'api/')) {
            $this->httpResponse->setHeader('Cache-Control', 'no-store');
            $message = match ($this->httpResponse->getCode()) {
                IResponse::S404_NotFound => 'Адрес API не найден.',
                IResponse::S405_MethodNotAllowed => 'Метод не поддерживается.',
                default => 'Некорректный запрос к API.',
            };
            return new JsonResponse(['error' => $message]);
        }

        return new PageResponse($this->assets, 'Страница не найдена', 'Error.404.phtml');
    }
}
