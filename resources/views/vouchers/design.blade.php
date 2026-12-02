<div class="voucher-canvas" style="position:relative;overflow:hidden;width:{{ $cfg['width_mm'] }}mm;height:{{ $cfg['height_mm'] }}mm;background:{{ $cfg['background_color'] }};border-radius:3mm;box-shadow:0 6px 24px rgba(20,35,43,.18);">
    <style>{!! $fontFaces !!} .voucher-canvas svg{width:100%;height:100%;display:block}</style>
    @include('vouchers._elements')
</div>
