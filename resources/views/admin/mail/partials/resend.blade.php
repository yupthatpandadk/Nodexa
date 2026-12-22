{{-- Resend a logged mail. Needs $email (log row) and optionally $customerEmail. --}}
@php
    $nxResendable = \Pterodactyl\Services\Nodexa\MailResendService::canResend($email);
    $nxTo = $customerEmail ?? $email->recipient;
    $nxOptions = array_values(array_unique(array_filter([$customerEmail ?? null, $email->recipient])));
    $nxListId = 'nxResendTo' . $email->id;
@endphp
<section class="nx-st-card">
    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-paper-plane"></i></span><div><h2>Send igen</h2><p>Sender mailen igen med samme emne og indhold. Kontaktpersoner får kopi som normalt.</p></div></div>
    <div class="nx-st-card-body">
        @if($nxResendable)
            <form method="POST" action="{{ route('admin.mail.sent.resend', $email->id) }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Send mailen igen til ' + this.to.value + '?')) return false; this.dataset.ok = 1; return true;">
                @csrf
                <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
                <label class="sr-only" for="{{ $nxListId }}-input">Modtager</label>
                <input id="{{ $nxListId }}-input" type="email" name="to" required maxlength="191" value="{{ $nxTo }}" list="{{ $nxListId }}" style="flex:1;min-width:220px" autocomplete="off">
                <datalist id="{{ $nxListId }}">@foreach($nxOptions as $o)<option value="{{ $o }}">@endforeach</datalist>
                <button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-paper-plane"></i> Send igen</button>
            </form>
            @if(isset($customerEmail) && $customerEmail !== $email->recipient)
                <p class="nx-st-hint" style="margin:8px 0 0">Mailen blev sendt til {{ $email->recipient }}. Kundens e-mail er nu {{ $customerEmail }}.</p>
            @endif
        @else
            <div class="nx-st-alert nx-st-alert--info" style="margin:0"><i class="fa fa-lock"></i><p>Denne mail kan ikke sendes igen, fordi indholdet ikke er gemt. Den indeholdt et link til at logge ind eller nulstille adgangskoden. Send en ny fra brugerens side i stedet.</p></div>
        @endif
    </div>
</section>
