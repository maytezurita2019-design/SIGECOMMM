<?php

namespace App\Services;

use App\Models\ValeCombustible;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class CodigoQrVale
{
    public function enlace(ValeCombustible $vale): string
    {
        // La URI del router evita duplicar la subcarpeta de Apache en el enlace.
        $ruta = app('router')->getRoutes()->getByName($vale->entrega_policia_id?'entregas-policia.consulta-qr':'consumo-qr.mostrar');
        $uri = str_replace('{token}', rawurlencode((string) $vale->qr_token), $ruta->uri());
        $base = rtrim(config('consumo_qr.url') ?: config('app.url'), '/');
        // XAMPP puede servir la aplicación en una subcarpeta sin cambiar APP_URL.
        // Solo se toma la ruta base de la petición del mismo host configurado.
        $peticion = request();
        if (!parse_url($base, PHP_URL_PATH) && $peticion->getBaseUrl() !== ''
            && parse_url($base, PHP_URL_HOST) === $peticion->getHost()) {
            $base .= $peticion->getBaseUrl();
        }
        return $base.'/'.ltrim($uri, '/');
    }

    public function imagen(ValeCombustible $vale): ?string
    {
        if (!$vale->qr_token) {
            return null;
        }
        $url = $this->enlace($vale);
        // Bacon expresa el margen en módulos: conservar los cuatro módulos originales.
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd()));
        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($url));
    }
}
