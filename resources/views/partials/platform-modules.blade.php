<div class="nx-platform-grid">
    @foreach($modules as [$route, $label, $description])
        @if(\Illuminate\Support\Facades\Route::has($route))
            <a class="nx-platform-module" href="{{ route($route, [], false) }}">
                <strong>{{ $label }}</strong>
                <span>{{ $description }}</span>
                <span class="nx-platform-arrow" aria-hidden="true">→</span>
            </a>
        @endif
    @endforeach
</div>
