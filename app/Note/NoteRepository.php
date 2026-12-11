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
use Nette\Utils\Strings;
use Pdo\Sqlite;
use RuntimeException;
use Transliterator;
use WeakMap;

final class NoteRepository
{
    private const COLUMNS = 'id, user_id, title, content, color, external_url, created_at, updated_at';
    private const DATE_FORMAT = 'Y-m-d\TH:i:s\Z';
    private const WORD_CHARACTER = '[\p{L}\p{M}\p{N}]';

    public function __construct(
        private readonly Connection $connection,
        private readonly User $user,
    ) {}

    /** @return array{items: list<Note>, total: int, has_more: bool} */
    public function list(
        int $limit = 20,
        int $offset = 0,
        string $sort = 'updated_at',
        ?string $order = null,
        ?string $query = null,
    ): array {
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

        $where = 'user_id = ?';
        $params = [$userId];
        $query = Strings::trim($query ?? '');
        if ($query !== '') {
            $this->registerSearchFunction();
            $query = self::normalizeSearchText($query);
            $where .= ' AND (note_matches(search_title, title, ?) OR note_matches(search_content, content, ?))';
            $params[] = $query;
            $params[] = $query;
        }

        return $this->connection->transaction(function (Connection $connection) use ($where, $params, $column, $direction, $limit, $offset): array {
            $total = (int) $connection->fetchField("SELECT COUNT(*) FROM notes WHERE $where", ...$params);
            $rows = $connection->fetchAll(
                'SELECT ' . self::COLUMNS . " FROM notes WHERE $where
                ORDER BY $column $direction, id $direction LIMIT ? OFFSET ?",
                ...[...$params, $limit, $offset],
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
                'INSERT INTO notes (user_id, title, content, color, external_url, created_at, updated_at, search_title, search_content)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                $userId,
                $title,
                $content,
                $color->value,
                $externalUrl,
                $now,
                $now,
                self::normalizeSearchText($title),
                self::normalizeSearchText($content),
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
                'UPDATE notes SET title = ?, content = ?, color = ?, external_url = ?, updated_at = ?, search_title = ?, search_content = ?
                WHERE id = ? AND user_id = ?',
                $title,
                $content,
                $color->value,
                $externalUrl,
                gmdate(self::DATE_FORMAT),
                self::normalizeSearchText($title),
                self::normalizeSearchText($content),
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

    private static function normalizeSearchText(string $text): string
    {
        static $lowercase = null;

        $lowercase ??= Transliterator::create('Any-Lower')
            ?? throw new RuntimeException('Не удалось настроить нормализацию текста для поиска.');
        $normalized = $lowercase->transliterate($text);

        return str_replace('ё', 'е', $normalized === false ? $text : $normalized);
    }

    private static function matchesSearch(string $searchText, string $text, string $query): int
    {
        if ($searchText === '' && $text !== '') {
            // Запись могла быть создана до заполнения поисковых полей.
            $searchText = self::normalizeSearchText($text);
        }
        if (preg_match('~\A' . self::WORD_CHARACTER . '~u', $query) !== 1) {
            // Начальный знак запроса уже отделяет первое слово от предыдущего текста.
            return (int) str_contains($searchText, $query);
        }

        $offset = 0;
        while (($position = strpos($searchText, $query, $offset)) !== false) {
            // Берём до четырёх байт и убираем неполный символ UTF-8 в начале среза.
            $preceding = substr($searchText, max(0, $position - 4), min(4, $position));
            $preceding = ltrim($preceding, "\x80..\xBF");
            if (preg_match('~' . self::WORD_CHARACTER . '\z~u', $preceding) !== 1) {
                return 1;
            }

            $offset = $position + 1;
        }

        return 0;
    }

    private function registerSearchFunction(): void
    {
        static $registered = new WeakMap();

        $pdo = $this->connection->getPdo();
        if (isset($registered[$pdo])) {
            return;
        }

        $match = self::matchesSearch(...);
        if ($pdo instanceof Sqlite) {
            $success = $pdo->createFunction('note_matches', $match, 3);
        } else {
            // Nette создаёт базовый PDO, для которого SQLite предоставляет старый метод.
            $success = @$pdo->sqliteCreateFunction('note_matches', $match, 3);
        }
        if (!$success) {
            throw new RuntimeException('Не удалось настроить поиск заметок SQLite.');
        }

        $registered[$pdo] = true;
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
