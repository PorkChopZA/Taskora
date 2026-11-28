<?php

namespace App\Enums;

/**
 * A card's priority (ADR-20), from most to least urgent. Colours are pastel chips; the classes are written
 * out in full so Tailwind generates them.
 */
enum CardPriority: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical',
            self::High => 'High',
            self::Medium => 'Medium',
            self::Low => 'Low',
        };
    }

    public function chipClasses(): string
    {
        return match ($this) {
            self::Critical => 'bg-red-100 text-red-700',
            self::High => 'bg-yellow-100 text-yellow-800',
            self::Medium => 'bg-blue-100 text-blue-700',
            self::Low => 'bg-gray-100 text-gray-700',
        };
    }

    /**
     * The solid pastel dot that marks the priority on cards in lists.
     */
    public function dotClasses(): string
    {
        return match ($this) {
            self::Critical => 'bg-red-300',
            self::High => 'bg-yellow-300',
            self::Medium => 'bg-blue-300',
            self::Low => 'bg-gray-300',
        };
    }

    /**
     * Whether cards in lists show this priority. Medium is the usual level, so it isn't marked (ADR-20).
     */
    public function standsOut(): bool
    {
        return $this !== self::Medium;
    }
}
