{{-- Trucking companies already in the system (past deliveries and other drivers), offered as suggestions. --}}
@php
    $truckers = \Illuminate\Support\Facades\DB::table('deliveries')->whereNotNull('trucker')->where('trucker', '<>', '')->distinct()->pluck('trucker')
        ->merge(\App\Models\User::query()->where('role', 'driver')->whereNotNull('trucking_company')->pluck('trucking_company'))
        ->map(fn ($name) => trim((string) $name))->filter()->unique(fn ($name) => mb_strtolower($name))->sort(SORT_NATURAL | SORT_FLAG_CASE)->take(200);
@endphp
<datalist id="truckerList">
    @foreach ($truckers as $trucker)
        <option value="{{ $trucker }}"></option>
    @endforeach
</datalist>
