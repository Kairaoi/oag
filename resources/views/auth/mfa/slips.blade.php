<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Setup slips · OAG Administration</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0 auto; max-width: 900px; padding: 1.5rem; color: #1c2434; font: 15px/1.45 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        h1 { color: #0a2463; font-size: 1.4rem; margin: 0 0 .25rem; }
        .top { background: #f4f6fa; border: 1px solid #dfe3ea; border-radius: .6rem; padding: 1.25rem; margin-bottom: 1.5rem; }
        .buttons { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1rem; } .buttons form { margin: 0; }
        .btn { padding: .65rem 1.1rem; border: 1px solid #0a2463; border-radius: .5rem; background: #0a2463; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .btn.light { background: #fff; color: #0a2463; }
        .slips { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); }
        .slip { border: 1px dashed #8a93a3; padding: 1rem; break-inside: avoid; }
        .name { font-weight: 700; font-size: 1.05rem; } .mail { color: #5d6779; font-size: .85rem; overflow-wrap: anywhere; }
        .code { font: 700 1.35rem ui-monospace, Menlo, Consolas, monospace; letter-spacing: .06em; margin: .5rem 0; }
        .slip ol { margin: 0; padding-left: 1.1rem; font-size: .82rem; } .slip p { margin: .4rem 0 0; font-size: .78rem; color: #5d6779; }
        @media print { .top { display: none; } body { max-width: none; padding: 0; font-size: 13px; } .slips { grid-template-columns: 1fr 1fr; } }
    </style>
</head>
<body>
    <div class="top">
        <h1>Setup slips: {{ $users->count() }} {{ $users->count() === 1 ? 'person' : 'people' }}</h1>
        @if ($users->isEmpty())
            Nothing to print. On the Users page, tick the people, then choose "Turn on MFA and print slips".
        @else
            Print, cut along the lines, and hand each person only their own slip. The codes cannot be shown again after you click "Done".
        @endif
        <div class="buttons">
            @if ($users->isNotEmpty())
                <button type="button" class="btn" onclick="window.print()">Print</button>
            @endif
            <form method="POST" action="{{ route('setup-slips.done') }}">
                @csrf
                <button type="submit" class="btn light">{{ $users->isEmpty() ? 'Back to Users' : 'Done, I have printed them' }}</button>
            </form>
        </div>
    </div>
    <div class="slips">
        @foreach ($users as $user)
            <div class="slip">
                <div class="name">{{ $user->name }}</div>
                <div class="mail">{{ $user->email }}</div>
                <div class="code">{{ $codes[$user->id] }}</div>
                <ol>
                    <li>Install Google or Microsoft Authenticator on your phone.</li>
                    <li>Sign in at {{ preg_replace('#^https?://#', '', url('/login')) }} with your password.</li>
                    <li>Scan the square code with the app.</li>
                    <li>Type the 6 numbers from the app, then the setup code above.</li>
                </ol>
                <p>Works once. Do not show it to anyone. Tear it up afterwards.</p>
            </div>
        @endforeach
    </div>
</body>
</html>
