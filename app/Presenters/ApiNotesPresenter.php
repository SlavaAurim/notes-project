<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Note\Note;
use App\Note\NoteAccessDeniedException;
use App\Note\NoteColor;
use App\Note\NoteRepository;
use InvalidArgumentException;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Presenter;
use Nette\Utils\Strings;

#[Requires(methods: '*')]
final class ApiNotesPresenter extends Presenter
{
    public function __construct(private readonly NoteRepository $notes) {}

    protected function startup(): void
    {
        parent::startup();
        $this->getHttpResponse()->setHeader('Cache-Control', 'no-store');
        $user = $this->getUser();
        $id = $user->getIdentity()?->getData()['id'] ?? null;
        if (!$user->isLoggedIn() || !is_int($id) || $id < 1) {
            $this->sendError(401, 'Войдите, чтобы открыть заметки.');
        }
    }

    #[Requires(methods: ['GET', 'POST'])]
    public function actionCollection(): void
    {
        $request = $this->getHttpRequest();
        if ($request->isMethod('POST')) {
            $note = $this->notes->create(...$this->readNoteFields());
            $this->getHttpResponse()->setCode(201);
            $this->sendJson(['note' => $this->serializeNote($note)]);
        }

        $limit = filter_var($request->getQuery('limit') ?? 20, FILTER_VALIDATE_INT);
        $offset = filter_var($request->getQuery('offset') ?? 0, FILTER_VALIDATE_INT);
        if ($limit === false || $offset === false) {
            $this->sendError(400, 'Укажите limit от 1 до 100 и неотрицательный offset.');
        }

        $sort = $request->getQuery('sort') ?? 'updated_at';
        $order = $request->getQuery('order');
        $query = $request->getQuery('q') ?? '';
        if (!is_string($sort) || ($order !== null && !is_string($order)) || !is_string($query)) {
            $this->sendError(400, 'Параметры поиска и сортировки должны быть строками.');
        }
        try {
            $page = $this->notes->list($limit, $offset, $sort, $order, $query);
        } catch (InvalidArgumentException $e) {
            $this->sendError(400, $e->getMessage());
        }
        $page['items'] = array_map($this->serializeNote(...), $page['items']);
        $this->sendJson($page);
    }

    #[Requires(methods: ['GET', 'PUT', 'DELETE'])]
    public function actionItem(string $id): void
    {
        $noteId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($noteId === false || ($note = $this->notes->find($noteId)) === null) {
            $this->sendError(404, 'Заметка не найдена.');
        }

        $request = $this->getHttpRequest();
        if ($request->isMethod('GET')) {
            $this->sendJson($this->serializeNote($note));
        }
        try {
            if ($request->isMethod('DELETE')) {
                if ($this->notes->delete($noteId)) {
                    $this->getHttpResponse()->setCode(204);
                    $this->terminate();
                }
            } else {
                $updated = $this->notes->update($noteId, ...$this->readNoteFields());
                if ($updated !== null) {
                    $this->sendJson(['note' => $this->serializeNote($updated)]);
                }
            }
        } catch (NoteAccessDeniedException) {
            $this->sendError(404, 'Заметка не найдена.');
        }
        $this->sendError(404, 'Заметка не найдена.');
    }

    private function serializeNote(Note $note): array
    {
        return [
            'id' => $note->id,
            'owner_email' => $this->getUser()->getId(),
            'title' => $note->title,
            'content' => $note->content,
            'color' => $note->color->value,
            'external_url' => $note->externalUrl,
            'created_at' => $note->createdAt->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $note->updatedAt->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /** @return array{title: string, content: string, color: NoteColor, externalUrl: ?string} */
    private function readNoteFields(): array
    {
        $request = $this->getHttpRequest();
        $contentType = strtolower(trim(explode(';', $request->getHeader('Content-Type') ?? '', 2)[0]));
        $data = json_decode((string) $request->getRawBody());
        if ($contentType !== 'application/json' || !$data instanceof \stdClass) {
            $this->sendError(400, 'Отправьте поля заметки в формате JSON.');
        }

        $errors = [];
        $title = is_string($data->title ?? null) ? Strings::trim($data->title) : '';
        if ($title === '' || Strings::length($title) > 200) {
            $errors['title'] = 'Введите название от 1 до 200 символов.';
        }
        if (!is_string($data->content ?? null) || Strings::length($data->content) > 50000) {
            $errors['content'] = 'Введите текст до 50 000 символов.';
        }
        $color = is_string($data->color ?? null) ? NoteColor::tryFrom($data->color) : null;
        if ($color === null) {
            $errors['color'] = 'Выбран недопустимый цвет.';
        }
        $url = $data->external_url ?? null;
        if (!property_exists($data, 'external_url') || ($url !== null && (
            !is_string($url) || Strings::length($url) > 2048
            || !preg_match('~^https?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL)
        ))) {
            $errors['external_url'] = 'Укажите ссылку HTTP/HTTPS до 2048 символов.';
        }
        if ($errors !== []) {
            $this->sendError(400, 'Проверьте заполнение полей.', $errors);
        }
        return ['title' => $title, 'content' => $data->content, 'color' => $color, 'externalUrl' => $url];
    }

    private function sendError(int $status, string $message, array $fields = []): never
    {
        $this->getHttpResponse()->setCode($status);
        $body = ['error' => $message];
        if ($fields !== []) {
            $body['fields'] = $fields;
        }
        $this->sendJson($body);
    }
}
