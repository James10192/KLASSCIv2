@if(session('message'))<p role="status" class="dip-alert">{{ session('message') }}</p>@endif
@if($errors->any())<div role="alert" class="dip-alert">@foreach($errors->all() as $erreur)<p>{{ $erreur }}</p>@endforeach</div>@endif
@push('scripts')<script defer src="{{ asset('js/diplomes-listes.js') }}?v={{ @filemtime(public_path('js/diplomes-listes.js')) ?: '1' }}"></script>@endpush
