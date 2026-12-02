<?php

return [
    // Dirección estable accesible desde los celulares; configurar antes de emitir QRs.
    'url' => env('CONSUMO_QR_URL', env('APP_URL', 'http://localhost')),
];
