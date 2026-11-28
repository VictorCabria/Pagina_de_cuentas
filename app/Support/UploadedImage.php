<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Imágenes del panel: hoy se ponen por enlace; las subidas antes viven en el disco "public".
 */
final class UploadedImage
{
    /** Borra una imagen subida antes; las incluidas en el proyecto (public/images) y los enlaces no se tocan. */
    public static function delete(?string $path): void
    {
        if (filled($path) && ! str_starts_with($path, 'images/') && ! self::isLink($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** La imagen es un enlace externo (https://...) en vez de un archivo subido. */
    public static function isLink(?string $path): bool
    {
        return filled($path) && preg_match('#^https?://#i', $path) === 1;
    }
}
