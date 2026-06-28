@extends('layouts.admin')
@section('title', 'Feed fields — lotwise admin')

@section('content')
    <h1 class="text-2xl font-bold">Feed fields</h1>
    <p class="text-slate-500 text-sm mt-1">
        Everything we capture per lot, mapped to the Copart member CSV export /
        authorized feed. <span class="font-medium">{{ $dbCount }}</span> fields stored ·
        CSV export has <span class="font-medium">{{ $csvCount }}</span> columns.
    </p>

    <div class="mt-4 rounded-xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-800">
        <strong>Data policy:</strong> the manual CSV export &amp; image CDN are member
        conveniences, not a license to power a product. Production data + image rights
        must come from an <strong>authorized Copart/IAAI feed</strong>. This page documents
        the <em>shape</em> we target, not a green light to ingest the export.
    </div>

    @foreach($groups as $group => $rows)
        <div class="mt-6 bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-100 font-semibold">{{ $group }}</div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-5 py-2 w-1/4">Our column</th>
                        <th class="px-5 py-2 w-2/5">CSV / feed source</th>
                        <th class="px-5 py-2">Example</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $r)
                        <tr class="border-t border-slate-100">
                            <td class="px-5 py-2 font-mono text-xs text-indigo-700">{{ $r[1] }}</td>
                            <td class="px-5 py-2 text-slate-600">{{ $r[2] }}</td>
                            <td class="px-5 py-2 text-slate-500">{{ $r[3] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
@endsection
