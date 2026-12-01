@extends('layouts.admin')

@section('title', $server->name . ': Filer')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-node-view.css') }}?v=1a">
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
@php
    $parent = '';
    if ($path !== '') {
        $bits = explode('/', $path);
        array_pop($bits);
        $parent = implode('/', $bits);
    }
    $crumbs = [];
    $acc = '';
    foreach (array_filter(explode('/', $path), 'strlen') as $part) {
        $acc = ltrim($acc . '/' . $part, '/');
        $crumbs[] = [$part, $acc];
    }
    $fmt = function ($bytes) {
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        if ($bytes >= 1024) return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        return $bytes . ' B';
    };
    $prefix = $path ? $path . '/' : '';
@endphp
<style>
.nx-fm-path { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; padding: 10px 12px; border: 1px solid var(--st-line); border-radius: 12px; background: var(--st-field); font: 12.5px ui-monospace, SFMono-Regular, Menlo, monospace; }
.nx-fm-path a { color: var(--st-muted); text-decoration: none; padding: 2px 6px; border-radius: 6px; }
.nx-fm-path a:hover { background: var(--st-card); color: var(--st-text); }
.nx-fm-path span { color: var(--st-text); padding: 2px 6px; }
.nx-fm-path i { color: var(--st-dim); font-size: 11px; }
.nx-fm-row { grid-template-columns: minmax(0, 1fr) 110px 140px auto; }
.nx-fm-name { display: flex !important; align-items: center; gap: 10px; color: var(--st-text) !important; text-decoration: none !important; font-weight: 600; min-width: 0; }
.nx-fm-name i { flex: 0 0 18px; text-align: center; color: var(--st-dim); }
.nx-fm-name i.fa-folder { color: #fbbf24; }
.nx-fm-name span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.nx-fm-name:hover span { color: var(--st-accent); }
.nx-fm-row.is-editing { background: var(--st-accent-soft); }
.nx-fm-editor { width: 100%; min-height: 58vh; resize: vertical; padding: 14px !important; font: 12.5px/1.65 ui-monospace, SFMono-Regular, Menlo, monospace !important; tab-size: 4; white-space: pre; background: #050506 !important; color: #e4e4e7 !important; }
@media (max-width: 900px) { .nx-fm-row { grid-template-columns: minmax(0, 1fr) auto; } .nx-fm-row > :nth-child(2), .nx-fm-row > :nth-child(3) { display: none; } .nx-fm-row--head { display: none; } }
</style>
<div class="nx-st nx-db nx-mg nx-nv nx-sv">
    <div class="nx-nv-head">
        <div class="nx-nv-id">
            <span class="nx-nv-status {{ $server->enabled ? 'is-ok' : '' }}"><i class="fa fa-hdd-o"></i></span>
            <div style="min-width:0">
                <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.sftp-servers') }}">SFTP-filhåndtering</a><i class="fa fa-angle-right"></i><span>{{ $server->name }}</span></div>
                <h1>{{ $server->name }}</h1>
                <div class="nx-nv-meta">
                    <span class="nx-st-mono"><i class="fa fa-plug"></i> {{ $server->username . '@' . $server->host . ':' . $server->port }}</span>
                    <span class="nx-st-mono"><i class="fa fa-folder-o"></i> {{ $server->root_path }}</span>
                </div>
            </div>
        </div>
        <div class="nx-sv-actions">
            <form method="POST" action="{{ route('admin.sftp-servers.test', $server) }}" style="margin:0">@csrf<button type="submit" class="nx-st-btn"><i class="fa fa-refresh"></i> Test forbindelse</button></form>
            <a href="{{ route('admin.sftp-servers') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle servere</a>
        </div>
    </div>
    @include('partials.admin.flash')

    <section class="nx-st-card">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-folder-open"></i></span>
            <div><h2>Filer</h2><p>{{ count($items) }} {{ count($items) === 1 ? 'element' : 'elementer' }} i mappen.</p></div>
            <div class="nx-st-actions">
                <button type="button" class="nx-st-btn nx-st-btn--sm" data-dlg-open="nx-fm-upload"><i class="fa fa-upload"></i> Upload</button>
                <button type="button" class="nx-st-btn nx-st-btn--sm" data-dlg-open="nx-fm-file"><i class="fa fa-file-o"></i> Ny fil</button>
                <button type="button" class="nx-st-btn nx-st-btn--sm" data-dlg-open="nx-fm-folder"><i class="fa fa-folder-o"></i> Ny mappe</button>
            </div>
        </div>
        <div class="nx-st-card-body">
            <nav class="nx-fm-path" aria-label="Sti">
                <a href="{{ route('admin.sftp-servers.files', ['sftpServer' => $server->id]) }}" title="Rodmappe"><i class="fa fa-home"></i></a>
                @foreach($crumbs as $i => [$part, $to])
                    <i class="fa fa-angle-right"></i>
                    @if($i === count($crumbs) - 1)<span>{{ $part }}</span>@else<a href="{{ route('admin.sftp-servers.files', ['sftpServer' => $server->id, 'path' => $to]) }}">{{ $part }}</a>@endif
                @endforeach
            </nav>

            <div class="nx-sv-rows" style="margin-top:12px">
                <div class="nx-sv-row nx-fm-row nx-sv-row--head nx-fm-row--head"><span>Navn</span><span>Størrelse</span><span>Ændret</span><span></span></div>
                @if($path !== '')
                    <div class="nx-sv-row nx-fm-row">
                        <a class="nx-fm-name" href="{{ route('admin.sftp-servers.files', ['sftpServer' => $server->id, 'path' => $parent]) }}"><i class="fa fa-level-up"></i><span>..</span></a>
                        <span></span><span></span><span></span>
                    </div>
                @endif
                @forelse($items as $item)
                    @php $itemPath = ltrim($prefix . $item['name'], '/'); $dir = $item['type'] === 'directory'; @endphp
                    <div @class(['nx-sv-row', 'nx-fm-row', 'is-editing' => $edit === $itemPath])>
                        @if($dir)
                            <a class="nx-fm-name" href="{{ route('admin.sftp-servers.files', ['sftpServer' => $server->id, 'path' => $itemPath]) }}"><i class="fa fa-folder"></i><span>{{ $item['name'] }}</span></a>
                        @else
                            <a class="nx-fm-name" href="{{ route('admin.sftp-servers.files', ['sftpServer' => $server->id, 'path' => $path, 'edit' => $itemPath]) }}#nx-fm-edit"><i class="fa fa-file-text-o"></i><span>{{ $item['name'] }}</span></a>
                        @endif
                        <small>{{ $dir ? 'Mappe' : $fmt((int) $item['size']) }}</small>
                        <small>{{ $item['mtime'] ? date('d.m.Y H:i', $item['mtime']) : '–' }}</small>
                        <span class="nx-sv-row-act">
                            @unless($dir)<a class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" href="{{ route('admin.sftp-servers.files.download', ['sftpServer' => $server->id, 'path' => $itemPath]) }}" title="Hent" aria-label="Hent {{ $item['name'] }}"><i class="fa fa-download"></i></a>@endunless
                            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" onclick="renameItem(@js($itemPath))" title="Omdøb eller flyt" aria-label="Omdøb {{ $item['name'] }}"><i class="fa fa-pencil"></i></button>
                            <form method="POST" action="{{ route('admin.sftp-servers.files.delete', $server) }}" onsubmit="return confirm(@js('Slet ' . $item['name'] . '?'))">@csrf<input type="hidden" name="path" value="{{ $itemPath }}"><button type="submit" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" title="Slet" aria-label="Slet {{ $item['name'] }}"><i class="fa fa-trash-o"></i></button></form>
                        </span>
                    </div>
                @empty
                    <div class="nx-sv-row" style="grid-template-columns:1fr"><span class="nx-st-empty" style="border:0;background:none"><i class="fa fa-folder-o"></i>Mappen er tom.</span></div>
                @endforelse
            </div>
        </div>
    </section>

    @if($edit)
        <form method="POST" action="{{ route('admin.sftp-servers.files.save', $server) }}" class="nx-st-card" id="nx-fm-edit" style="margin-top:18px" data-nx-dirty>
            @csrf
            <input type="hidden" name="path" value="{{ $edit }}">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-code"></i></span>
                <div style="min-width:0"><h2 class="nx-st-mono" style="overflow:hidden;text-overflow:ellipsis">{{ basename($edit) }}</h2><p class="nx-st-mono">/{{ $edit }}</p></div>
                <a href="{{ route('admin.sftp-servers.files', ['sftpServer' => $server->id, 'path' => $path]) }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost"><i class="fa fa-times"></i> Luk</a>
            </div>
            <div class="nx-st-card-body">
                <textarea class="nx-fm-editor" name="contents" spellcheck="false" aria-label="Filindhold">{{ $contents }}</textarea>
                <p class="nx-st-hint">Tryk <kbd>Ctrl</kbd> + <kbd>S</kbd> for at gemme.</p>
            </div>
            <div class="nx-st-savebar">
                <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Filen har ændringer, der ikke er gemt">Ingen ændringer.</span></p>
                <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-save"></i> Gem fil</button></div>
            </div>
        </form>
    @endif
</div>

<dialog class="nx-st nx-db-dialog" id="nx-fm-upload" aria-labelledby="nx-fm-upload-t">
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.sftp-servers.files.upload', $server) }}" class="nx-st-card">
        @csrf
        <input type="hidden" name="directory" value="{{ $path }}">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-upload"></i></span>
            <div><h2 id="nx-fm-upload-t">Upload fil</h2><p>Til <span class="nx-st-mono">/{{ $path }}</span>. Maks. 100 MB.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <label class="nx-st-drop"><input type="file" name="file" required><span><i class="fa fa-cloud-upload"></i> <span data-nx-file>Vælg eller træk en fil hertil</span></span></label>
        </div>
        <div class="nx-st-card-foot"><button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annullér</button><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-upload"></i> Upload</button></div>
    </form>
</dialog>
@foreach([['nx-fm-file', 'create-file', 'file-o', 'Ny fil', 'Filnavn', 'fx config.cfg'], ['nx-fm-folder', 'create-folder', 'folder-o', 'Ny mappe', 'Mappenavn', 'fx resources']] as [$dlgId, $routeName, $icon, $title, $label, $ph])
<dialog class="nx-st nx-db-dialog" id="{{ $dlgId }}" aria-labelledby="{{ $dlgId }}-t">
    <form method="POST" action="{{ route('admin.sftp-servers.files.' . $routeName, $server) }}" class="nx-st-card" data-prefix="{{ $prefix }}">
        @csrf
        <input type="hidden" name="path">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-{{ $icon }}"></i></span>
            <div><h2 id="{{ $dlgId }}-t">{{ $title }}</h2><p>I <span class="nx-st-mono">/{{ $path }}</span></p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <div class="nx-st-field"><label for="{{ $dlgId }}-n">{{ $label }}</label><input id="{{ $dlgId }}-n" type="text" data-name required placeholder="{{ $ph }}" spellcheck="false" autocomplete="off"></div>
        </div>
        <div class="nx-st-card-foot"><button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annullér</button><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Opret</button></div>
    </form>
</dialog>
@endforeach

<form id="renameForm" method="POST" action="{{ route('admin.sftp-servers.files.rename', $server) }}" hidden>@csrf<input name="from" id="renameFrom"><input name="to" id="renameTo"></form>
@endsection

@section('footer-scripts')
@parent
<script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
<script>
function renameItem(from) {
    var name = prompt('Nyt navn eller sti:', from);
    if (!name || name === from) return;
    document.getElementById('renameFrom').value = from;
    document.getElementById('renameTo').value = name;
    document.getElementById('renameForm').submit();
}
(function () {
    document.querySelectorAll('[data-dlg-open]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = document.getElementById(b.getAttribute('data-dlg-open'));
            d.showModal ? d.showModal() : d.setAttribute('open', '');
            var f = d.querySelector('input[type=text]'); if (f) f.focus();
        });
    });
    document.querySelectorAll('dialog [data-dlg-close]').forEach(function (b) {
        b.addEventListener('click', function () { var d = b.closest('dialog'); d.close ? d.close() : d.removeAttribute('open'); });
    });
    document.querySelectorAll('form[data-prefix]').forEach(function (f) {
        f.addEventListener('submit', function () { f.querySelector('input[name=path]').value = f.getAttribute('data-prefix') + f.querySelector('[data-name]').value.trim(); });
    });
    var editor = document.querySelector('.nx-fm-editor');
    if (editor) {
        editor.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); editor.form.requestSubmit ? editor.form.requestSubmit() : editor.form.submit(); }
            if (e.key === 'Tab' && !e.shiftKey) { e.preventDefault(); var s = editor.selectionStart; editor.setRangeText('    ', s, editor.selectionEnd, 'end'); editor.dispatchEvent(new Event('input', { bubbles: true })); }
        });
    }
})();
</script>
@endsection
