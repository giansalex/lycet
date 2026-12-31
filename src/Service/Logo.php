<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Formato del logo: Dompdf solo puede incluir PNG o GIF con la extensión gd, que no se requiere.
 */
final class Logo
{
    public const INVALID_MESSAGE = 'El logo debe ser una imagen JPG.';

    public static function isValid(string $image): bool
    {
        $info = @getimagesizefromstring($image);

        return $info !== false && $info[2] === IMAGETYPE_JPEG;
    }
}
