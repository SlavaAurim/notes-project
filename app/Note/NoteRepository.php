<?php

declare(strict_types=1);

namespace App\Note;

use Collator;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Nette\Database\Connection;
use Nette\Database\Row;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use Pdo\Sqlite;
use RuntimeException;
use WeakMap;

final class NoteRepository
{
    private const COLUMNS = 'id, user_id, title, content, color, external_url, created_at, updated_at';
    private const DATE_FORMAT = 'Y-m-d\TH:i:s\Z';

    public function __construct(
        private readonly Connection $connection,
        private readonly User $user,
    ) {}

    /** @return array{items: list<Note>, total: int, has_more: bool} */
    public function list(int $limit = 20, int $offset = 0, string $sort = 'updated_at', ?string $order = null): array
    {
        $userId = $this->requireUserId();
        if ($limit < 1 || $limit > 100 || $offset < 0) {
            throw new InvalidArgumentException('Укажите limit от 1 до 100 и неотрицательный offset.');
        }

        $column = match ($sort) {
            'updated_at' => 'updated_at',
            'title' => 'title COLLATE note_title_ru',
            default => throw new InvalidArgumentException('Неизвестное поле сортировки заметок.'),
        };
        $direction = match ($order) {
            'asc' => 'ASC',
            'desc' => 'DESC',
            null => $sort === 'title' ? 'ASC' : 'DESC',
            default => throw new InvalidArgumentException('Неизвестное направление сортировки заметок.'),
        };
        if ($sort === 'title') {
            $this->registerTitleCollation();
        }

        return $this->connection->transaction(function (Connection $connection) use ($userId, $column, $direction, $limit, $offset): array {
            $total = (int) $connection->fetchField('SELECT COUNT(*) FROM notes WHERE user_id = ?', $userId);
            $rows = $connection->fetchAll(
                'SELECT ' . self::COLUMNS . " FROM notes WHERE user_id = ?
                ORDER BY $column $direction, id $direction LIMIT ? OFFSET ?",
                $userId,
                $limit,
                $offset,
            );
            $items = array_map(self::hydrate(...), $rows);

            return ['items' => $items, 'total' => $total, 'has_more' => $offset + count($items) < $total];
        });
    }

    public function find(int $id): ?Note
    {
        $userId = $this->requireUserId();
        $this->checkNoteId($id);

        return $this->findOwned($userId, $id);
    }

    public function create(string $title, string $content, NoteColor $color, ?string $externalUrl): Note
    {
        $userId = $this->requireUserId();

        return $this->connection->transaction(function (Connection $connection) use ($userId, $title, $content, $color, $externalUrl): Note {
            $now = gmdate(self::DATE_FORMAT);
            $connection->query(
                'INSERT INTO notes (user_id, title, content, color, external_url, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)',
                $userId,
                $title,
                $content,
                $color->value,
                $externalUrl,
                $now,
                $now,
            );

            return $this->findOwned($userId, (int) $connection->getInsertId())
                ?? throw new RuntimeException('Не удалось прочитать созданную заметку.');
        });
    }

    public function update(int $id, string $title, string $content, NoteColor $color, ?string $externalUrl): ?Note
    {
        $userId = $this->requireUserId();
        $this->checkNoteId($id);

        return $this->connection->transaction(function (Connection $connection) use ($userId, $id, $title, $content, $color, $externalUrl): ?Note {
            $result = $connection->query(
                'UPDATE notes SET title = ?, content = ?, color = ?, external_url = ?, updated_at = ?
                WHERE id = ? AND user_id = ?',
                $title,
                $content,
                $color->value,
                $externalUrl,
                gmdate(self::DATE_FORMAT),
                $id,
                $userId,
            );
            if ($result->getRowCount() === 0) {
                $this->denyIfNoteExists($id);
                return null;
            }

            return $this->findOwned($userId, $id)
                ?? throw new RuntimeException('Не удалось прочитать обновлённую заметку.');
        });
    }

    public function delete(int $id): bool
    {
        $userId = $this->requireUserId();
        $this->checkNoteId($id);

        return $this->connection->transaction(function (Connection $connection) use ($userId, $id): bool {
            $result = $connection->query('DELETE FROM notes WHERE id = ? AND user_id = ?', $id, $userId);
            if ($result->getRowCount() === 0) {
                $this->denyIfNoteExists($id);
                return false;
            }

            return true;
        });
    }

    private function requireUserId(): int
    {
        if (!$this->user->isLoggedIn()) {
            throw new NoteAccessDeniedException('Войдите, чтобы работать с заметками.');
        }

        $identity = $this->user->getIdentity();
        $id = $identity instanceof SimpleIdentity ? ($identity->getData()['id'] ?? null) : null;
        if (!is_int($id) || $id < 1) {
            throw new NoteAccessDeniedException('Учётной записи нужен постоянный числовой ID.');
        }

        return $id;
    }

    private function checkNoteId(int $id): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException('ID заметки должен быть положительным.');
        }
    }

    private function findOwned(int $userId, int $id): ?Note
    {
        $row = $this->connection->fetch('SELECT ' . self::COLUMNS . ' FROM notes WHERE id = ? AND user_id = ?', $id, $userId);
        return $row === null ? null : self::hydrate($row);
    }

    private function denyIfNoteExists(int $id): void
    {
        if ($this->connection->fetchField('SELECT 1 FROM notes WHERE id = ?', $id) !== null) {
            throw new NoteAccessDeniedException('Изменять или удалять заметку может только её владелец.');
        }
    }

    private function registerTitleCollation(): void
    {
        static $registered = new WeakMap();

        $pdo = $this->connection->getPdo();
        if (isset($registered[$pdo])) {
            return;
        }

        $collator = new Collator('ru_RU');
        $collator->setStrength(Collator::PRIMARY);
        if ($pdo instanceof Sqlite) {
            $success = $pdo->createCollation('note_title_ru', $collator->compare(...));
        } else {
            // Nette создаёт базовый PDO, для которого SQLite предоставляет старый метод.
            $success = @$pdo->sqliteCreateCollation('note_title_ru', $collator->compare(...));
        }
        if (!$success) {
            throw new RuntimeException('Не удалось настроить сортировку заголовков SQLite.');
        }

        $registered[$pdo] = true;
    }

    private static function hydrate(Row $row): Note
    {
        $utc = new DateTimeZone('UTC');
        return new Note(
            (int) $row->id,
            (int) $row->user_id,
            $row->title,
            $row->content,
            NoteColor::from($row->color),
            $row->external_url,
            new DateTimeImmutable($row->created_at, $utc),
            new DateTimeImmutable($row->updated_at, $utc),
        );
    }
}
