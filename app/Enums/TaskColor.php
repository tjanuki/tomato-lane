<?php

namespace App\Enums;

/**
 * The fixed card palette. The value doubles as the key that links a task to
 * the project a user has named after that colour.
 */
enum TaskColor: string
{
    case White = 'white';
    case Yellow = 'yellow';
    case Green = 'green';
    case Blue = 'blue';
    case Purple = 'purple';
    case Red = 'red';
    case Orange = 'orange';
    case Magenta = 'magenta';
    case Cyan = 'cyan';
    case Brown = 'brown';
    case Lime = 'lime';
    case Teal = 'teal';
    case Indigo = 'indigo';
    case Violet = 'violet';
    case Slate = 'slate';

    /**
     * Card background, accent dot and text colours.
     *
     * @return array{bg: string, dot: string, text: string}
     */
    public function tint(): array
    {
        return match ($this) {
            self::White => ['bg' => '#e5e7eb', 'dot' => '#9ca3af', 'text' => '#1f2937'],
            self::Yellow => ['bg' => '#fffae6', 'dot' => '#f59e0b', 'text' => '#1f2937'],
            self::Green => ['bg' => '#bbe8c8', 'dot' => '#22c55e', 'text' => '#1f2937'],
            self::Blue => ['bg' => '#bfe3fb', 'dot' => '#3b9fd6', 'text' => '#1f2937'],
            self::Purple => ['bg' => '#ddd6fe', 'dot' => '#8b5cf6', 'text' => '#1f2937'],
            self::Red => ['bg' => '#fbcaca', 'dot' => '#ef4444', 'text' => '#1f2937'],
            self::Orange => ['bg' => '#fdd9b5', 'dot' => '#f97316', 'text' => '#1f2937'],
            self::Magenta => ['bg' => '#f9cfe4', 'dot' => '#ec4899', 'text' => '#1f2937'],
            self::Cyan => ['bg' => '#aeebf2', 'dot' => '#06b6d4', 'text' => '#1f2937'],
            self::Brown => ['bg' => '#e0d4cd', 'dot' => '#8d6e63', 'text' => '#1f2937'],
            self::Lime => ['bg' => '#dcefa0', 'dot' => '#84cc16', 'text' => '#1f2937'],
            self::Teal => ['bg' => '#9ad9cb', 'dot' => '#0d9488', 'text' => '#1f2937'],
            self::Indigo => ['bg' => '#c3cbf7', 'dot' => '#4f5bd5', 'text' => '#1f2937'],
            self::Violet => ['bg' => '#efc8f7', 'dot' => '#c026d3', 'text' => '#1f2937'],
            self::Slate => ['bg' => '#c3ccd8', 'dot' => '#475569', 'text' => '#1f2937'],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
