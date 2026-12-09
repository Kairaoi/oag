<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Case Management System · Office of the Attorney General</title>
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        body { font-family: 'Inter', system-ui, sans-serif; -webkit-font-smoothing: antialiased; }
        .font-serif-heading { font-family: Georgia, 'Times New Roman', serif; }
        .bg-navy { background-color: #0a2463; }
        .bg-navy-dark { background-color: #071a4a; }
        .text-navy { color: #0a2463; }
        .border-navy { border-color: #0a2463; }
        .border-gold { border-color: #f5a623; }
        .text-gold { color: #f5a623; }
        .bg-gold { background-color: #f5a623; }
        .bg-gold:hover { background-color: #e0951a; }
        .text-accent { color: #7fe3ee; }
        .hero {
            background:
                radial-gradient(circle at 85% 20%, rgba(127, 227, 238, 0.14), transparent 40%),
                radial-gradient(circle at 10% 90%, rgba(245, 166, 35, 0.10), transparent 35%),
                linear-gradient(160deg, #0a2463 0%, #071a4a 100%);
        }
        .module-card { transition: box-shadow .2s ease, transform .2s ease; }
        .module-card:hover { box-shadow: 0 10px 30px rgba(10, 36, 99, .10); transform: translateY(-2px); }
        .icon-chip { width: 44px; height: 44px; }
        .flow-step { position: relative; }
        .flow-step:not(:last-child)::after { content: '\f054'; font-family: 'Font Awesome 5 Free'; font-weight: 900; position: absolute;
            right: -.85rem; top: 50%; transform: translateY(-50%); color: #c3ccdf; font-size: .75rem; }
        @media (max-width: 767px) { .flow-step:not(:last-child)::after { display: none; } }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 flex flex-col min-h-screen">

    <!-- Utility bar -->
    <div class="bg-navy-dark text-blue-100 text-xs uppercase tracking-wide">
        <div class="container mx-auto px-4 md:px-6 py-1 flex justify-between">
            <span>Government of Kiribati &mdash; Office of the Attorney General</span>
            <span class="hidden md:inline text-accent font-semibold">Official Government Portal</span>
        </div>
    </div>

    <!-- Header: one way in -->
    <header class="bg-white border-b-4 border-gold">
        <div class="container mx-auto px-4 md:px-6 py-4 flex flex-wrap justify-between items-center gap-3">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/oag_logo.png') }}" alt="Coat of Arms of the Republic of Kiribati" class="h-12">
                <div>
                    <div class="font-serif-heading font-bold text-navy text-lg leading-tight">Case Management System</div>
                    <div class="text-xs uppercase tracking-wider text-gray-500">Office of the Attorney General</div>
                </div>
            </div>
            @auth
                <a href="{{ url('/home') }}" class="px-4 py-2 rounded text-sm font-semibold text-white bg-navy">Go to your dashboard &rarr;</a>
            @else
                <a href="{{ route('login') }}" class="px-4 py-2 rounded text-sm font-semibold text-navy border border-navy hover:bg-navy hover:text-white transition"><i class="fas fa-lock mr-2"></i>Sign in</a>
            @endauth
        </div>
    </header>

    <!-- Hero -->
    <section class="hero text-white">
        <div class="container mx-auto px-4 md:px-6 py-14 md:py-20 grid md:grid-cols-5 gap-10 items-center">
            <div class="md:col-span-3">
                <span class="inline-block text-xs font-bold uppercase tracking-widest text-accent border border-blue-300 border-opacity-40 rounded px-3 py-1 mb-5">Republic of Kiribati</span>
                <h1 class="font-serif-heading text-4xl md:text-5xl font-bold leading-tight mb-5">Case Management System</h1>
                <p class="text-lg text-blue-100 mb-6 max-w-xl">
                    The Office of the Attorney General's system for criminal prosecutions, civil matters, legal advice and
                    legislative drafting &mdash; each file tracked from the day it arrives to the day it is closed.
                </p>
                <ul class="grid sm:grid-cols-2 gap-x-6 gap-y-2 text-sm text-blue-100 max-w-xl">
                    <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Each person sees the work waiting on them</li>
                    <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Access by role, with every step recorded</li>
                    <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Charges signed by the AG in the system</li>
                    <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Certified records ready to print</li>
                </ul>
            </div>

            <!-- Sign-in panel -->
            <div class="md:col-span-2">
                <div class="bg-white text-gray-800 rounded-lg shadow-xl p-6 md:p-7">
                    @auth
                        <div class="flex items-center gap-3 mb-4">
                            <span class="w-10 h-10 rounded-full bg-gold text-navy font-bold flex items-center justify-center">{{ strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                            <div>
                                <div class="text-xs uppercase tracking-wider text-gray-500">Signed in as</div>
                                <div class="font-semibold text-navy">{{ Auth::user()->name }}</div>
                            </div>
                        </div>
                        <a href="{{ url('/home') }}" class="block text-center w-full px-5 py-3 bg-navy text-white rounded font-semibold">Go to your dashboard &rarr;</a>
                    @else
                        <div class="flex items-center gap-3 mb-4">
                            <img src="{{ asset('images/oag_logo.png') }}" alt="" class="h-12">
                            <div>
                                <div class="text-xs uppercase tracking-wider text-gray-500">Staff access</div>
                                <div class="font-serif-heading text-xl font-bold text-navy">Sign in to continue</div>
                            </div>
                        </div>
                        <p class="text-sm text-gray-600 mb-5">Use the account issued to you by the Office of the Attorney General.</p>
                        <a href="{{ route('login') }}" class="block text-center w-full px-5 py-3 bg-gold text-navy rounded font-bold transition"><i class="fas fa-lock mr-2"></i>Sign in</a>
                        <div class="flex justify-between text-xs text-gray-500 mt-4">
                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}" class="text-navy hover:underline">Forgotten your password?</a>
                            @endif
                            <span>No account? Ask the system administrator.</span>
                        </div>
                    @endauth
                </div>
            </div>
        </div>
    </section>

    <main class="flex-1">
        <!-- Divisions -->
        <section class="container mx-auto px-4 md:px-6 py-14">
            <div class="text-center max-w-2xl mx-auto mb-8">
                <h2 class="font-serif-heading text-2xl md:text-3xl font-bold text-navy mb-2">One system for the whole office</h2>
                <p class="text-gray-600">Four divisions work in the same system; each sees only the files and steps for their role.</p>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
                @foreach ([
                    ['fa-gavel', 'Criminal', 'Files from the Police through review, the DPP and AG, court, appeal and closure.'],
                    ['fa-balance-scale', 'Civil', 'Civil litigation from filing through hearings to judgment.'],
                    ['fa-comments', 'Legal Advice', 'Requests for advice from ministries, tracked to a response.'],
                    ['fa-pen-nib', 'Drafting', 'Bills and regulations through each drafting stage.'],
                ] as [$icon, $title, $desc])
                    <div class="module-card bg-white border border-gray-200 rounded-lg p-6">
                        <div class="icon-chip rounded bg-navy text-white flex items-center justify-center mb-4"><i class="fas {{ $icon }}"></i></div>
                        <h3 class="font-bold text-gray-900 mb-1">{{ $title }}</h3>
                        <p class="text-sm text-gray-600">{{ $desc }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <!-- How a criminal file moves -->
        <section class="bg-white border-t border-b border-gray-200">
            <div class="container mx-auto px-4 md:px-6 py-12">
                <h2 class="font-serif-heading text-xl md:text-2xl font-bold text-navy mb-6 text-center">How a criminal file moves</h2>
                <ol class="grid grid-cols-2 md:grid-cols-6 gap-6 text-center">
                    @foreach ([
                        ['fa-inbox', 'Registry', 'Registers the file from the Police'],
                        ['fa-user-tie', 'DPP', 'Allocates it to a lawyer'],
                        ['fa-clipboard-check', 'Lawyer', 'Reviews the evidence and drafts the charge'],
                        ['fa-stamp', 'DPP & AG', 'Review, approve and sign'],
                        ['fa-gavel', 'Court', 'Charge filed; hearing and judgment'],
                        ['fa-lock', 'Closed', 'After any appeal is decided'],
                    ] as [$icon, $who, $what])
                        <li class="flow-step">
                            <div class="w-12 h-12 mx-auto rounded-full bg-navy text-white flex items-center justify-center mb-2"><i class="fas {{ $icon }}"></i></div>
                            <div class="font-semibold text-navy text-sm">{{ $who }}</div>
                            <div class="text-xs text-gray-500">{{ $what }}</div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer class="bg-navy text-blue-100 py-8">
        <div class="container mx-auto px-4 md:px-6 text-center text-sm">
            <p class="mb-1 font-semibold text-white">Office of the Attorney General</p>
            <p class="mb-3">Republic of Kiribati &middot; Bairiki, Tarawa</p>
            <p class="text-xs text-blue-300">&copy; {{ now('Pacific/Tarawa')->year }} Government of Kiribati &middot; Office of the Attorney General. Internal system for authorised personnel only.</p>
        </div>
    </footer>

</body>
</html>
