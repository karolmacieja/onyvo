@php
    $primary = $company?->brand('primary_color', '#14232B') ?? '#14232B';
    $accent = $company?->brand('accent_color', '#45D6AF') ?? '#45D6AF';
    $name = $company?->displayName() ?? 'ORYVO';
@endphp
<!doctype html>
<html lang="pl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;background:#E9F3EE;font-family:Arial,Helvetica,sans-serif;color:#14232B;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#E9F3EE;padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#FFFFFF;border-radius:12px;overflow:hidden;">
    <tr><td style="background:{{ $primary }};padding:20px 28px;color:#FFFFFF;font-size:20px;font-weight:bold;">{{ $name }}</td></tr>
    <tr><td style="padding:28px;">
        <h1 style="font-size:22px;margin:0 0 16px;">{{ $heading }}</h1>
        @foreach ($lines as $line)
            <p style="font-size:15px;line-height:1.5;margin:0 0 10px;">{{ $line }}</p>
        @endforeach
        @if ($qrSvg)
            <div style="width:180px;margin:16px 0;">{!! $qrSvg !!}</div>
        @endif
        @if ($buttonUrl)
            <p style="margin:24px 0 8px;"><a href="{{ $buttonUrl }}" style="background:{{ $accent }};color:#14232B;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold;display:inline-block;">{{ $buttonLabel ?? 'Otwórz' }}</a></p>
        @endif
    </td></tr>
    <tr><td style="padding:16px 28px;background:#F6FAF8;color:#77858C;font-size:12px;line-height:1.5;">
        Wiadomość wysłana w imieniu {{ $name }} przez platformę ORYVO. Every interaction creates value.
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
