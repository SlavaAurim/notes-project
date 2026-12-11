<?php

declare(strict_types=1);

namespace App\Note;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;

final class DemoNoteRepository
{
    public function __construct(private readonly string $file) {}

    /** @return array{items: list<array>, total: int, has_more: bool} */
    public function listForUser(string $userId, int $limit, int $offset): array
    {
        $notes = array_filter($this->readNotes(), static fn(array $note): bool => $note['owner_email'] === $userId);
        usort($notes, static fn(array $a, array $b): int =>
            [$b['updated_at'], $b['id']] <=> [$a['updated_at'], $a['id']]);

        $items = array_slice($notes, $offset, $limit);
        $total = count($notes);
        return ['items' => $items, 'total' => $total, 'has_more' => $offset + count($items) < $total];
    }

    public function findForUser(string $userId, int $id): ?array
    {
        foreach ($this->readNotes() as $note) {
            if ($note['id'] === $id && $note['owner_email'] === $userId) {
                return $note;
            }
        }

        return null;
    }

    /** @return list<array> */
    private function readNotes(): array
    {
        return Json::decode(FileSystem::read($this->file), forceArrays: true);
    }
}
