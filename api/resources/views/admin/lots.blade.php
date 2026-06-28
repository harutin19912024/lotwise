@extends('layouts.admin')
@section('title', 'Cars — lotwise admin')

@section('content')
<div x-data="lotsTable()">
    <div class="flex items-center justify-between mb-4 gap-3 flex-wrap">
        <h1 class="text-2xl font-bold">Cars (DB)</h1>
        <p class="text-sm text-slate-500">{{ number_format($lots->total()) }} matching</p>
    </div>

    @if(session('status'))
        <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-2 text-sm">
            {{ session('status') }}
        </div>
    @endif

    {{-- Advanced filters --}}
    <form method="GET" class="bg-white rounded-xl border border-slate-200 p-4 mb-4">
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 text-sm">
            <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="title / VIN / lot #"
                   class="col-span-2 rounded-lg border border-slate-300 px-3 py-1.5">

            @php($selects = [
                'make' => ['Make', $makes], 'model' => ['Model', null],
                'body_type' => ['Body', $bodyTypes], 'title_status' => ['Title', $titleStatuses],
                'state' => ['State', $states], 'source' => ['Source', $sources],
            ])
            <select name="make" class="rounded-lg border border-slate-300 px-2 py-1.5">
                <option value="">Any make</option>
                @foreach($makes as $m)<option value="{{ $m }}" @selected(($filters['make'] ?? '')===$m)>{{ $m }}</option>@endforeach
            </select>
            <input name="model" value="{{ $filters['model'] ?? '' }}" placeholder="Model"
                   class="rounded-lg border border-slate-300 px-3 py-1.5">
            <select name="body_type" class="rounded-lg border border-slate-300 px-2 py-1.5">
                <option value="">Any body</option>
                @foreach($bodyTypes as $b)<option value="{{ $b }}" @selected(($filters['body_type'] ?? '')===$b)>{{ ucfirst($b) }}</option>@endforeach
            </select>
            <select name="title_status" class="rounded-lg border border-slate-300 px-2 py-1.5">
                <option value="">Any title</option>
                @foreach($titleStatuses as $t)<option value="{{ $t }}" @selected(($filters['title_status'] ?? '')===$t)>{{ ucfirst($t) }}</option>@endforeach
            </select>
            <select name="state" class="rounded-lg border border-slate-300 px-2 py-1.5">
                <option value="">Any state</option>
                @foreach($states as $s)<option value="{{ $s }}" @selected(($filters['state'] ?? '')===$s)>{{ $s }}</option>@endforeach
            </select>
            <select name="source" class="rounded-lg border border-slate-300 px-2 py-1.5">
                <option value="">Any source</option>
                @foreach($sources as $s)<option value="{{ $s }}" @selected(($filters['source'] ?? '')===$s)>{{ $s }}</option>@endforeach
            </select>
            <input name="year_min" type="number" value="{{ $filters['year_min'] ?? '' }}" placeholder="Year ≥"
                   class="rounded-lg border border-slate-300 px-3 py-1.5">
            <input name="year_max" type="number" value="{{ $filters['year_max'] ?? '' }}" placeholder="Year ≤"
                   class="rounded-lg border border-slate-300 px-3 py-1.5">
            <div class="flex gap-2">
                <button class="flex-1 rounded-lg bg-indigo-600 text-white px-3 py-1.5">Filter</button>
                <a href="{{ route('admin.lots') }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-slate-600">Reset</a>
            </div>
        </div>
    </form>

    {{-- Bulk actions bar --}}
    <div class="flex items-center gap-3 mb-2">
        <form method="POST" action="{{ route('admin.lots.bulk') }}"
              x-on:submit="return selected.length && confirm('Delete ' + selected.length + ' selected lot(s)?')">
            @csrf @method('DELETE')
            <input type="hidden" name="ids" :value="selected.join(',')">
            <button type="submit" :disabled="!selected.length"
                    class="rounded-lg bg-rose-600 text-white text-sm px-3 py-1.5 disabled:opacity-40">
                Delete selected (<span x-text="selected.length"></span>)
            </button>
        </form>

        @if(array_filter($filters))
            <form method="POST" action="{{ route('admin.lots.bulk') }}"
                  x-on:submit="return confirm('Delete ALL {{ $lots->total() }} lots matching the current filter? This cannot be undone.')">
                @csrf @method('DELETE')
                <input type="hidden" name="all_matching" value="1">
                @foreach(array_filter($filters) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <button type="submit" class="rounded-lg border border-rose-300 text-rose-600 text-sm px-3 py-1.5 hover:bg-rose-50">
                    Delete all matching ({{ number_format($lots->total()) }})
                </button>
            </form>
        @endif
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-500">
                <tr>
                    <th class="px-3 py-2"><input type="checkbox" x-on:change="toggleAll($event)"></th>
                    <th class="px-2 py-2">Lot #</th><th>Title</th><th>Body</th><th>Title</th>
                    <th>Damage</th><th>State</th><th>Source</th><th class="text-right px-3">All-in</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($lots as $lot)
                    <tr class="border-t border-slate-100 hover:bg-slate-50">
                        <td class="px-3 py-2"><input type="checkbox" value="{{ $lot->id }}" x-model.number="selected"></td>
                        <td class="px-2 py-2 font-mono text-xs">{{ $lot->lot_number }}</td>
                        <td><a href="{{ route('admin.lots.show', $lot) }}" class="text-indigo-600 hover:underline">{{ $lot->title }}</a></td>
                        <td class="capitalize">{{ $lot->body_type }}</td>
                        <td>{{ $lot->title_status }}</td>
                        <td class="capitalize">{{ $lot->damage_severity }}</td>
                        <td>{{ $lot->location_state }}</td>
                        <td><span class="text-xs px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">{{ $lot->source }}</span></td>
                        <td class="text-right px-3">${{ number_format($lot->estimated_total) }}</td>
                        <td class="px-2">
                            <form method="POST" action="{{ route('admin.lots.destroy', $lot) }}"
                                  x-on:submit="return confirm('Delete {{ $lot->lot_number }}?')">
                                @csrf @method('DELETE')
                                <button class="text-rose-600 hover:text-rose-800 text-xs">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-4 py-10 text-center text-slate-400">No cars match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $lots->links() }}</div>
</div>

<script>
    function lotsTable() {
        return {
            selected: [],
            toggleAll(e) {
                const boxes = e.target.closest('table').querySelectorAll('tbody input[type=checkbox]');
                if (e.target.checked) {
                    this.selected = Array.from(boxes).map(b => Number(b.value));
                    boxes.forEach(b => b.checked = true);
                } else {
                    this.selected = [];
                    boxes.forEach(b => b.checked = false);
                }
            },
        }
    }
</script>
@endsection
