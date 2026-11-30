<a href="{{ route('store.home') }}">Forside</a>
@foreach(app(\Pterodactyl\Services\Nodexa\NavigationService::class)->visible() as $navItem)
<a href="{{ $navItem['url'] }}" @if($navItem['new_tab']) target="_blank" rel="noopener" @endif>{{ $navItem['label'] }}</a>
@endforeach
