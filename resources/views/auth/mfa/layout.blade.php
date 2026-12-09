{{-- Stands alone: the normal layout shows menus and notifications, which come only after the code. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') · OAG Case Management System</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1rem;
            background: #f4f6fa; color: #1c2434; font: 16px/1.5 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        .box { width: 100%; max-width: 460px; background: #fff; border: 1px solid #dfe3ea; border-top: 4px solid #f5a623; border-radius: .75rem;
            padding: 2rem; box-shadow: 0 12px 40px rgba(10, 36, 99, .12); }
        .crest { display: block; height: 64px; margin: 0 auto 1rem; }
        h1 { font-size: 1.4rem; color: #0a2463; margin: 0 0 .25rem; text-align: center; }
        .lead { color: #5d6779; margin: 0 0 1.25rem; text-align: center; }
        ol { padding-left: 1.25rem; margin: 0 0 1rem; } li { margin-bottom: .6rem; }
        .qr { text-align: center; } .qr svg { width: 200px; height: 200px; }
        .key { font-family: ui-monospace, Menlo, Consolas, monospace; word-break: break-all; background: #f4f6fa; padding: .4rem .6rem; border-radius: .4rem; display: block; margin-top: .3rem; }
        label { display: block; font-weight: 600; margin-bottom: .3rem; }
        input[name=code] { width: 100%; font-size: 1.4rem; letter-spacing: .15em; text-align: center; padding: .6rem; border: 1px solid #b9c2d3; border-radius: .5rem; }
        input.text { width: 100%; font: inherit; padding: .65rem .75rem; border: 1px solid #b9c2d3; border-radius: .5rem; }
        .error { color: #b42318; margin-top: .4rem; } .small { font-size: .88rem; color: #5d6779; }
        .btn { display: block; width: 100%; margin-top: 1rem; padding: .75rem; border: 0; border-radius: .5rem; background: #0a2463; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .btn.light { background: #fff; color: #0a2463; border: 1px solid #b9c2d3; }
        .link { display: block; margin: 1rem auto 0; border: 0; background: none; color: #0a2463; font: inherit; font-size: .9rem; text-decoration: underline; cursor: pointer; }
        .codes { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 1rem; font-family: ui-monospace, Menlo, Consolas, monospace; background: #f4f6fa; padding: 1rem; border-radius: .5rem; text-align: center; }
        @media print { .no-print { display: none !important; } body { background: #fff; } .box { box-shadow: none; } }
    </style>
</head>
<body>
    <main class="box">
        <img src="{{ asset('images/oag_logo.png') }}" alt="Coat of Arms of the Republic of Kiribati" class="crest">
        @yield('content')
        <form method="POST" action="{{ route('logout') }}" class="no-print">
            @csrf
            <button type="submit" class="link">Sign out</button>
        </form>
    </main>
    @yield('scripts')
</body>
</html>
