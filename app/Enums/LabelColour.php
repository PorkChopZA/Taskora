<?php

namespace App\Enums;

/**
 * The eight label colours (ADR-13). Classes are written out in full so Tailwind generates them.
 */
enum LabelColour: string
{
    case Grey = 'grey';
    case Red = 'red';
    case Orange = 'orange';
    case Yellow = 'yellow';
    case Green = 'green';
    case Teal = 'teal';
    case Blue = 'blue';
    case Purple = 'purple';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Chip classes: a pale background with dark text, readable at the 10px label size.
     */
    public function chipClasses(): string
    {
        return match ($this) {
            self::Grey => 'bg-gray-100 text-gray-700',
            self::Red => 'bg-red-100 text-red-700',
            self::Orange => 'bg-orange-100 text-orange-700',
            self::Yellow => 'bg-yellow-100 text-yellow-800',
            self::Green => 'bg-green-100 text-green-700',
            self::Teal => 'bg-teal-100 text-teal-700',
            self::Blue => 'bg-blue-100 text-blue-700',
            self::Purple => 'bg-purple-100 text-purple-700',
        };
    }

    /**
     * A solid swatch, for colour pickers.
     */
    public function swatchClasses(): string
    {
        return match ($this) {
            self::Grey => 'bg-gray-400',
            self::Red => 'bg-red-500',
            self::Orange => 'bg-orange-500',
            self::Yellow => 'bg-yellow-400',
            self::Green => 'bg-green-500',
            self::Teal => 'bg-teal-500',
            self::Blue => 'bg-blue-500',
            self::Purple => 'bg-purple-500',
        };
    }
}
