<?php

namespace App\Enums;

enum PostAttachmentKind: string
{
    case Image = 'image';
    case Video = 'video';
    case Document = 'document';

    public function isMultimedia(): bool
    {
        return match ($this) {
            self::Image, self::Video => true,
            self::Document => false,
        };
    }
}
