{{-- Delete button for a quote. $full: big button with explanation (edit page) or a small icon button (list). --}}
@php
    $warning = match ($quote->status) {
        'sent' => 'Kunden har fået tilbuddet og kan ikke længere se eller acceptere det.',
        'accepted' => $quote->invoice_id ? 'Tilbuddet er accepteret. Fakturaen, der blev oprettet, slettes ikke.' : 'Tilbuddet er accepteret.',
        default => 'Det kan ikke fortrydes.',
    };
    $confirm = 'Slet tilbud ' . $quote->number . '? ' . $warning;
@endphp
<form method="POST" action="{{ route('admin.quotes.delete', $quote->id) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($confirm) }})" style="{{ $full ? 'margin-top:16px' : 'display:inline' }}">
    @csrf @method('DELETE')
    @unless($full)<input type="hidden" name="back" value="{{ url()->full() }}">@endunless
    @if($full)
        <button class="nx-st-btn nx-st-btn--danger" type="submit"><i class="fa fa-trash"></i> Slet tilbud</button>
        <p class="nx-st-hint" style="margin-top:6px">{{ $warning }}</p>
    @else
        <button class="nx-st-btn nx-st-btn--sm nx-st-btn--danger" type="submit" title="Slet tilbud {{ $quote->number }}" aria-label="Slet tilbud {{ $quote->number }}"><i class="fa fa-trash"></i></button>
    @endif
</form>
