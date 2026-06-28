@extends('layouts.admin')
@section('title', 'API source — lotwise admin')

@section('content')
    <h1 class="text-2xl font-bold">API source</h1>
    <p class="text-slate-500 text-sm mt-1">Pull live car details from the auction data API into the DB.</p>

    <div class="mt-4 rounded-xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-800">
        <strong>DEV / EVAL only.</strong> <code>auctionsapi.com</code> is a third-party
        reseller, <em>not</em> an authorized Copart/IAAI partner, and image rights aren't
        granted. Fine for prototyping the integration; production needs an authorized feed
        (Copart partner / IAA B2B — see Feed fields). Token status:
        @if($configured)<span class="text-emerald-700 font-medium">configured ✓</span>
        @else<span class="text-rose-700 font-medium">not configured</span>@endif
    </div>

    @if(session('api_result'))
        @php($r = session('api_result'))
        <div class="mt-4 rounded-lg px-4 py-2 text-sm {{ isset($r['error']) ? 'bg-rose-50 border border-rose-200 text-rose-700' : 'bg-emerald-50 border border-emerald-200 text-emerald-700' }}">
            {{ $r['error'] ?? $r['ok'] }}
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-4xl">
        {{-- Fetch one --}}
        <form method="POST" action="{{ route('admin.api.fetch') }}" class="bg-white rounded-xl border border-slate-200 p-6 space-y-4">
            @csrf
            <h2 class="font-semibold">Fetch one vehicle</h2>
            <div class="flex gap-3 text-sm">
                <label class="flex items-center gap-1"><input type="radio" name="mode" value="lot" checked> by Lot #</label>
                <label class="flex items-center gap-1"><input type="radio" name="mode" value="vin"> by VIN</label>
            </div>
            <input name="value" required placeholder="lot number or VIN"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <select name="domain" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Any source (lot # only)</option>
                <option value="copart_com">Copart</option>
                <option value="iaai_com">IAAI</option>
            </select>
            <button class="rounded-lg bg-indigo-600 text-white font-semibold px-5 py-2.5 hover:bg-indigo-700">Fetch &amp; import</button>
        </form>

        {{-- Sync active feed --}}
        <form method="POST" action="{{ route('admin.api.sync') }}" class="bg-white rounded-xl border border-slate-200 p-6 space-y-4"
              onsubmit="return confirm('Pull active cars from the API into the DB?')">
            @csrf
            <h2 class="font-semibold">Sync active feed</h2>
            <p class="text-sm text-slate-500">Pull pages of active cars (50 per page) and upsert them as <code>source=auctionsapi</code>.</p>
            <label class="block text-sm">
                <span class="text-slate-600">Pages to pull (1–10)</span>
                <input type="number" name="pages" value="1" min="1" max="10"
                       class="mt-1 w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <button class="rounded-lg bg-indigo-600 text-white font-semibold px-5 py-2.5 hover:bg-indigo-700">Sync now</button>
        </form>
    </div>
@endsection
