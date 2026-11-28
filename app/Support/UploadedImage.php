<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Guarda imágenes subidas desde el panel en el disco "public" (local, o S3 en Vercel).
 */
final class UploadedImage
{
    /**
     * Guarda la imagen y, solo si se guardó, borra la anterior.
     * Si el disco no la acepta (p. ej. S3 mal configurado) avisa en el campo del formulario.
     *
     * @throws ValidationException
     */
    public static function replace(UploadedFile $file, string $directory, string $field, ?string $previous = null): string
    {
        $path = $file->store($directory, 'public');

        if (! $path) {
            throw ValidationException::withMessages([
                $field => 'No se pudo subir la imagen. Revisa la configuración del almacenamiento de imágenes e inténtalo de nuevo.',
            ]);
        }

        self::delete($previous);

        return $path;
    }

    /** Borra una imagen subida; las incluidas en el proyecto (public/images) y los enlaces no se tocan. */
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
