@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Ressourcer
@endsection

@section('content-header')
@endsection

@section('content')
@php $oom = (string) (int) old('oom_disabled', $server->oom_disabled); @endphp
<div class="nx-st nx-db nx-mg nx-nv nx-sv nx-skin">
    @include('admin.servers.partials.navigation')

    <form action="{{ route('admin.servers.view.build', $server->id) }}" method="POST" data-nx-dirty>
        @csrf
        <div class="nx-st-cols nx-st-cols--even">
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-microchip"></i></span>
                        <div><h2>Ressourcer</h2><p><code>0</code> betyder ubegrænset.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-grid">
                            <div class="nx-st-field">
                                <label for="sb-mem">RAM</label>
                                <div class="nx-sv-unit"><input id="sb-mem" type="text" inputmode="numeric" name="memory" data-multiplicator="true" value="{{ old('memory', $server->memory) }}"><span>MiB</span></div>
                                <p class="nx-st-hint" data-gib-for="sb-mem"></p>
                            </div>
                            <div class="nx-st-field">
                                <label for="sb-swap">Swap</label>
                                <div class="nx-sv-unit"><input id="sb-swap" type="text" inputmode="numeric" name="swap" data-multiplicator="true" value="{{ old('swap', $server->swap) }}"><span>MiB</span></div>
                                <p class="nx-st-hint"><code>0</code> slår fra, <code>-1</code> er ubegrænset.</p>
                            </div>
                            <div class="nx-st-field">
                                <label for="sb-disk">Disk</label>
                                <div class="nx-sv-unit"><input id="sb-disk" type="text" inputmode="numeric" name="disk" value="{{ old('disk', $server->disk) }}"><span>MiB</span></div>
                                <p class="nx-st-hint" data-gib-for="sb-disk"></p>
                            </div>
                            <div class="nx-st-field">
                                <label for="sb-cpu">CPU</label>
                                <div class="nx-sv-unit"><input id="sb-cpu" type="text" inputmode="numeric" name="cpu" value="{{ old('cpu', $server->cpu) }}"><span>%</span></div>
                                <p class="nx-st-hint">100 % svarer til én CPU-tråd.</p>
                            </div>
                        </div>
                        <p class="nx-st-hint" style="margin-top:12px">Bruger serveren mere disk end grænsen, stoppes den sikkert og kan ikke starte, før der er ryddet op.</p>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-cogs"></i></span>
                        <div><h2>Avanceret</h2><p>Lad stå, hvis du er i tvivl.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-grid">
                            <div class="nx-st-field">
                                <label for="sb-threads">CPU-fastlåsning <span class="nx-st-opt">valgfri</span></label>
                                <input id="sb-threads" type="text" name="threads" autocomplete="off" spellcheck="false" placeholder="Alle tråde" value="{{ old('threads', $server->threads) }}">
                                <p class="nx-st-hint">Fx <code>0</code>, <code>0-1,3</code> eller <code>0,1,3,4</code>.</p>
                            </div>
                            <div class="nx-st-field">
                                <label for="sb-io">Block IO-vægt</label>
                                <input id="sb-io" type="text" inputmode="numeric" name="io" value="{{ old('io', $server->io) }}">
                                <p class="nx-st-hint">Mellem <code>10</code> og <code>1000</code>. Standard er <code>500</code>.</p>
                            </div>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">OOM-killer</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" name="oom_disabled" value="1" @checked($oom === '1')><span><i class="fa fa-shield"></i> Slået fra</span></label>
                                <label><input type="radio" name="oom_disabled" value="0" @checked($oom === '0')><span><i class="fa fa-bolt"></i> Slået til</span></label>
                            </div>
                            <p class="nx-st-hint">Slået til kan processen blive lukket uventet, når den rammer RAM-grænsen.</p>
                        </div>
                    </div>
                </section>
            </div>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-th-large"></i></span>
                        <div><h2>Funktionsgrænser</h2><p>Hvor mange ejeren selv må oprette.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-grid nx-st-grid--3">
                            <div class="nx-st-field">
                                <label for="sb-db">Databaser</label>
                                <input id="sb-db" type="text" inputmode="numeric" name="database_limit" value="{{ old('database_limit', $server->database_limit) }}">
                            </div>
                            <div class="nx-st-field">
                                <label for="sb-al">Porte</label>
                                <input id="sb-al" type="text" inputmode="numeric" name="allocation_limit" value="{{ old('allocation_limit', $server->allocation_limit) }}">
                            </div>
                            <div class="nx-st-field">
                                <label for="sb-bk">Backups</label>
                                <input id="sb-bk" type="text" inputmode="numeric" name="backup_limit" value="{{ old('backup_limit', $server->backup_limit) }}">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-plug"></i></span>
                        <div><h2>Porte</h2><p>Hovedadresse og ekstra porte.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pAllocation">Hovedport</label>
                            <select id="pAllocation" name="allocation_id">
                                @foreach ($assigned as $assignment)
                                    <option value="{{ $assignment->id }}" @selected($assignment->id === $server->allocation_id)>{{ $assignment->alias }}:{{ $assignment->port }}</option>
                                @endforeach
                            </select>
                            <p class="nx-st-hint">Adressen spillerne forbinder til.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pAddAllocations">Tilføj porte</label>
                            <select name="add_allocations[]" multiple id="pAddAllocations" data-placeholder="Vælg ledige porte">
                                @foreach ($unassigned as $assignment)
                                    <option value="{{ $assignment->id }}">{{ $assignment->alias }}:{{ $assignment->port }}</option>
                                @endforeach
                            </select>
                            <p class="nx-st-hint">Samme port på to forskellige IP'er kan ikke tildeles én server.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pRemoveAllocations">Fjern porte</label>
                            <select name="remove_allocations[]" multiple id="pRemoveAllocations" data-placeholder="Vælg porte, der skal fjernes">
                                @foreach ($assigned as $assignment)
                                    <option value="{{ $assignment->id }}">{{ $assignment->alias }}:{{ $assignment->port }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem ressourcer</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    $('#pAddAllocations, #pRemoveAllocations').each(function () { $(this).select2({ placeholder: $(this).data('placeholder'), width: '100%' }); });
    $('#pAllocation').select2({ width: '100%' });
    document.querySelectorAll('[data-gib-for]').forEach(function (hint) {
        var input = document.getElementById(hint.getAttribute('data-gib-for'));
        function show() { var v = parseInt(input.value, 10); hint.textContent = v > 0 ? '≈ ' + (v / 1024).toLocaleString('da-DK', { maximumFractionDigits: 1 }) + ' GiB' : (v === 0 ? 'Ubegrænset' : ''); }
        input.addEventListener('input', show); show();
    });
    </script>
@endsection
