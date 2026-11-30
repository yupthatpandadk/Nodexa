@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'navigation'])

@section('title', 'Navigation')

@section('content-header')
    <h1>Navigation <small>Redigér menuen øverst på hjemmesiden.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.settings') }}">Settings</a></li>
        <li class="active">Navigation</li>
    </ol>
@endsection

@section('content')
    @yield('settings::nav')
    @php
        $rows = old('items', $items);
    @endphp
    <style>
        .nx-nav-help {margin:0 0 16px;color:#9badc5;line-height:1.6}
        .nx-nav-preview {display:flex;flex-wrap:wrap;gap:4px;padding:5px;margin:0 0 20px;border:1px solid #2b3445;border-radius:999px;background:#0e1420;width:max-content;max-width:100%}
        .nx-nav-preview span {padding:7px 13px;border-radius:999px;color:#c9d2df;font-size:12px;font-weight:600}
        .nx-nav-preview span:first-child {background:#222a38;color:#fff}
        .nx-nav-preview em {padding:7px 13px;color:#6b7a90;font-size:12px;font-style:normal}
        .nx-nav-table {width:100%;border-collapse:separate;border-spacing:0 8px}
        .nx-nav-table th {font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#7f8ea5;padding:0 8px}
        .nx-nav-table td {padding:10px 8px;background:#111827;border-top:1px solid #253042;border-bottom:1px solid #253042;vertical-align:middle}
        .nx-nav-table td:first-child {border-left:1px solid #253042;border-radius:10px 0 0 10px;width:70px}
        .nx-nav-table td:last-child {border-right:1px solid #253042;border-radius:0 10px 10px 0;width:60px;text-align:right}
        .nx-nav-table tr.is-hidden td {opacity:.55}
        .nx-nav-move {display:flex;gap:4px}
        .nx-nav-move button,.nx-nav-remove {width:30px;height:30px;padding:0;border-radius:7px;border:1px solid #2f3b50;background:#0d1320;color:#c9d2df}
        .nx-nav-move button:disabled {opacity:.3}
        .nx-nav-remove {color:#f08b8b;border-color:#4a2a2f}
        .nx-nav-check {display:flex;align-items:center;gap:6px;margin:0;font-weight:500;color:#c9d2df;white-space:nowrap}
        .nx-nav-actions {display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between}
        @media (max-width: 767px) {
            .nx-nav-table thead {display:none}
            .nx-nav-table tr {display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px;padding:10px;border:1px solid #253042;border-radius:10px;background:#111827}
            .nx-nav-table td {display:block;padding:0;background:none;border:0!important;border-radius:0!important;width:auto!important;text-align:left!important}
            .nx-nav-table td.nx-col-label,.nx-nav-table td.nx-col-url {grid-column:1/-1}
        }
    </style>

    <div class="row">
        <div class="col-xs-12">
            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title"><i class="fa fa-bars"></i>&nbsp; Hovedmenu</h3>
                </div>
                <form action="{{ route('admin.settings.navigation.update') }}" method="POST" id="nxNavForm">
                    @csrf
                    @method('PATCH')
                    <div class="box-body">
                        <p class="nx-nav-help">
                            Linkene vises i menuen på hjemmesiden, både på computer og telefon. Brug en sti på siden som <code>/hosting</code>
                            eller en fuld adresse som <code>https://discord.gg/…</code>. Skjulte links bliver gemt, men vises ikke.
                            Højst {{ $maxItems }} links.
                        </p>

                        @if($errors->has('items'))
                            <div class="alert alert-danger">{{ $errors->first('items') }}</div>
                        @endif

                        <div class="nx-nav-preview" id="nxNavPreview" aria-label="Forhåndsvisning af menuen"></div>

                        <table class="nx-nav-table">
                            <thead>
                                <tr><th>Rækkefølge</th><th>Navn</th><th>Adresse</th><th>Vis</th><th>Ny fane</th><th></th></tr>
                            </thead>
                            <tbody id="nxNavRows">
                                @foreach($rows as $i => $item)
                                    <tr @class(['is-hidden' => empty($item['enabled'])])>
                                        <td><div class="nx-nav-move"><button type="button" data-move="-1" aria-label="Flyt op"><i class="fa fa-arrow-up"></i></button><button type="button" data-move="1" aria-label="Flyt ned"><i class="fa fa-arrow-down"></i></button></div></td>
                                        <td class="nx-col-label"><input class="form-control" name="items[{{ $i }}][label]" value="{{ $item['label'] ?? '' }}" maxlength="40" placeholder="Fx Game servere" aria-label="Navn"></td>
                                        <td class="nx-col-url"><input class="form-control" name="items[{{ $i }}][url]" value="{{ $item['url'] ?? '' }}" maxlength="255" placeholder="/hosting" aria-label="Adresse"></td>
                                        <td><input type="hidden" name="items[{{ $i }}][enabled]" value="0"><label class="nx-nav-check"><input type="checkbox" name="items[{{ $i }}][enabled]" value="1" @checked(!empty($item['enabled']))> Vis</label></td>
                                        <td><input type="hidden" name="items[{{ $i }}][new_tab]" value="0"><label class="nx-nav-check"><input type="checkbox" name="items[{{ $i }}][new_tab]" value="1" @checked(!empty($item['new_tab']))> Ny fane</label></td>
                                        <td><button type="button" class="nx-nav-remove" data-remove aria-label="Fjern link"><i class="fa fa-trash"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        <template id="nxNavTemplate">
                            <tr>
                                <td><div class="nx-nav-move"><button type="button" data-move="-1" aria-label="Flyt op"><i class="fa fa-arrow-up"></i></button><button type="button" data-move="1" aria-label="Flyt ned"><i class="fa fa-arrow-down"></i></button></div></td>
                                <td class="nx-col-label"><input class="form-control" data-field="label" maxlength="40" placeholder="Fx Discord" aria-label="Navn"></td>
                                <td class="nx-col-url"><input class="form-control" data-field="url" maxlength="255" placeholder="https://discord.gg/…" aria-label="Adresse"></td>
                                <td><input type="hidden" data-field="enabled" value="0"><label class="nx-nav-check"><input type="checkbox" data-field="enabled" value="1" checked> Vis</label></td>
                                <td><input type="hidden" data-field="new_tab" value="0"><label class="nx-nav-check"><input type="checkbox" data-field="new_tab" value="1"> Ny fane</label></td>
                                <td><button type="button" class="nx-nav-remove" data-remove aria-label="Fjern link"><i class="fa fa-trash"></i></button></td>
                            </tr>
                        </template>
                    </div>
                    <div class="box-footer nx-nav-actions">
                        <button type="button" class="btn btn-default" id="nxNavAdd"><i class="fa fa-plus"></i> Tilføj link</button>
                        <button type="submit" class="btn btn-primary"><i class="fa fa-check"></i> Gem menu</button>
                    </div>
                </form>
            </div>

            <form action="{{ route('admin.settings.navigation.reset') }}" method="POST" onsubmit="return confirm('Nulstil menuen til standardlinks? Dine egne links bliver fjernet.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-link" style="padding-left:0;color:#9badc5"><i class="fa fa-undo"></i> Nulstil til standardlinks</button>
            </form>
        </div>
    </div>

    <script>
        (() => {
            const rows = document.getElementById('nxNavRows');
            const template = document.getElementById('nxNavTemplate');
            const preview = document.getElementById('nxNavPreview');
            const addButton = document.getElementById('nxNavAdd');
            const max = {{ (int) $maxItems }};

            const renumber = () => {
                Array.from(rows.children).forEach((row, index) => {
                    row.querySelectorAll('input').forEach((input) => {
                        const field = input.dataset.field || (input.name.match(/\]\[(\w+)\]$/) || [])[1];
                        if (field) {
                            input.dataset.field = field;
                            input.name = `items[${index}][${field}]`;
                        }
                    });
                    const up = row.querySelector('[data-move="-1"]');
                    const down = row.querySelector('[data-move="1"]');
                    if (up) up.disabled = index === 0;
                    if (down) down.disabled = index === rows.children.length - 1;
                    const visible = row.querySelector('input[type="checkbox"][data-field="enabled"]');
                    row.classList.toggle('is-hidden', !!visible && !visible.checked);
                });
                addButton.disabled = rows.children.length >= max;
                renderPreview();
            };

            const renderPreview = () => {
                preview.textContent = '';
                const labels = Array.from(rows.children)
                    .filter((row) => row.querySelector('input[type="checkbox"][data-field="enabled"]')?.checked)
                    .map((row) => row.querySelector('[data-field="label"]').value.trim())
                    .filter(Boolean);
                if (!labels.length) {
                    const empty = document.createElement('em');
                    empty.textContent = 'Ingen synlige links';
                    preview.appendChild(empty);
                }
                labels.forEach((label) => {
                    const span = document.createElement('span');
                    span.textContent = label;
                    preview.appendChild(span);
                });
            };

            rows.addEventListener('click', (event) => {
                const button = event.target.closest('button');
                if (!button) return;
                const row = button.closest('tr');
                if (button.hasAttribute('data-remove')) {
                    row.remove();
                } else if (button.dataset.move === '-1' && row.previousElementSibling) {
                    rows.insertBefore(row, row.previousElementSibling);
                } else if (button.dataset.move === '1' && row.nextElementSibling) {
                    rows.insertBefore(row.nextElementSibling, row);
                }
                renumber();
            });
            rows.addEventListener('input', renderPreview);
            rows.addEventListener('change', renumber);

            addButton.addEventListener('click', () => {
                if (rows.children.length >= max) return;
                rows.appendChild(template.content.firstElementChild.cloneNode(true));
                renumber();
                rows.lastElementChild.querySelector('[data-field="label"]').focus();
            });

            renumber();
        })();
    </script>
@endsection
