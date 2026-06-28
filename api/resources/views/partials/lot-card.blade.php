@php($total = $lot['estimated_total'] ?? ($lot->estimated_total ?? 0))
@php($title = $lot['title'] ?? '')
@php($photo = ($lot['photo_urls'][0] ?? null) ?? (is_object($lot) ? ($lot->photo_urls[0] ?? null) : null))
@php($id = is_array($lot) ? ($lot['id'] ?? null) : ($lot->id ?? null))
<a href="{{ $id ? route('storefront.show', $id) : '#' }}"
   class="block bg-white rounded-xl border border-slate-200 overflow-hidden hover:shadow-md hover:border-indigo-300 transition">
    <div class="aspect-[4/3] bg-slate-100">
        @if($photo)
            <img src="{{ $photo }}" alt="{{ $title }}" class="w-full h-full object-cover" loading="lazy">
        @endif
    </div>
    <div class="p-4">
        <div class="flex items-start justify-between gap-2">
            <h3 class="font-semibold leading-tight">{{ $title }}</h3>
            <span class="text-indigo-600 font-bold whitespace-nowrap">${{ number_format($total) }}</span>
        </div>
        <p class="mt-1 text-xs text-slate-500">
            {{ $lot['odometer'] ? number_format($lot['odometer']).' mi' : '—' }}
            · {{ ucfirst($lot['damage_severity'] ?? '') }} damage
            · {{ $lot['title_status'] ?? '' }}
        </p>
        <p class="mt-1 text-xs text-slate-500">
            {{ $lot['location_city'] ?? '' }}, {{ $lot['location_state'] ?? '' }}
            @if(($lot['runs_and_drives'] ?? false)) · <span class="text-emerald-600">runs &amp; drives</span> @endif
        </p>
        @isset($reason)
            <p class="mt-2 text-sm text-slate-700 bg-indigo-50 rounded-lg p-2">
                <span class="font-medium text-indigo-700">Why this fits:</span> {{ $reason }}
            </p>
        @endisset
    </div>
</a>
