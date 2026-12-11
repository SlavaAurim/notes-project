<?php

declare(strict_types=1);

namespace App\Note;

enum NoteColor: string
{
    case Default = 'default';
    case Peach = 'pastel-1';
    case Pink = 'pastel-2';
    case Lavender = 'pastel-3';
    case SkyBlue = 'pastel-4';
    case Mint = 'pastel-5';
    case Lemon = 'pastel-6';
    case Turquoise = 'pastel-7';
    case Sand = 'pastel-8';

    public function label(): string
    {
        return match ($this) {
            self::Default => 'Без цвета (белый)',
            self::Peach => 'Мягкий персиковый',
            self::Pink => 'Нежно-розовый',
            self::Lavender => 'Пастельно-лавандовый',
            self::SkyBlue => 'Небесно-голубой',
            self::Mint => 'Мятно-салатовый',
            self::Lemon => 'Лимонно-кремовый',
            self::Turquoise => 'Светло-бирюзовый',
            self::Sand => 'Тёплый песочный',
        };
    }

    public function hex(): string
    {
        return match ($this) {
            self::Default => '#FFFFFF',
            self::Peach => '#FDE8D7',
            self::Pink => '#FADCE6',
            self::Lavender => '#E8E0F8',
            self::SkyBlue => '#DCEEFB',
            self::Mint => '#DCF5E7',
            self::Lemon => '#FAF3CC',
            self::Turquoise => '#D8F3F2',
            self::Sand => '#EAE6DF',
        };
    }

    /** @return list<array{key: string, label: string, hex: string}> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $color) {
            $options[] = ['key' => $color->value, 'label' => $color->label(), 'hex' => $color->hex()];
        }

        return $options;
    }
}
