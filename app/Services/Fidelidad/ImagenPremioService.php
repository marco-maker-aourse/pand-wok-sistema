<?php

namespace App\Services\Fidelidad;

use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto de un premio, pensada para cargar rápido en celulares: se reduce a un
 * máximo de 800 px y se guarda en WebP (o JPEG si el servidor no tiene WebP).
 * Una foto de 3 MB queda en unas decenas de KB.
 */
class ImagenPremioService
{
    public const LADO_MAXIMO = 800;
    public const CALIDAD = 76;
    /** Tamaño máximo del archivo que se acepta al subir, en KB. */
    public const KB_MAXIMO_SUBIDA = 3072;
    private const DIRECTORIO = 'premios';

    public function guardar(UploadedFile $archivo): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new DomainException('El servidor no puede procesar imágenes (falta la extensión GD).');
        }

        $original = @imagecreatefromstring((string) file_get_contents($archivo->getRealPath()));
        if ($original === false) {
            throw new DomainException('No se pudo leer la imagen. Usa una foto JPG, PNG o WebP.');
        }

        [$ancho, $alto] = [imagesx($original), imagesy($original)];
        $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        // Fondo blanco: las transparencias de un PNG no quedan negras en JPEG.
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagecopyresampled($lienzo, $original, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
        imagedestroy($original);

        ob_start();
        $webp = function_exists('imagewebp');
        $webp ? imagewebp($lienzo, null, self::CALIDAD) : imagejpeg($lienzo, null, self::CALIDAD);
        $bytes = (string) ob_get_clean();
        imagedestroy($lienzo);

        $ruta = self::DIRECTORIO.'/'.Str::uuid().($webp ? '.webp' : '.jpg');
        Storage::disk('public')->put($ruta, $bytes);

        return $ruta;
    }

    public function borrar(?string $ruta): void
    {
        if ($ruta && str_starts_with($ruta, self::DIRECTORIO.'/')) {
            Storage::disk('public')->delete($ruta);
        }
    }

    public static function url(?string $ruta): ?string
    {
        return $ruta ? '/storage/'.ltrim($ruta, '/') : null;
    }
}
