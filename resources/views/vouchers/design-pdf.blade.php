<!doctype html>
<html lang="pl"><head><meta charset="utf-8">
<style>
    {!! $fontFaces !!}
    @page { margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { width: {{ $cfg['width_mm'] }}mm; height: {{ $cfg['height_mm'] }}mm; background: {{ $cfg['background_color'] }}; position: relative; font-family: 'DejaVu Sans', sans-serif; }
</style></head>
<body>
@include('vouchers._elements')
</body></html>
