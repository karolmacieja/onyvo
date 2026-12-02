{{-- Shared absolutely-positioned voucher elements (mm units). Used by the browser preview and the PDF. --}}
@php
    $el = $cfg['elements'];
    $style = function (string $key, array $extra = []) use ($el, $cfg) {
        $e = $el[$key] ?? [];
        $font = match ($key) { 'title', 'amount' => $cfg['fonts']['heading'] ?? 'DejaVu Sans', 'dedication', 'recipient' => $cfg['fonts']['dedication'] ?? 'DejaVu Serif', default => $cfg['fonts']['body'] ?? 'DejaVu Sans' };
        $css = 'position:absolute;left:'.($e['x'] ?? 0).'mm;top:'.($e['y'] ?? 0).'mm;';
        if (! in_array($key, ['qr', 'logo'], true)) {
            $css .= "font-family:'".$font."',DejaVu Sans,Arial,sans-serif;font-size:".($e['size'] ?? 10).'pt;font-weight:'.($e['weight'] ?? 'normal').';text-align:'.($e['align'] ?? 'left').';color:'.($e['color'] ?? $cfg['text_color']).';';
            $width = $cfg['width_mm'] - ($e['x'] ?? 0) - 4;
            $qr = $el['qr'] ?? null;
            // Text left of a visible QR code never runs under it.
            if ($key !== 'code' && $qr && ($qr['visible'] ?? true) && ($e['x'] ?? 0) < $qr['x'] && ($e['y'] ?? 0) < $qr['y'] + $qr['size'] + 2) {
                $width = $qr['x'] - ($e['x'] ?? 0) - 4;
            }
            if (($e['align'] ?? 'left') === 'center') { $css .= 'width:'.min($width, ($el['qr']['size'] ?? 22) + 10).'mm;'; } else { $css .= 'width:'.$width.'mm;'; }
        }
        return $css.implode('', $extra);
    };
    $visible = fn (string $key) => (bool) ($el[$key]['visible'] ?? true);
@endphp
@if ($background)
    <img src="{{ $background }}" style="position:absolute;left:0;top:0;width:{{ $cfg['width_mm'] }}mm;height:{{ $cfg['height_mm'] }}mm;" alt="">
@endif
<div style="position:absolute;left:0;top:0;width:3mm;height:{{ $cfg['height_mm'] }}mm;background:{{ $cfg['accent_color'] }};"></div>
@if ($visible('logo') && $logo)
    <img src="{{ $logo }}" style="{{ $style('logo') }}height:{{ $el['logo']['size'] ?? 10 }}mm;" alt="">
@elseif ($visible('logo'))
    <div style="{{ $style('logo') }}font-family:DejaVu Sans,Arial,sans-serif;font-size:13pt;font-weight:bold;color:{{ $cfg['accent_color'] }};width:60mm;">{{ $company->displayName() }}</div>
@endif
@if ($visible('title'))<div style="{{ $style('title') }}">{{ $title }}</div>@endif
@if ($visible('amount'))<div style="{{ $style('amount', ['color:'.($el['amount']['color'] ?? $cfg['accent_color']).';']) }}">{{ $amountText }}</div>@endif
@if ($visible('recipient') && $recipient)<div style="{{ $style('recipient') }}">{{ $recipient }}</div>@endif
@if ($visible('dedication') && $dedication)<div style="{{ $style('dedication') }}font-style:italic;">„{{ $dedication }}”</div>@endif
@if ($visible('qr'))
    <div style="{{ $style('qr') }}width:{{ $el['qr']['size'] ?? 22 }}mm;height:{{ $el['qr']['size'] ?? 22 }}mm;background:#fff;padding:1mm;">
        @if ($forPdf)<img src="{{ $qr }}" style="width:100%;height:100%;" alt="QR">@else{!! $qr !!}@endif
    </div>
@endif
@if ($visible('code'))<div style="{{ $style('code') }}letter-spacing:0.5pt;">{{ $code }}</div>@endif
@if ($visible('expiry') && $expiry)<div style="{{ $style('expiry') }}">{{ $expiry }}</div>@endif
@if ($visible('locations') && $locations)<div style="{{ $style('locations') }}">{{ $locations }}@if ($scope) · {{ $scope }}@endif</div>@endif
@if ($visible('footer') && $footer)<div style="{{ $style('footer') }}opacity:.8;">{{ $footer }}</div>@endif
