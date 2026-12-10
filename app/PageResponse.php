<?php

declare(strict_types=1);

namespace App;

use Nette\Application\Response;
use Nette\Assets\Registry;
use Nette\Http\IRequest;
use Nette\Http\IResponse;

final class PageResponse implements Response
{
    public function __construct(
        private readonly Registry $assets,
        private readonly string $title,
        private readonly string $template,
    ) {}

    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $httpResponse->setContentType('text/html', 'utf-8');
        $assets = $this->assets;
        $title = $this->title;
        $template = __DIR__ . '/templates/' . $this->template;
        require __DIR__ . '/templates/@layout.phtml';
    }
}
