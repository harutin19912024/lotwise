@extends('layouts.store')
@section('title', 'AI results — lotwise')

@section('content')
    <a href="{{ route('storefront.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; Back to browse</a>

    <div class="mt-3 bg-white rounded-xl border border-slate-200 p-5">
        <p class="text-xs uppercase tracking-wide text-slate-400">Your search</p>
        <p class="text-lg font-medium">“{{ $message }}”</p>
    </div>

    @if($error)
        <div class="mt-6 rounded-xl bg-rose-50 border border-rose-200 p-4 text-rose-700">{{ $error }}</div>
    @elseif(!($result['accepted'] ?? false))
        {{-- Gatekeeper rejected or flagged unrealistic --}}
        <div class="mt-6 rounded-xl bg-amber-50 border border-amber-200 p-5 text-amber-800">
            <p class="font-semibold">The advisor has a note:</p>
            <p class="mt-1">{{ $result['user_message'] ?? 'Could you rephrase that as a car search?' }}</p>
        </div>
    @else
        @php($results = $result['results'] ?? [])
        @if(empty($results))
            <div class="mt-6 rounded-xl bg-slate-100 border border-slate-200 p-5 text-slate-600">
                {{ $result['user_message'] ?? 'No active lots matched those constraints. Try widening the budget, body type, or location.' }}
            </div>
        @else
            <h2 class="mt-8 mb-4 font-semibold text-slate-700">{{ count($results) }} ranked matches</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
                @foreach($results as $r)
                    @include('partials.lot-card', ['lot' => $r['lot'] ?? [], 'reason' => $r['reason'] ?? null])
                @endforeach
            </div>
        @endif
    @endif
@endsection
