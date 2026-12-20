{{--
    General platform mail (welcome, tickets, server ready, Mail Center).
    $body is plain text; MailBody turns it into paragraphs, detail boxes and buttons.
    Optional: $heading, $preheader.
--}}
@php
    $brand = \Pterodactyl\Services\Nodexa\InvoiceSettings::get('company');
    try {
        $logo = app(\Pterodactyl\Services\Nodexa\LogoService::class)->url();
        $logo = $logo ? (str_starts_with($logo, 'http') ? $logo : rtrim((string) config('app.url'), '/') . $logo) : null;
    } catch (\Throwable) {
        $logo = null;
    }
    $blocks = \Pterodactyl\Services\Nodexa\MailBody::blocks((string) ($body ?? ''));
    $firstText = collect($blocks)->firstWhere('type', 'text');
    $preheader = $preheader ?? ($firstText ? \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $firstText['text']), 110) : '');
    $cvr = trim(\Pterodactyl\Services\Nodexa\InvoiceSettings::get('cvr'));
@endphp
<!doctype html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ $heading ?? $brand }}</title>
    <style>
        @media only screen and (max-width: 480px) {
            .nm-outer { padding: 8px !important; }
            .nm-section { padding-left: 16px !important; padding-right: 16px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#080f1c;font-family:Arial,Helvetica,sans-serif;color:#e2e8f0;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;">{{ $preheader }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#080f1c" style="width:100%;background-color:#080f1c;">
<tr><td class="nm-outer" align="center" style="padding:20px 12px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#101b2c" style="width:100%;max-width:600px;background-color:#101b2c;border:1px solid #25354b;border-radius:16px;border-collapse:separate;table-layout:fixed;">
    <tr><td class="nm-section" bgcolor="#132239" style="padding:20px 24px;border-bottom:1px solid #25354b;border-radius:15px 15px 0 0;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
            @if($logo)
            <td width="42" style="width:42px;padding-right:12px;vertical-align:middle;"><img src="{{ $logo }}" width="36" height="36" alt="" style="display:block;width:36px;height:36px;object-fit:contain;border:0;"></td>
            @endif
            <td style="vertical-align:middle;font-size:22px;line-height:28px;font-weight:700;color:#f8fafc;">{{ $brand }}</td>
        </tr></table>
    </td></tr>

    <tr><td class="nm-section" style="padding:24px 24px 8px;">
        @if(!empty($heading))
            <h1 style="margin:0 0 14px;font-size:24px;line-height:31px;color:#f8fafc;font-weight:700;">{{ $heading }}</h1>
        @endif
        @foreach($blocks as $block)
            @if($block['type'] === 'marker')
                <p style="margin:0 0 16px;color:#64748b;font-size:11px;line-height:16px;text-align:center;">{{ $block['text'] }}</p>
            @elseif($block['type'] === 'text')
                <p style="margin:0 0 16px;font-size:15px;line-height:24px;color:#cbd5e1;word-wrap:break-word;overflow-wrap:anywhere;">{!! \Pterodactyl\Services\Nodexa\MailBody::html($block['text']) !!}</p>
            @elseif($block['type'] === 'details')
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#14243a" style="width:100%;margin:0 0 16px;table-layout:fixed;border:1px solid #293b53;border-radius:10px;border-collapse:separate;background-color:#14243a;">
                    @foreach($block['rows'] as [$label, $value])
                    <tr><td style="padding:11px 14px;{{ $loop->last ? '' : 'border-bottom:1px solid #293b53;' }}">
                        <div style="font-size:12px;line-height:18px;color:#a4b7d3;">{{ $label }}</div>
                        <div style="font-size:15px;line-height:22px;color:#f8fafc;font-weight:700;word-wrap:break-word;overflow-wrap:anywhere;">{{ $value }}</div>
                    </td></tr>
                    @endforeach
                </table>
            @elseif($block['type'] === 'button')
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 16px;">
                    <tr><td align="center" bgcolor="#315fc7" style="background-color:#315fc7;border-radius:8px;mso-padding-alt:14px 12px;">
                        <a href="{{ $block['url'] }}" style="display:block;padding:14px 12px;color:#ffffff;font-size:15px;font-weight:700;line-height:22px;text-align:center;text-decoration:none;border-radius:8px;mso-padding-alt:0;">{{ $block['label'] }} &#8594;</a>
                    </td></tr>
                </table>
            @endif
        @endforeach
    </td></tr>

    <tr><td class="nm-section" bgcolor="#0c1524" style="padding:16px 24px;border-top:1px solid #25354b;border-radius:0 0 15px 15px;color:#a4b7d3;font-size:11px;line-height:18px;">
        {{ $brand }}@if($cvr !== '') · CVR {{ $cvr }}@endif · {{ preg_replace('~^https?://~', '', rtrim((string) config('app.url'), '/')) }}
    </td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
