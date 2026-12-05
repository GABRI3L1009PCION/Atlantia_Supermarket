<?php

namespace App\Services\Catalogo;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda la foto de un producto ya lista para la tienda: la endereza (fotos de celular),
 * la reduce a un tamano suficiente para verse nitida y la convierte a webp.
 * Una foto de celular de 3 a 5 MB queda en unos 100 a 250 KB.
 */
class CompresorImagenProducto
{
    /** Lado mas largo en pixeles: nitida en pantallas grandes y en el zoom del producto. */
    private const LADO_MAXIMO = 1600;

    private const CALIDAD_WEBP = 85;

    /**
     * Guarda la imagen comprimida en la carpeta y devuelve su ruta.
     * Si el servidor no puede procesarla, la guarda tal cual para no perder la foto.
     */
    public function guardar(UploadedFile $archivo, string $carpeta, string $disco): string
    {
        $contenido = $this->comprimir((string) file_get_contents($archivo->getRealPath()), $archivo->getRealPath());

        if ($contenido === null) {
            return $archivo->store($carpeta, $disco);
        }

        $ruta = trim($carpeta, '/').'/'.Str::random(40).'.webp';
        Storage::disk($disco)->put($ruta, $contenido);

        return $ruta;
    }

    /**
     * Devuelve los bytes webp, o null si no se pudo procesar.
     */
    public function comprimir(string $bytes, ?string $rutaLocal = null): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return null;
        }

        $imagen = @imagecreatefromstring($bytes);
        if ($imagen === false) {
            return null;
        }

        $imagen = $this->enderezar($imagen, $rutaLocal);
        $imagen = $this->reducir($imagen);

        ob_start();
        $ok = imagewebp($imagen, null, self::CALIDAD_WEBP);
        $resultado = (string) ob_get_clean();
        imagedestroy($imagen);

        return $ok && $resultado !== '' ? $resultado : null;
    }

    /**
     * Las fotos de celular guardan la rotacion aparte (EXIF); sin esto saldrian de lado.
     */
    private function enderezar(\GdImage $imagen, ?string $rutaLocal): \GdImage
    {
        if ($rutaLocal === null || ! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data($rutaLocal);
        $grados = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($grados === 0) {
            return $imagen;
        }

        $rotada = imagerotate($imagen, $grados, 0);
        if ($rotada === false) {
            return $imagen;
        }

        imagedestroy($imagen);

        return $rotada;
    }

    private function reducir(\GdImage $imagen): \GdImage
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));

        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        /* Siempre se copia a un lienzo de color verdadero con transparencia (PNG o GIF con fondo transparente). */
        $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagealphablending($lienzo, false);
        imagesavealpha($lienzo, true);
        imagefill($lienzo, 0, 0, imagecolorallocatealpha($lienzo, 255, 255, 255, 127));
        imagecopyresampled($lienzo, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
        imagedestroy($imagen);

        return $lienzo;
    }
}
