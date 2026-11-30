@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'navigation'])

@section('title', 'Navigation')

@section('content-header')
@endsection

@section('content')
@php $rows = old('items', $items); @endphp
<div class="nx-st">
    @yield('settings::nav')

    <form action="{{ route('admin.settings.navigation.update') }}" method="POST" id="nxNavForm" data-nx-dirty>
        @csrf
        @method('PATCH')
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-bars"></i></span>
                <div><h2>Hovedmenu</h2><p>Vises øverst på hjemmesiden og i telefonmenuen.</p></div>
                <span class="nx-st-badge" id="nxNavCount"></span>
            </div>
            <div class="nx-st-card-body">
                <p class="nx-st-subhead">Forhåndsvisning</p>
                <div class="nx-st-navpreview" aria-label="Forhåndsvisning af menuen">
                    <div class="nx-st-navpreview-brand"><span>{{ mb_substr(config('app.name', 'N'), 0, 1) }}</span>{{ config('app.name', 'Nodexa') }}</div>
                    <div class="nx-st-navpreview-links" id="nxNavPreview"></div>
                    <span class="nx-st-navpreview-cta">Kom i gang</span>
                </div>

                <p class="nx-st-subhead">Links</p>
                <div class="nx-st-navrows" id="nxNavRows">
                    @foreach($rows as $i => $item)
                        <div @class(['nx-st-navrow', 'is-hidden' => empty($item['enabled'])])>
                            <div class="nx-st-navrow-grip">
                                <span class="nx-st-navrow-num"></span>
                                <div class="nx-st-navrow-move"><button type="button" data-move="-1" aria-label="Flyt op"><i class="fa fa-chevron-up"></i></button><button type="button" data-move="1" aria-label="Flyt ned"><i class="fa fa-chevron-down"></i></button></div>
                            </div>
                            <input type="text" name="items[{{ $i }}][label]" value="{{ $item['label'] ?? '' }}" maxlength="40" placeholder="Navn, fx Game servere" aria-label="Navn">
                            <div class="nx-st-input-icon nx-st-navrow-url"><i class="fa fa-link"></i><input type="text" name="items[{{ $i }}][url]" value="{{ $item['url'] ?? '' }}" maxlength="255" placeholder="/hosting eller https://…" aria-label="Adresse"></div>
                            <div class="nx-st-chips">
                                <input type="hidden" name="items[{{ $i }}][enabled]" value="0">
                                <label class="nx-st-chip"><input type="checkbox" name="items[{{ $i }}][enabled]" value="1" @checked(!empty($item['enabled']))><span><i class="fa fa-eye"></i> Vis</span></label>
                                <input type="hidden" name="items[{{ $i }}][new_tab]" value="0">
                                <label class="nx-st-chip"><input type="checkbox" name="items[{{ $i }}][new_tab]" value="1" @checked(!empty($item['new_tab']))><span><i class="fa fa-external-link"></i> Ny fane</span></label>
                            </div>
                            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--danger nx-st-navrow-del" data-remove aria-label="Fjern link"><i class="fa fa-trash-o"></i></button>
                        </div>
                    @endforeach
                </div>
                <div class="nx-st-empty" id="nxNavEmpty" hidden><i class="fa fa-bars"></i>Ingen links endnu. Tilføj det første nedenfor.</div>

                <template id="nxNavTemplate">
                    <div class="nx-st-navrow">
                        <div class="nx-st-navrow-grip">
                            <span class="nx-st-navrow-num"></span>
                            <div class="nx-st-navrow-move"><button type="button" data-move="-1" aria-label="Flyt op"><i class="fa fa-chevron-up"></i></button><button type="button" data-move="1" aria-label="Flyt ned"><i class="fa fa-chevron-down"></i></button></div>
                        </div>
                        <input type="text" data-field="label" maxlength="40" placeholder="Navn, fx Discord" aria-label="Navn">
                        <div class="nx-st-input-icon nx-st-navrow-url"><i class="fa fa-link"></i><input type="text" data-field="url" maxlength="255" placeholder="https://discord.gg/…" aria-label="Adresse"></div>
                        <div class="nx-st-chips">
                            <input type="hidden" data-field="enabled" value="0">
                            <label class="nx-st-chip"><input type="checkbox" data-field="enabled" value="1" checked><span><i class="fa fa-eye"></i> Vis</span></label>
                            <input type="hidden" data-field="new_tab" value="0">
                            <label class="nx-st-chip"><input type="checkbox" data-field="new_tab" value="1"><span><i class="fa fa-external-link"></i> Ny fane</span></label>
                        </div>
                        <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--danger nx-st-navrow-del" data-remove aria-label="Fjern link"><i class="fa fa-trash-o"></i></button>
                    </div>
                </template>

                <button type="button" class="nx-st-btn" id="nxNavAdd" style="margin-top:12px;width:100%;border-style:dashed"><i class="fa fa-plus"></i> Tilføj link</button>
                <p class="nx-st-note">Brug en sti som <code>/hosting</code> eller en fuld adresse som <code>https://discord.gg/…</code>. Skjulte links bliver gemt, men vises ikke. Højst {{ $maxItems }} links.</p>
            </div>
        </section>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Menuen er ændret. Husk at gemme">Menuen er gemt</span></p>
            <div class="nx-st-actions">
                <button type="submit" form="nxNavReset" class="nx-st-btn nx-st-btn--ghost"><i class="fa fa-undo"></i> Nulstil</button>
                <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem menu</button>
            </div>
        </div>
    </form>
    <form action="{{ route('admin.settings.navigation.reset') }}" method="POST" id="nxNavReset" onsubmit="return confirm('Nulstil menuen til standardlinks? Dine egne links bliver fjernet.');">
        @csrf
        @method('DELETE')
    </form>
</div>

<script>
(() => {
    const rows = document.getElementById('nxNavRows');
    const template = document.getElementById('nxNavTemplate');
    const preview = document.getElementById('nxNavPreview');
    const addButton = document.getElementById('nxNavAdd');
    const counter = document.getElementById('nxNavCount');
    const empty = document.getElementById('nxNavEmpty');
    const form = document.getElementById('nxNavForm');
    const max = {{ (int) $maxItems }};

    const renderPreview = () => {
        preview.textContent = '';
        const items = Array.from(rows.children)
            .filter((row) => row.querySelector('input[type="checkbox"][data-field="enabled"]')?.checked)
            .map((row) => ({
                label: row.querySelector('[data-field="label"]').value.trim(),
                external: row.querySelector('input[type="checkbox"][data-field="new_tab"]')?.checked,
            }))
            .filter((item) => item.label);
        if (!items.length) {
            const none = document.createElement('em');
            none.textContent = 'Ingen synlige links';
            preview.appendChild(none);
        }
        items.forEach((item) => {
            const span = document.createElement('span');
            span.textContent = item.label;
            if (item.external) {
                const icon = document.createElement('i');
                icon.className = 'fa fa-external-link';
                span.appendChild(icon);
            }
            preview.appendChild(span);
        });
    };

    const renumber = () => {
        const all = Array.from(rows.children);
        all.forEach((row, index) => {
            row.querySelectorAll('input').forEach((input) => {
                const field = input.dataset.field || (input.name.match(/\]\[(\w+)\]$/) || [])[1];
                if (field) {
                    input.dataset.field = field;
                    input.name = `items[${index}][${field}]`;
                }
            });
            row.querySelector('.nx-st-navrow-num').textContent = index + 1;
            row.querySelector('[data-move="-1"]').disabled = index === 0;
            row.querySelector('[data-move="1"]').disabled = index === all.length - 1;
            const visible = row.querySelector('input[type="checkbox"][data-field="enabled"]');
            row.classList.toggle('is-hidden', !!visible && !visible.checked);
        });
        addButton.disabled = all.length >= max;
        counter.textContent = `${all.length} / ${max} links`;
        empty.hidden = all.length > 0;
        renderPreview();
    };

    rows.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const row = button.closest('.nx-st-navrow');
        if (button.hasAttribute('data-remove')) {
            row.remove();
        } else if (button.dataset.move === '-1' && row.previousElementSibling) {
            rows.insertBefore(row, row.previousElementSibling);
        } else if (button.dataset.move === '1' && row.nextElementSibling) {
            rows.insertBefore(row.nextElementSibling, row);
        } else {
            return;
        }
        renumber();
        form.dispatchEvent(new Event('nx:dirty'));
    });
    rows.addEventListener('input', renderPreview);
    rows.addEventListener('change', renumber);

    addButton.addEventListener('click', () => {
        if (rows.children.length >= max) return;
        rows.appendChild(template.content.firstElementChild.cloneNode(true));
        renumber();
        form.dispatchEvent(new Event('nx:dirty'));
        rows.lastElementChild.querySelector('[data-field="label"]').focus();
    });

    renumber();
})();
</script>
@endsection
