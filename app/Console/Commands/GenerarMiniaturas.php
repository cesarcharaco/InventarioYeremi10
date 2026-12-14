<?php

namespace App\Console\Commands;

use App\Models\InsumoFoto;
use Illuminate\Console\Command;

class GenerarMiniaturas extends Command
{
    protected $signature = 'fotos:miniaturas';
    protected $description = 'Genera miniaturas WebP para las fotos que no las tienen';

    public function handle()
    {
        $thumbDir = public_path('albumes/thumbs');
        $largeDir = public_path('albumes/large');
        foreach ([$thumbDir, $largeDir] as $dir) {
            if (!file_exists($dir)) {
                mkdir($dir, 0755, true);
            }
        }

        $generadas = 0;

        InsumoFoto::orderBy('id')->chunk(100, function ($fotos) use ($thumbDir, $largeDir, &$generadas) {
            foreach ($fotos as $foto) {
                $origen = public_path($foto->ruta);
                if (!file_exists($origen)) {
                    continue;
                }

                $base = pathinfo(basename($foto->ruta), PATHINFO_FILENAME);
                $thumb = $thumbDir . '/' . $base . '.webp';
                $large = $largeDir . '/' . $base . '.webp';

                if (!file_exists($thumb)) {
                    $this->redimensionar($origen, $thumb, 400, 70);
                }
                if (!file_exists($large)) {
                    $this->redimensionar($origen, $large, 1600, 78);
                }
                $generadas++;
            }
        });

        $this->info("Miniaturas generadas: {$generadas}");
    }

    private function redimensionar(string $origen, string $destino, int $max, int $calidad): void
    {
        $info = @getimagesize($origen);
        if (!$info) {
            return;
        }

        [$ancho, $alto, $tipo] = $info;

        $img = match ($tipo) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($origen),
            IMAGETYPE_PNG  => @imagecreatefrompng($origen),
            IMAGETYPE_WEBP => @imagecreatefromwebp($origen),
            default        => null,
        };
        if (!$img) {
            return;
        }

        $ratio = $ancho / $alto;
        $nuevoAncho  = $max;
        $nuevoAlto   = (int) round($max / $ratio);
        if ($nuevoAlto > $max) {
            $nuevoAlto  = $max;
            $nuevoAncho = (int) round($max * $ratio);
        }
        // Sin upscale
        if ($ancho <= $nuevoAncho && $alto <= $nuevoAlto) {
            $nuevoAncho = $ancho;
            $nuevoAlto  = $alto;
        }

        $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagecopyresampled($lienzo, $img, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
        imagewebp($lienzo, $destino, $calidad);

        imagedestroy($img);
        imagedestroy($lienzo);
    }
}