<?php

declare(strict_types=1);

namespace App\Note;

use DateTimeImmutable;

final readonly class Note
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $title,
        public string $content,
        public NoteColor $color,
        public ?string $externalUrl,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
