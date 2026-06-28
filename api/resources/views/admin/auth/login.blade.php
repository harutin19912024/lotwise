<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>lotwise admin — sign in</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center;
               font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background:#0b1020; color:#e4e4e7; }
        .card { width:360px; background:#151b2e; border:1px solid #232b42; border-radius:16px; padding:30px 28px; }
        .brand { font-weight:800; letter-spacing:1px; color:#fff; font-size:24px; text-align:center; }
        .brand span { color:#818cf8; }
        .sub { text-align:center; color:#71717a; font-size:12px; margin:4px 0 22px; }
        label { display:block; font-size:12px; color:#a1a1aa; margin:14px 0 6px; }
        input { width:100%; padding:11px 12px; border-radius:9px; border:1px solid #2e3854; background:#0b1020;
                color:#fff; font-size:14px; }
        input:focus { outline:none; border-color:#6366f1; }
        .row { display:flex; align-items:center; gap:8px; margin-top:14px; font-size:13px; color:#a1a1aa; }
        button { width:100%; margin-top:20px; padding:12px; border:none; border-radius:9px; background:#6366f1;
                 color:#fff; font-weight:600; font-size:14px; cursor:pointer; }
        button:hover { background:#4f46e5; }
        .err { background:#7f1d1d; color:#fecaca; border-radius:9px; padding:10px 12px; font-size:13px; margin-bottom:14px; }
    </style>
</head>
<body>
    <form class="card" method="POST" action="{{ route('admin.login.attempt') }}">
        @csrf
        <div class="brand">lot<span>wise</span></div>
        <div class="sub">Administration panel</div>

        @if ($errors->any())
            <div class="err">{{ $errors->first() }}</div>
        @endif

        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autofocus required>

        <label for="password">Password</label>
        <input id="password" name="password" type="password" required>

        <div class="row">
            <input id="remember" name="remember" type="checkbox" style="width:auto">
            <label for="remember" style="margin:0">Remember me</label>
        </div>

        <button type="submit">Sign in</button>
    </form>
</body>
</html>
