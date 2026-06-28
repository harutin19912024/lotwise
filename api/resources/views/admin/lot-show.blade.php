@extends('layouts.admin')
@section('title', $lot->title.' — lotwise admin')

@section('content')
    <a href="{{ route('admin.lots') }}" class="text-sm text-indigo-600 hover:underline">&larr; All cars</a>
    <div class="mt-2 flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-2xl font-bold">{{ $lot->title }} <span class="text-slate-400 text-base">{{ $lot->trim }}</span></h1>
            <p class="text-slate-500 text-sm">Lot {{ $lot->lot_number }} · {{ $lot->source }} · VIN {{ $lot->vin }}</p>
        </div>
        @if($lot->lot_url)
            <a href="{{ $lot->lot_url }}" target="_blank" rel="noopener"
               class="text-sm text-indigo-600 hover:underline">Source listing ↗</a>
        @endif
    </div>

    {{-- Photos --}}
    @if($lot->photo_urls)
        <div class="mt-4 flex gap-2">
            @foreach($lot->photo_urls as $url)
                <img src="{{ $url }}" alt="" class="rounded-lg w-48 aspect-[4/3] object-cover border border-slate-200">
            @endforeach
        </div>
    @endif

    @php
        $sections = [
            'Vehicle' => [
                'Make' => $lot->make, 'Model' => $lot->model, 'Year' => $lot->year,
                'Body type' => $lot->body_type, 'Trim' => $lot->trim, 'Color' => $lot->color,
            ],
            'Powertrain' => [
                'Engine' => $lot->engine, 'Cylinders' => $lot->cylinders,
                'Fuel' => $lot->fuel_type, 'Drive' => $lot->drive,
            ],
            'Condition' => [
                'Primary damage' => $lot->damage_primary,
                'Secondary damage' => $lot->secondary_damage ?: '—',
                'Severity' => ucfirst($lot->damage_severity),
                'Odometer' => $lot->odometer ? number_format($lot->odometer).' mi' : '—',
                'Odometer brand' => $lot->odometer_brand,
                'Runs & drives' => $lot->runs_and_drives ? 'Yes' : 'No',
                'Keys' => $lot->has_keys ? 'Yes' : 'No',
            ],
            'Title' => [
                'Status' => $lot->title_status, 'Title code' => $lot->title_code,
                'Title state' => $lot->title_state,
            ],
            'Sale' => [
                'Sale / yard' => $lot->sale_name,
                'Sale date' => optional($lot->sale_date)->format('Y-m-d H:i'),
                'Item #' => $lot->item_number, 'AutoGrade' => $lot->auto_grade,
                'Sale color' => $lot->sale_color, 'Announcements' => $lot->announcements ?: '—',
                'Auction ends' => optional($lot->auction_ends_at)->diffForHumans(),
            ],
            'Money' => [
                'Current bid' => '$'.number_format($lot->current_bid),
                'Est. fees' => '$'.number_format($lot->estimated_fees),
                'Est. repair' => $lot->estimated_repair ? '$'.number_format($lot->estimated_repair) : '—',
                'All-in total' => '$'.number_format($lot->estimated_total),
                'Retail value' => $lot->retail_value ? '$'.number_format($lot->retail_value) : '—',
                'Buy now' => $lot->buy_now_price ? '$'.number_format($lot->buy_now_price) : '—',
            ],
        ];
    @endphp

    <div class="mt-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
        @foreach($sections as $heading => $rows)
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="font-semibold mb-3">{{ $heading }}</h2>
                <dl class="grid grid-cols-2 gap-y-2.5 text-sm">
                    @foreach($rows as $label => $value)
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="text-slate-800">{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </div>
@endsection
