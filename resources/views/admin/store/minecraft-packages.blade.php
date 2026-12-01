{{-- Minecraft block-tier package generator (included from admin/store/egg-packages). --}}
<form method="POST" action="{{ route('admin.store.egg-packages.minecraft.generate') }}" class="nx-st-card" style="margin-bottom:18px">
    @csrf
    <div class="nx-st-card-head">
        <span class="nx-st-card-icon"><i class="fa fa-cubes"></i></span>
        <div><h2>Minecraft-pakker</h2><p>Dirt til Obsidian. Kunden vælger selv Paper, Fabric, Forge osv. ved bestillingen.</p></div>
        <span class="nx-st-badge"><i class="fa fa-eye-slash"></i> Oprettes skjult</span>
    </div>
    <div class="nx-st-card-body">
        @if($minecraftDefaultEgg)
            <p class="nx-st-hint" style="margin:0 0 14px"><i class="fa fa-magic"></i> Teknisk standard-egg: <strong>{{ $minecraftDefaultEgg->name }}</strong> · {{ $minecraftDefaultEgg->nest?->name }} (#{{ $minecraftDefaultEgg->id }}). CPU er i procent, hvor 100 % ≈ én tråd.</p>
        @else
            <div class="nx-st-alert nx-st-alert--warn" style="margin:0 0 14px"><i class="fa fa-exclamation-triangle"></i><p>Der er intet almindeligt Minecraft-server-egg i Minecraft-nestet. Installér fx Paper eller Vanilla. Proxy-eggs som BungeeCord kan ikke bruges.</p></div>
        @endif

        <div class="nx-ep-tiers">
            @foreach($minecraftProfiles as $tier => $profile)
                <div class="nx-ep-tier">
                    <label class="nx-ep-tier-top" for="minecraft-tier-{{ $tier }}">
                        <input id="minecraft-tier-{{ $tier }}" type="checkbox" name="tiers[]" value="{{ $tier }}" @checked(in_array($tier, old('tiers', array_keys($minecraftProfiles)), true))>
                        <span class="nx-minecraft-avatar nx-minecraft-avatar--{{ $tier }}" aria-hidden="true"></span>
                        <span><strong>{{ $profile['name'] }}</strong>@if($tier === 'stone')<small>Populær</small>@endif</span>
                    </label>
                    <div class="nx-ep-specs">
                        <span><b>{{ number_format($profile['memory'] / 1024, ($profile['memory'] % 1024 ? 1 : 0), ',', '.') }} GB</b> RAM</span>
                        <span><b>{{ $profile['cpu'] }}%</b> CPU</span>
                        <span><b>{{ $profile['disk'] / 1024 }} GB</b> disk</span>
                    </div>
                    <small class="nx-ep-meta">{{ $profile['databases'] }} DB · {{ $profile['backups'] }} backups · {{ $profile['allocations'] }} {{ $profile['allocations'] === 1 ? 'port' : 'porte' }}</small>
                    <div class="nx-sv-unit"><input id="minecraft-price-{{ $tier }}" type="number" name="prices[{{ $tier }}]" min="0.01" max="99999" step="0.01" value="{{ old('prices.' . $tier, $profile['price']) }}" aria-label="Pris for {{ $profile['name'] }}"><span>kr/md</span></div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="nx-st-card-foot">
        <span class="nx-st-hint" style="margin:0"><i class="fa fa-lock"></i> Godkend pakkerne under Storefront, før kunderne kan bestille. Eksisterende pakker ændres ikke.</span>
        <button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled(! $minecraftDefaultEgg)><i class="fa fa-plus-circle"></i> Opret valgte pakker</button>
    </div>
</form>
