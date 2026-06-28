@extends('layouts.admin')
@section('title', 'Import CSV — lotwise admin')

@section('content')
    <h1 class="text-2xl font-bold">Import CSV</h1>
    <p class="text-slate-500 text-sm mt-1">
        Upload a Copart/IAAI-style export. Columns are auto-mapped to our schema
        (see <a href="{{ route('admin.fields') }}" class="text-indigo-600 hover:underline">Feed fields</a>);
        the car's source link is stored too. Rows upsert by <code>source + lot #</code>.
    </p>

    <div class="mt-4 rounded-xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-800">
        <strong>Authorized data only.</strong> This tool is provider-agnostic — use it
        with a feed/export you have the right to ingest. The raw Copart member export &amp;
        image CDN are personal conveniences, <em>not</em> a product license (see Feed fields / D-014).
    </div>

    @if($errors->any())
        <div class="mt-4 rounded-xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('admin.import.run') }}" enctype="multipart/form-data"
          class="mt-6 bg-white rounded-xl border border-slate-200 p-6 space-y-4 max-w-xl">
        @csrf
        <div>
            <label class="block text-sm font-medium text-slate-700">CSV file</label>
            <input type="file" name="file" accept=".csv,text/csv,text/plain" required
                   class="mt-1 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0
                          file:bg-indigo-600 file:text-white file:px-4 file:py-2 file:font-medium hover:file:bg-indigo-700">
            <p class="mt-1 text-xs text-slate-400">Max 20 MB · up to 10,000 rows.</p>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Source label</label>
            <input type="text" name="source" value="{{ old('source', 'import') }}" maxlength="40"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                   placeholder="e.g. copart-feed, iaai-2026-06">
            <p class="mt-1 text-xs text-slate-400">Tags the rows' provenance; re-importing the same source updates them.</p>
        </div>
        <button class="rounded-lg bg-indigo-600 text-white font-semibold px-5 py-2.5 hover:bg-indigo-700">
            Import
        </button>
    </form>

    @isset($result)
        <div class="mt-6 bg-white rounded-xl border border-slate-200 p-6 max-w-xl">
            <h2 class="font-semibold mb-3">Last import ({{ $result['source'] ?? 'import' }})</h2>
            <div class="grid grid-cols-3 gap-3 text-center">
                @php($stats = [['Created', $result['created'] ?? 0, 'text-emerald-600'], ['Updated', $result['updated'] ?? 0, 'text-indigo-600'], ['Skipped', $result['skipped'] ?? 0, 'text-amber-600']])
                @foreach($stats as [$label, $value, $tone])
                    <div class="rounded-lg bg-slate-50 border border-slate-100 p-3">
                        <div class="text-2xl font-bold {{ $tone }}">{{ number_format($value) }}</div>
                        <div class="text-xs uppercase tracking-wide text-slate-400">{{ $label }}</div>
                    </div>
                @endforeach
            </div>
            @if(!empty($result['errors']))
                <div class="mt-4">
                    <p class="text-sm font-medium text-rose-600">Notes</p>
                    <ul class="mt-1 text-xs text-slate-500 list-disc pl-5 space-y-0.5">
                        @foreach($result['errors'] as $err)<li>{{ $err }}</li>@endforeach
                    </ul>
                </div>
            @endif
            <a href="{{ route('admin.lots') }}" class="mt-4 inline-block text-sm text-indigo-600 hover:underline">View imported cars →</a>
        </div>
    @endisset
@endsection
