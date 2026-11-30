@php
    // "de", "DE" or "us.nyc.lvl3" -> regional-indicator flag; otherwise a globe.
    $nxFlagCode = strtoupper((string) preg_replace('/[^A-Za-z].*$/s', '', (string) $short));
    $nxFlag = strlen($nxFlagCode) === 2 && ! in_array($nxFlagCode, ['EU', 'UN'], true)
        ? mb_chr(0x1F1E6 + ord($nxFlagCode[0]) - 65) . mb_chr(0x1F1E6 + ord($nxFlagCode[1]) - 65)
        : null;
@endphp
<span class="nx-lo-flag {{ $class ?? '' }}" aria-hidden="true">@if($nxFlag){{ $nxFlag }}@else<i class="fa fa-globe"></i>@endif</span>
