@extends('layouts.store')
@section('title', $lot->title.' — lotwise')

@php
    // Friendly label for the source listing button.
    $sourceLabel = match (true) {
        str_contains((string) $lot->lot_url, 'copart') => 'Copart',
        str_contains((string) $lot->lot_url, 'iaai') => 'IAAI',
        default => 'auction site',
    };
@endphp

@section('content')
    <a href="{{ route('storefront.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; Back to browse</a>

    <div class="mt-3 grid grid-cols-1 lg:grid-cols-2 gap-8">
        <div class="grid grid-cols-2 gap-2 self-start">
            @forelse(($lot->photo_urls ?? []) as $url)
                <img src="{{ $url }}" alt="" class="rounded-xl w-full object-cover aspect-[4/3] bg-slate-100">
            @empty
                <div class="col-span-2 aspect-[4/3] rounded-xl bg-slate-100"></div>
            @endforelse
        </div>

        <div>
            <h1 class="text-2xl font-bold">{{ $lot->title }} <span class="text-slate-400 text-base">{{ $lot->trim }}</span></h1>
            <p class="mt-1 text-sm text-slate-500">Lot #{{ $lot->lot_number }} · {{ $lot->sale_name ?: ($lot->location_city.', '.$lot->location_state) }}</p>

            <p class="mt-4 text-3xl font-bold text-indigo-600">${{ number_format($lot->estimated_total) }}
                <span class="text-sm font-normal text-slate-400">est. all-in</span></p>

            {{-- Real source link to go bid --}}
            @if($lot->lot_url)
                <a href="{{ $lot->lot_url }}" target="_blank" rel="noopener"
                   class="mt-4 inline-flex items-center gap-2 rounded-xl bg-indigo-600 text-white font-semibold px-5 py-3 hover:bg-indigo-700">
                    View on {{ $sourceLabel }} &amp; bid
                    <span aria-hidden="true">↗</span>
                </a>
                <p class="mt-1 text-xs text-slate-400">Bidding happens on the auction site; lotwise just helps you find &amp; compare.</p>
            @endif

            <dl class="mt-6 grid grid-cols-2 gap-y-3 text-sm">
                <dt class="text-slate-500">Current bid</dt><dd>${{ number_format($lot->current_bid) }}</dd>
                <dt class="text-slate-500">Est. fees</dt><dd>${{ number_format($lot->estimated_fees) }}</dd>
                <dt class="text-slate-500">Est. repair</dt><dd>{{ $lot->estimated_repair ? '$'.number_format($lot->estimated_repair) : '—' }}</dd>
                <dt class="text-slate-500">Retail value</dt><dd>{{ $lot->retail_value ? '$'.number_format($lot->retail_value) : '—' }}</dd>
                <dt class="text-slate-500">Odometer</dt><dd>{{ $lot->odometer ? number_format($lot->odometer).' mi' : '—' }} {{ $lot->odometer_brand }}</dd>
                <dt class="text-slate-500">Damage</dt><dd>{{ ucfirst($lot->damage_severity) }} ({{ $lot->damage_primary }}{{ $lot->secondary_damage ? ', '.$lot->secondary_damage : '' }})</dd>
                <dt class="text-slate-500">Title</dt><dd>{{ $lot->title_status }} {{ $lot->title_code ? '· '.$lot->title_code : '' }}</dd>
                <dt class="text-slate-500">Runs &amp; drives</dt><dd>{{ $lot->runs_and_drives ? 'Yes' : 'No' }}</dd>
                <dt class="text-slate-500">Keys</dt><dd>{{ $lot->has_keys ? 'Yes' : 'No' }}</dd>
                <dt class="text-slate-500">Engine</dt><dd>{{ $lot->engine ?: '—' }}{{ $lot->cylinders ? ' · '.$lot->cylinders.'-cyl' : '' }}</dd>
                <dt class="text-slate-500">Drive / Fuel</dt><dd>{{ $lot->drive ?: '—' }} {{ $lot->fuel_type ? '· '.$lot->fuel_type : '' }}</dd>
                <dt class="text-slate-500">Color</dt><dd>{{ $lot->color ?: '—' }}</dd>
                <dt class="text-slate-500">VIN</dt><dd class="font-mono text-xs">{{ $lot->vin ?: '—' }}</dd>
                <dt class="text-slate-500">Location</dt><dd>{{ $lot->location_city }}, {{ $lot->location_state }}</dd>
                <dt class="text-slate-500">Auction ends</dt><dd>{{ optional($lot->auction_ends_at)->diffForHumans() }}</dd>
            </dl>
        </div>
    </div>
@endsection
