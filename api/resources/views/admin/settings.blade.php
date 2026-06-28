@extends('layouts.admin')
@section('title', 'Settings — lotwise admin')

@section('content')
    <h1 class="text-2xl font-bold mb-6">Settings</h1>
    <div class="bg-white rounded-xl border border-slate-200 p-6 text-sm text-slate-600 space-y-3">
        <p>Storefront and sync settings will live here (Phase 4). Planned:</p>
        <ul class="list-disc pl-5 space-y-1">
            <li>Data feed provider + credentials (authorized source — see data-sourcing policy)</li>
            <li>Sync schedule &amp; active-lot pruning window</li>
            <li>Storefront defaults (featured body types, default location)</li>
            <li>AI model selection &amp; cost caps</li>
        </ul>
        <p class="pt-2 text-slate-400">Read-only scaffold for now.</p>
    </div>
@endsection
