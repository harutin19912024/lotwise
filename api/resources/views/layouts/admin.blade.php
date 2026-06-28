<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'lotwise admin')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="h-full text-slate-800">
<div class="flex min-h-full">
    <aside class="w-56 bg-slate-900 text-slate-300 flex-shrink-0 flex flex-col">
        <div class="px-5 py-5 text-white font-bold">lot<span class="text-indigo-400">wise</span> <span class="text-slate-500 text-xs">admin</span></div>
        <nav class="px-3 space-y-1 text-sm flex-1">
            @php($nav = ['admin.dashboard' => 'Dashboard', 'admin.lots' => 'Cars (DB)', 'admin.api' => 'API source', 'admin.import' => 'Import CSV', 'admin.fields' => 'Feed fields', 'admin.settings' => 'Settings'])
            @foreach($nav as $route => $label)
                <a href="{{ route($route) }}"
                   class="block rounded-lg px-3 py-2 {{ request()->routeIs($route) ? 'bg-indigo-600 text-white' : 'hover:bg-slate-800' }}">
                    {{ $label }}
                </a>
            @endforeach
            <a href="/adminer/" class="block rounded-lg px-3 py-2 hover:bg-slate-800">Adminer (raw DB)</a>
        </nav>
        <div class="px-4 py-4 border-t border-slate-800 text-xs">
            <p class="text-slate-400">{{ auth('admin')->user()?->email }}</p>
            <form method="POST" action="{{ route('admin.logout') }}" class="mt-2">
                @csrf
                <button class="text-slate-300 hover:text-white">Sign out →</button>
            </form>
        </div>
    </aside>
    <main class="flex-1 p-8 min-w-0">
        @yield('content')
    </main>
</div>
</body>
</html>
