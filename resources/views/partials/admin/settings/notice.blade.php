@section('settings::notice')
    @if(config('pterodactyl.load_environment_only', false))
        <div class="nx-st-alert nx-st-alert--bad">
            <i class="fa fa-exclamation-triangle"></i>
            <p><strong>Indstillinger læses kun fra miljøfilen.</strong> Sæt <code>APP_ENVIRONMENT_ONLY=false</code> i <code>.env</code> for at kunne gemme ændringer her.</p>
        </div>
    @endif
@endsection
