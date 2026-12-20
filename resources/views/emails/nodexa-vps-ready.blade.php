<!doctype html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ $texts['subject'] ?? 'Din VPS #' . $serviceId . ' er klar' }}</title>
    <style>
        @media only screen and (max-width: 480px) {
            .vps-outer { padding: 8px !important; }
            .vps-section { padding-left: 16px !important; padding-right: 16px !important; }
            .vps-heading { font-size: 24px !important; line-height: 30px !important; }
            .vps-brand { font-size: 20px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#080f1c;font-family:Arial,Helvetica,sans-serif;color:#e2e8f0;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;">Din VPS er klar. Se serveroplysninger og åbn dit kontrolpanel.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#080f1c" style="width:100%;background-color:#080f1c;">
<tr><td class="vps-outer" align="center" style="padding:20px 12px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#101b2c" style="width:100%;max-width:600px;background-color:#101b2c;border:1px solid #25354b;border-radius:16px;border-collapse:separate;table-layout:fixed;">
    <tr><td class="vps-section" bgcolor="#132239" style="padding:20px 24px;border-bottom:1px solid #25354b;border-radius:15px 15px 0 0;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="max-width:100%;">
            <tr>
                @if($logoUrl)
                <td width="42" style="width:42px;padding-right:12px;vertical-align:middle;"><img src="{{ $logoUrl }}" width="36" height="36" alt="" style="display:block;width:36px;height:36px;object-fit:contain;border:0;"></td>
                @endif
                <td style="vertical-align:middle;">
                    <div class="vps-brand" style="font-size:23px;line-height:28px;font-weight:700;color:#f8fafc;overflow-wrap:anywhere;">{{ $brand }}</div>
                    <div style="font-size:10px;line-height:16px;letter-spacing:1px;color:#a4b7d3;font-weight:700;">VPS HOSTING</div>
                </td>
            </tr>
        </table>
    </td></tr>
    <tr><td class="vps-section" style="padding:24px 24px 4px;">
        <span style="display:inline-block;background-color:#123a34;color:#a7f3d0;border:1px solid #23594b;border-radius:6px;padding:5px 10px;font-size:11px;line-height:16px;font-weight:700;letter-spacing:.5px;">&#10003; OPRETTET</span>
        <h1 class="vps-heading" style="margin:14px 0 10px;font-size:28px;line-height:35px;letter-spacing:-.4px;color:#f8fafc;font-weight:700;">{{ $texts['heading'] ?? 'Din VPS #' . $serviceId . ' er klar' }}</h1>
        <p style="margin:0 0 8px;font-size:15px;line-height:23px;color:#e2e8f0;">Hej {{ $name }},</p>
        <p style="margin:0 0 18px;font-size:15px;line-height:23px;color:#b7c5d9;">{!! nl2br(e($texts['intro'] ?? 'Din VPS er oprettet. Her finder du dine server- og loginoplysninger.')) !!}</p>
    </td></tr>
    <tr><td class="vps-section" style="padding:0 24px 16px;">
        <div style="margin:0 0 9px;color:#a4b7d3;font-size:11px;font-weight:700;line-height:16px;letter-spacing:1px;">SERVEROPLYSNINGER</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#14243a" style="width:100%;table-layout:fixed;border:1px solid #293b53;border-radius:10px;border-collapse:separate;background-color:#14243a;">
            <tr><td style="padding:13px 14px;border-bottom:1px solid #293b53;">
                <div style="font-size:12px;line-height:18px;color:#a4b7d3;">VPS-ID</div>
                <div style="font-size:16px;line-height:24px;color:#f8fafc;font-weight:700;">#{{ $serviceId }}</div>
            </td></tr>
            <tr><td style="padding:13px 14px;border-bottom:1px solid #293b53;">
                <div style="font-size:12px;line-height:18px;color:#a4b7d3;">Hostname</div>
                <div style="font-size:15px;line-height:23px;color:#f8fafc;font-weight:600;word-wrap:break-word;overflow-wrap:anywhere;">{{ $hostname }}</div>
            </td></tr>
            <tr><td style="padding:13px 14px;">
                <div style="font-size:12px;line-height:18px;color:#a4b7d3;">Operativsystem</div>
                <div style="font-size:15px;line-height:23px;color:#f8fafc;font-weight:600;word-wrap:break-word;overflow-wrap:anywhere;">{{ $os }}</div>
            </td></tr>
        </table>
    </td></tr>
    <tr><td class="vps-section" style="padding:0 24px 18px;">
        <div style="margin:0 0 9px;color:#a4b7d3;font-size:11px;font-weight:700;line-height:16px;letter-spacing:1px;">LOGINOPLYSNINGER</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#14243a" style="width:100%;table-layout:fixed;border:1px solid #293b53;border-radius:10px;border-collapse:separate;background-color:#14243a;">
            <tr><td style="padding:13px 14px;border-bottom:1px solid #293b53;">
                <div style="font-size:12px;line-height:18px;color:#a4b7d3;">Username</div>
                <div style="font-size:15px;line-height:23px;color:#f8fafc;font-weight:600;word-wrap:break-word;overflow-wrap:anywhere;">{{ $osUser ?? 'Se kontrolpanelet' }}</div>
            </td></tr>
            <tr><td style="padding:13px 14px;">
                <div style="font-size:12px;line-height:18px;color:#a4b7d3;margin-bottom:5px;">Password</div>
                @if($password !== null)
                <div style="padding:11px 10px;border:1px solid #344862;border-radius:6px;background-color:#0b1525;color:#f8fafc;font-family:Consolas,'Courier New',monospace;font-size:15px;line-height:23px;word-wrap:break-word;overflow-wrap:anywhere;word-break:break-all;white-space:pre-wrap;">{{ $password }}</div>
                @else
                <div style="font-size:14px;line-height:22px;color:#e2e8f0;">Hent / Vis i kontrolpanelet</div>
                @endif
            </td></tr>
        </table>
    </td></tr>
    <tr><td class="vps-section" style="padding:0 24px 18px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#19283a" style="width:100%;background-color:#19283a;border-left:3px solid #82a5e8;border-radius:5px;">
            <tr><td style="padding:12px 13px;color:#d0dced;font-size:13px;line-height:20px;">
                <strong style="color:#f1f5f9;">Sikkerhed</strong><br>
                @if($password !== null)
                Skift adgangskoden efter første login. Del ikke denne e-mail med andre.
                @else
                Hent din adgangskode i kontrolpanelet, når den er tilgængelig.
                @endif
            </td></tr>
        </table>
    </td></tr>
    <tr><td class="vps-section" style="padding:0 24px 24px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;">
            <tr><td align="center" bgcolor="#315fc7" style="background-color:#315fc7;border-radius:8px;mso-padding-alt:15px 12px;">
                <a href="{{ $panel }}" style="display:block;padding:15px 12px;color:#ffffff;font-size:15px;font-weight:700;line-height:22px;text-align:center;text-decoration:none;border-radius:8px;mso-padding-alt:0;">{{ $texts['button'] ?? 'Åbn VPS Control Panel' }} &#8594;</a>
            </td></tr>
        </table>
        <p style="margin:12px 0 0;color:#a4b7d3;font-size:12px;line-height:18px;text-align:center;">Administrér din VPS og dine loginoplysninger.</p>
        <p style="margin:24px 0 0;color:#cbd5e1;font-size:14px;line-height:22px;">Med venlig hilsen<br><strong style="color:#f1f5f9;">{{ $brand }}</strong></p>
    </td></tr>
    <tr><td class="vps-section" bgcolor="#0c1524" style="padding:16px 24px;border-top:1px solid #25354b;border-radius:0 0 15px 15px;color:#a4b7d3;font-size:11px;line-height:18px;">
        {{ $brand }} &middot; Automatisk VPS-leveringsmail
    </td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
