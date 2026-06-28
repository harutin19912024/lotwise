@extends('layouts.admin')
@section('title', 'Dashboard — lotwise admin')

@php
    $savings = $avgRetail > 0 ? max(0, 1 - ($avgTotal / $avgRetail)) : 0;
    $maxBody = max(1, $byBodyType->max() ?? 1);
    $damageColors = ['none' => '#10b981', 'minor' => '#84cc16', 'moderate' => '#f59e0b', 'severe' => '#ef4444'];
    $damageTotal = max(1, $byDamage->sum());
    // Build conic-gradient stops for the damage donut.
    $acc = 0; $stops = [];
    foreach (['none','minor','moderate','severe'] as $sev) {
        $c = $byDamage[$sev] ?? 0;
        if ($c <= 0) continue;
        $from = $acc / $damageTotal * 100;
        $acc += $c;
        $to = $acc / $damageTotal * 100;
        $stops[] = ($damageColors[$sev] ?? '#94a3b8')." {$from}% {$to}%";
    }
    $donut = 'conic-gradient('.implode(', ', $stops ?: ['#e2e8f0 0% 100%']).')';
@endphp

@section('content')
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold">Welcome, {{ $user?->name }}</h1>
            <p class="text-slate-500 text-sm">Inventory overview · live data (eval source)</p>
        </div>
    </div>

    {{-- KPI cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        @php($cards = [
            ['Total lots', number_format($totalLots), 'text-slate-900'],
            ['Active', number_format($activeLots), 'text-emerald-600'],
            ['Ending < 2 days', number_format($endingSoon), 'text-amber-600'],
            ['Avg all-in', '$'.number_format($avgTotal), 'text-indigo-600'],
            ['Avg vs retail', round($savings * 100).'% off', 'text-violet-600'],
        ])
        @foreach($cards as [$label, $value, $tone])
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <p class="text-xs uppercase tracking-wide text-slate-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-bold {{ $tone }}">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    {{-- Charts row --}}
    <div class="mt-6 grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Bar chart: by body type --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="font-semibold mb-4">Active lots by body type</h2>
            <div class="flex items-end gap-3 h-48">
                @foreach($byBodyType as $body => $count)
                    <div class="flex-1 flex flex-col items-center justify-end h-full gap-2">
                        <span class="text-xs font-medium text-slate-600">{{ $count }}</span>
                        <div class="w-full bg-indigo-500/80 hover:bg-indigo-600 rounded-t-md transition-all"
                             style="height: {{ max(4, intval($count / $maxBody * 160)) }}px"></div>
                        <span class="text-[11px] text-slate-400 text-center capitalize">{{ $body }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Donut: damage severity --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="font-semibold mb-4">By damage</h2>
            <div class="flex items-center gap-5">
                <div class="w-28 h-28 rounded-full flex-shrink-0" style="background: {{ $donut }}">
                    <div class="w-full h-full rounded-full" style="background: radial-gradient(white 52%, transparent 53%)"></div>
                </div>
                <ul class="text-sm space-y-1.5">
                    @foreach(['none','minor','moderate','severe'] as $sev)
                        <li class="flex items-center gap-2">
                            <span class="inline-block w-3 h-3 rounded-sm" style="background: {{ $damageColors[$sev] }}"></span>
                            <span class="capitalize text-slate-600">{{ $sev }}</span>
                            <span class="text-slate-400">{{ $byDamage[$sev] ?? 0 }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    {{-- Horizontal bars + title status --}}
    <div class="mt-6 grid grid-cols-1 lg:grid-cols-3 gap-6">
        @php($bars = ['Top makes' => $byMake, 'Top states' => $byState, 'By title status' => $byTitle])
        @foreach($bars as $heading => $data)
            @php($max = max(1, $data->max() ?? 1))
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="font-semibold mb-3">{{ $heading }}</h2>
                <div class="space-y-2.5">
                    @forelse($data as $k => $v)
                        <div>
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-slate-700 capitalize truncate">{{ $k ?: '—' }}</span>
                                <span class="text-slate-500">{{ $v }}</span>
                            </div>
                            <div class="w-full bg-slate-100 rounded-full h-2">
                                <div class="bg-emerald-500 h-2 rounded-full" style="width: {{ intval($v / $max * 100) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-slate-400 text-sm">No data.</p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    {{-- Recent --}}
    <div class="mt-6 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold">Recently added</h2>
            <a href="{{ route('admin.lots') }}" class="text-sm text-indigo-600 hover:underline">View all &rarr;</a>
        </div>
        <table class="w-full text-sm">
            <thead class="text-left text-slate-400">
                <tr><th class="py-1">Lot</th><th>Title</th><th>State</th><th>Damage</th><th class="text-right">All-in</th></tr>
            </thead>
            <tbody>
                @foreach($recent as $lot)
                    <tr class="border-t border-slate-100">
                        <td class="py-1.5 font-mono text-xs">{{ $lot->lot_number }}</td>
                        <td><a href="{{ route('admin.lots.show', $lot) }}" class="text-indigo-600 hover:underline">{{ $lot->title }}</a></td>
                        <td>{{ $lot->location_state }}</td>
                        <td class="capitalize">{{ $lot->damage_severity }}</td>
                        <td class="text-right">${{ number_format($lot->estimated_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
