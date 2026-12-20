{{--
    Billing email: invoices, reminders, receipts and quotes.
    $brand, $logoUrl, $preheader, $badge [text, tone: info|good|warn|bad], $heading, $name, $intro,
    $details [label => value], $items (description, quantity, total), $total, $notes, $button [label, url],
    $outro, $footer
--}}
@php
    $tones = [
        'info' => ['#16294a', '#bcd3ff', '#2d4a7c'],
        'good' => ['#123a34', '#a7f3d0', '#23594b'],
        'warn' => ['#3d2f12', '#fde68a', '#6b5320'],
        'bad' => ['#3e1820', '#fecdd3', '#6d2a36'],
    ];
    [$badgeBg, $badgeText, $badgeLine] = $tones[$badge['tone'] ?? 'info'] ?? $tones['info'];
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
@endphp
<!doctype html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ $heading }}</title>
    <style>
        @media only screen and (max-width: 480px) {
            .nb-outer { padding: 8px !important; }
            .nb-section { padding-left: 16px !important; padding-right: 16px !important; }
            .nb-heading { font-size: 23px !important; line-height: 29px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#080f1c;font-family:Arial,Helvetica,sans-serif;color:#e2e8f0;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;">{{ $preheader }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#080f1c" style="width:100%;background-color:#080f1c;">
<tr><td class="nb-outer" align="center" style="padding:20px 12px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#101b2c" style="width:100%;max-width:600px;background-color:#101b2c;border:1px solid #25354b;border-radius:16px;border-collapse:separate;table-layout:fixed;">
    <tr><td class="nb-section" bgcolor="#132239" style="padding:20px 24px;border-bottom:1px solid #25354b;border-radius:15px 15px 0 0;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="max-width:100%;">
            <tr>
                @if($logoUrl)
                <td width="42" style="width:42px;padding-right:12px;vertical-align:middle;"><img src="{{ $logoUrl }}" width="36" height="36" alt="" style="display:block;width:36px;height:36px;object-fit:contain;border:0;"></td>
                @endif
                <td style="vertical-align:middle;">
                    <div style="font-size:22px;line-height:28px;font-weight:700;color:#f8fafc;overflow-wrap:anywhere;">{{ $brand }}</div>
                    <div style="font-size:10px;line-height:16px;letter-spacing:1px;color:#a4b7d3;font-weight:700;">FAKTURERING</div>
                </td>
            </tr>
        </table>
    </td></tr>

    <tr><td class="nb-section" style="padding:24px 24px 6px;">
        <span style="display:inline-block;background-color:{{ $badgeBg }};color:{{ $badgeText }};border:1px solid {{ $badgeLine }};border-radius:6px;padding:5px 10px;font-size:11px;line-height:16px;font-weight:700;letter-spacing:.5px;">{{ $badge['text'] }}</span>
        <h1 class="nb-heading" style="margin:14px 0 10px;font-size:27px;line-height:34px;letter-spacing:-.4px;color:#f8fafc;font-weight:700;">{{ $heading }}</h1>
        <p style="margin:0 0 8px;font-size:15px;line-height:23px;color:#e2e8f0;">Hej {{ $name }},</p>
        <p style="margin:0 0 18px;font-size:15px;line-height:23px;color:#b7c5d9;">{{ $intro }}</p>
    </td></tr>

    @if(!empty($details))
    <tr><td class="nb-section" style="padding:0 24px 16px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#14243a" style="width:100%;table-layout:fixed;border:1px solid #293b53;border-radius:10px;border-collapse:separate;background-color:#14243a;">
            @foreach($details as $label => $value)
            <tr><td style="padding:12px 14px;{{ $loop->last ? '' : 'border-bottom:1px solid #293b53;' }}">
                <div style="font-size:12px;line-height:18px;color:#a4b7d3;">{{ $label }}</div>
                <div style="font-size:15px;line-height:23px;color:#f8fafc;font-weight:700;word-wrap:break-word;overflow-wrap:anywhere;">{{ $value }}</div>
            </td></tr>
            @endforeach
        </table>
    </td></tr>
    @endif

    @if(!empty($items) && count($items))
    <tr><td class="nb-section" style="padding:0 24px 16px;">
        <div style="margin:0 0 9px;color:#a4b7d3;font-size:11px;font-weight:700;line-height:16px;letter-spacing:1px;">SPECIFIKATION</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border:1px solid #293b53;border-radius:10px;border-collapse:separate;">
            @foreach($items as $item)
            <tr>
                <td style="padding:11px 14px;border-bottom:1px solid #293b53;font-size:14px;line-height:21px;color:#e2e8f0;word-wrap:break-word;overflow-wrap:anywhere;">
                    {{ $item->description }}@if((float) $item->quantity != 1)<span style="color:#a4b7d3;"> &times; {{ $qty($item->quantity) }}</span>@endif
                </td>
                <td align="right" style="padding:11px 14px;border-bottom:1px solid #293b53;font-size:14px;line-height:21px;color:#f8fafc;white-space:nowrap;vertical-align:top;">{{ $money($item->total) }}@if(!empty($cycles) && ($item->billing_cycle ?? 'one_time') !== 'one_time')<br><span style="color:#a4b7d3;font-size:12px;">{{ $cycles[$item->billing_cycle][0] ?? '' }}</span>@endif</td>
            </tr>
            @endforeach
            <tr>
                <td style="padding:12px 14px;font-size:15px;line-height:22px;color:#f8fafc;font-weight:700;">{{ $totalLabel ?? 'Total' }}</td>
                <td align="right" style="padding:12px 14px;font-size:17px;line-height:22px;color:#f8fafc;font-weight:700;white-space:nowrap;">{{ $total }}</td>
            </tr>
            @if(!empty($vatLine))
            <tr><td colspan="2" align="right" style="padding:0 14px 12px;font-size:12px;line-height:18px;color:#a4b7d3;">{{ $vatLine }}</td></tr>
            @endif
        </table>
    </td></tr>
    @endif

    @if(!empty($notes))
    <tr><td class="nb-section" style="padding:0 24px 16px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#19283a" style="width:100%;background-color:#19283a;border-left:3px solid #82a5e8;border-radius:5px;">
            <tr><td style="padding:12px 13px;color:#d0dced;font-size:13px;line-height:20px;">
                <strong style="color:#f1f5f9;">Bemærkninger</strong><br>{!! nl2br(e($notes)) !!}
            </td></tr>
        </table>
    </td></tr>
    @endif

    <tr><td class="nb-section" style="padding:4px 24px 24px;">
        @if(!empty($button))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;">
            <tr><td align="center" bgcolor="#315fc7" style="background-color:#315fc7;border-radius:8px;mso-padding-alt:15px 12px;">
                <a href="{{ $button['url'] }}" style="display:block;padding:15px 12px;color:#ffffff;font-size:15px;font-weight:700;line-height:22px;text-align:center;text-decoration:none;border-radius:8px;mso-padding-alt:0;">{{ $button['label'] }} &#8594;</a>
            </td></tr>
        </table>
        @endif
        @if(!empty($outro))
        <p style="margin:14px 0 0;color:#a4b7d3;font-size:13px;line-height:20px;text-align:center;">{{ $outro }}</p>
        @endif
        <p style="margin:24px 0 0;color:#cbd5e1;font-size:14px;line-height:22px;">Med venlig hilsen<br><strong style="color:#f1f5f9;">{{ $brand }}</strong></p>
    </td></tr>

    <tr><td class="nb-section" bgcolor="#0c1524" style="padding:16px 24px;border-top:1px solid #25354b;border-radius:0 0 15px 15px;color:#a4b7d3;font-size:11px;line-height:18px;">
        {!! nl2br(e($footer)) !!}
    </td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
