@php($qrImagenEncabezado = app(\App\Services\CodigoQrVale::class)->imagen($valeQr))
@if($qrImagenEncabezado)
    <div class="vale-qr">
        <img class="codigo-qr" src="{{ $qrImagenEncabezado }}" alt="QR de verificación del vale">
        <strong class="vale-qr-codigo" @unless($valeQr->codigo_verificacion) style="font-size:8px" @endunless>{{ $valeQr->codigo_verificacion ?: 'Sin código registrado' }}</strong>
    </div>
@endif
