<!doctype html>
<html lang="da"><body style="margin:0;background:#07111f;font-family:Arial,sans-serif;color:#dbeafe">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#07111f;padding:24px 12px"><tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#0c1728;border:1px solid #203653;border-radius:14px">
<tr><td style="padding:24px;background:#0b1e35">
@if($logoUrl)<img src="{{ $logoUrl }}" alt="" width="42" height="42" style="object-fit:contain;vertical-align:middle;margin-right:10px">@endif
<strong style="font-size:22px;color:white">{{ $brand }}</strong>
</td></tr>
<tr><td style="padding:28px;line-height:1.6;color:#dbeafe">
<h1 style="font-size:23px;color:white;margin:0 0 16px">Din VPS #{{ $serviceId }} er klar</h1>
<p>Hej {{ $name }},</p>
<p>Din VPS er nu oprettet. Du kan administrere den fra dit kontrolpanel.</p>
<table width="100%" cellpadding="8" cellspacing="0" style="background:#10243a;border-radius:8px;color:#e5edf7;font-size:14px;word-break:break-word">
<tr><td>VPS-ID</td><td>#{{ $serviceId }}</td></tr>
<tr><td>Hostname</td><td>{{ $hostname }}</td></tr>
<tr><td>Operativsystem</td><td>{{ $os }}</td></tr>
<tr><td>Username</td><td>{{ $osUser ?? 'Se kontrolpanelet' }}</td></tr>
<tr><td>Password</td><td>@if($password !== null)<span style="font-family:monospace;white-space:pre-wrap">{{ $password }}</span>@else Hent / Vis i kontrolpanelet @endif</td></tr>
</table>
@if($password !== null)
<p style="font-size:13px">Skift adgangskoden efter første login, og del ikke denne e-mail med andre.</p>
@else
<p style="font-size:13px">Du kan hente adgangskoden sikkert fra VPS-siden, når den er tilgængelig.</p>
@endif
<p style="margin:26px 0"><a href="{{ $panel }}" style="display:inline-block;background:#315fc7;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold">Åbn VPS Control Panel</a></p>
<p>Med venlig hilsen<br>{{ $brand }}</p>
</td></tr>
</table></td></tr></table>
</body></html>
