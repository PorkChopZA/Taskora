<?php

namespace App\Enums;

/**
 * The icons a board can show next to its name. Each value is a name in the x-icon component's Heroicons set.
 */
enum BoardIcon: string
{
    case Folder = 'folder';
    case Briefcase = 'briefcase';
    case Megaphone = 'megaphone';
    case RocketLaunch = 'rocket-launch';
    case LightBulb = 'light-bulb';
    case Sparkles = 'sparkles';
    case PaintBrush = 'paint-brush';
    case Camera = 'camera';
    case CodeBracket = 'code-bracket';
    case GlobeAlt = 'globe-alt';
    case ChartBar = 'chart-bar';
    case DocumentText = 'document-text';
    case Calendar = 'calendar';
    case ChatBubbleLeftRight = 'chat-bubble-left-right';
    case Users = 'users';
    case ShoppingBag = 'shopping-bag';
    case BuildingStorefront = 'building-storefront';
    case Truck = 'truck';
    case WrenchScrewdriver = 'wrench-screwdriver';
    case Beaker = 'beaker';
    case AcademicCap = 'academic-cap';
    case MusicalNote = 'musical-note';
    case Heart = 'heart';
    case Star = 'star';
    case Flag = 'flag';
    case Home = 'home';
    case Bolt = 'bolt';

    public function label(): string
    {
        return ucfirst(str_replace('-', ' ', $this->value));
    }
}
