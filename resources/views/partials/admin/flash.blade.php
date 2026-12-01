{{-- Session flash messages in V3 style (success / warning / error). --}}
@foreach(['success' => ['good', 'check-circle'], 'warning' => ['warn', 'exclamation-triangle'], 'error' => ['bad', 'exclamation-circle']] as $nxKey => [$nxTone, $nxIcon])
    @if(session($nxKey))
        <div class="nx-st-alert nx-st-alert--{{ $nxTone }}" role="{{ $nxKey === 'success' ? 'status' : 'alert' }}"><i class="fa fa-{{ $nxIcon }}"></i><p><strong>{{ session($nxKey) }}</strong></p></div>
    @endif
@endforeach
