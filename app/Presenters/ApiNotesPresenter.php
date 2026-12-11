<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Note\DemoNoteRepository;
use Nette\Application\Attributes\Requires;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\UI\Presenter;

#[Requires(methods: '*')]
final class ApiNotesPresenter extends Presenter
{
    public function __construct(private readonly DemoNoteRepository $notes) {}

    #[Requires(methods: ['GET', 'POST'])]
    public function actionCollection(): void
    {
        $userId = $this->requireUserId();
        $request = $this->getHttpRequest();

        if ($request->isMethod('GET')) {
            $limit = filter_var($request->getQuery('limit') ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            $offset = filter_var($request->getQuery('offset') ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($limit === false || $offset === false) {
                $this->sendError(400, 'Укажите limit от 1 до 100 и неотрицательный offset.');
            }
            $this->sendResponse(new JsonResponse($this->notes->listForUser($userId, $limit, $offset)));
        }

        $fields = $this->readNoteFields();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $this->sendResponse(new JsonResponse([
            'simulated' => true,
            'note' => $fields + ['owner_email' => $userId, 'created_at' => $now, 'updated_at' => $now],
        ]));
    }

    #[Requires(methods: ['GET', 'PUT', 'DELETE'])]
    public function actionItem(string $id): void
    {
        $userId = $this->requireUserId();
        $noteId = filter_var($id, FILTER_VALIDATE_INT);
        if ($noteId === false) {
            $this->sendError(404, 'Заметка не найдена.');
        }

        $request = $this->getHttpRequest();
        $note = $noteId > 0 ? $this->notes->findForUser($userId, $noteId) : null;
        if ($note === null && ($noteId > 0 || $request->isMethod('GET'))) {
            $this->sendError(404, 'Заметка не найдена.');
        }

        if ($request->isMethod('GET')) {
            $this->sendResponse(new JsonResponse($note));
        }
        if ($request->isMethod('DELETE')) {
            $this->sendResponse(new JsonResponse(['simulated' => true]));
        }

        $fields = $this->readNoteFields();
        $fields['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
        $this->sendResponse(new JsonResponse(['simulated' => true, 'note' => $fields + ($note ?? [])]));
    }

    private function requireUserId(): string
    {
        $this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
        $user = $this->getUser();
        $id = $user->getId();
        if (!$user->isLoggedIn() || $id === null) {
            $this->sendError(401, 'Войдите, чтобы открыть заметки.');
        }
        return (string) $id;
    }

    /** @return array{title: string, content: string, color: string, external_url: ?string} */
    private function readNoteFields(): array
    {
        $request = $this->getHttpRequest();
        $contentType = strtolower(trim(explode(';', $request->getHeader('Content-Type') ?? '', 2)[0]));
        $data = json_decode((string) $request->getRawBody());
        if ($contentType !== 'application/json' || !$data instanceof \stdClass) {
            $this->sendError(400, 'Отправьте поля заметки в формате JSON.');
        }

        $externalUrl = $data->external_url ?? null;
        if (!is_string($data->title ?? null) || !is_string($data->content ?? null) || !is_string($data->color ?? null)
            || !property_exists($data, 'external_url') || ($externalUrl !== null && !is_string($externalUrl))) {
            $this->sendError(400, 'Некорректный формат полей заметки.');
        }

        if ($externalUrl !== null && (
            !in_array(strtolower((string) parse_url($externalUrl, PHP_URL_SCHEME)), ['http', 'https'], true)
            || !is_string(parse_url($externalUrl, PHP_URL_HOST))
        )) {
            $this->sendError(400, 'Разрешены только ссылки http:// и https://.');
        }

        return [
            'title' => $data->title,
            'content' => $data->content,
            'color' => $data->color,
            'external_url' => $externalUrl,
        ];
    }

    private function sendError(int $status, string $message): never
    {
        $this->getHttpResponse()->setCode($status);
        $this->sendResponse(new JsonResponse(['error' => $message]));
    }
}
