<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 4px; overflow-wrap: break-word; }
        th { background: #eee; }
    </style>
    @include('reportes.partials.pdf-carta')
</head>
<body>
    @include('reportes.partials.tabla-operaciones')
</body>
</html>
