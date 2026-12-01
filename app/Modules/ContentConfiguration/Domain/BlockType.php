<?php

namespace App\Modules\ContentConfiguration\Domain;

enum BlockType: string
{
    case Paragraph = 'paragraph';
    case BulletList = 'bullet_list';
    case NumberedList = 'numbered_list';
    case NestedList = 'nested_list';

    /** Libellés du catalogue contrôlé par les développeurs. */
    public function label(): string
    {
        return match ($this) {
            self::Paragraph => 'Paragraphe',
            self::BulletList => 'Liste à puces', self::NumberedList => 'Liste numérotée',
            self::NestedList => 'Liste imbriquée',
        };
    }
}
