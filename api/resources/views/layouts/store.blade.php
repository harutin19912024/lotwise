<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'lotwise — find your car')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="h-full text-slate-800">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 py-4 flex items-center justify-between">
            <a href="{{ route('storefront.index') }}" class="flex items-center gap-2">
                <span class="text-xl font-bold tracking-tight text-indigo-600">lotwise</span>
                <span class="text-xs text-slate-400">auction search</span>
            </a>
            <nav class="text-sm text-slate-500">
                <a href="{{ route('storefront.index') }}" class="hover:text-indigo-600">Browse</a>
            </nav>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 py-8">
        @yield('content')
    </main>

    <footer class="max-w-6xl mx-auto px-4 py-10 text-xs text-slate-400">
        lotwise · intent-first car-auction search · live auction data (eval source)
    </footer>
</body>
</html>
