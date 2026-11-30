<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Office of the Attorney General</title>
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
        .text-accent { color: #7fe3ee; }
        .bg-accent { background-color: #17a2b8; }
        .bg-accent:hover { background-color: #128a9d; }
        .hero {
            background:
                radial-gradient(circle at 85% 20%, rgba(127, 227, 238, 0.16), transparent 40%),
                radial-gradient(circle at 10% 90%, rgba(245, 166, 35, 0.10), transparent 35%),
                linear-gradient(160deg, #0a2463 0%, #071a4a 100%);
        }
        .module-card { transition: box-shadow .2s ease, transform .2s ease; }
        .module-card:hover { box-shadow: 0 10px 30px rgba(10, 36, 99, .10); transform: translateY(-2px); }
        .icon-chip { width: 44px; height: 44px; }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 flex flex-col min-h-screen">

    <!-- Utility Bar -->
    <div class="bg-navy-dark text-blue-100 text-xs uppercase tracking-wide">
        <div class="container mx-auto px-4 md:px-6 py-1 flex justify-between">
            <span>Government of Kiribati &mdash; Office of the Attorney General</span>
            <span class="hidden md:inline text-accent font-semibold">Official Government Portal</span>
        </div>
    </div>

    <!-- Header -->
    <header class="bg-white border-b-4 border-gold">
        <div class="container mx-auto px-4 md:px-6 py-4 flex flex-wrap justify-between items-center gap-3">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/oag_logo.png') }}" alt="Coat of Arms of the Republic of Kiribati" class="h-12">
                <div>
                    <div class="font-serif-heading font-bold text-navy text-lg leading-tight">Case Management System</div>
                    <div class="text-xs uppercase tracking-wider text-gray-500">Office of the Attorney General</div>
                </div>
            </div>
            <nav>
                @if (Route::has('login'))
                    <div class="flex space-x-3">
                        @auth
                            <a href="{{ url('/home') }}" class="px-4 py-2 rounded text-sm font-semibold text-navy border border-navy hover:bg-navy hover:text-white transition">Go to Dashboard</a>
                        @else
                            <a href="{{ route('login') }}" class="px-4 py-2 rounded text-sm font-semibold text-navy border border-navy hover:bg-navy hover:text-white transition">Log in</a>

                            @if (Route::has('register'))
                                <a href="{{ route('register') }}" class="px-4 py-2 rounded text-sm font-semibold text-white bg-accent transition">Register</a>
                            @endif
                        @endauth
                    </div>
                @endif
            </nav>
        </div>
    </header>

    <!-- Hero -->
    <section class="hero text-white">
        <div class="container mx-auto px-4 md:px-6 py-16 md:py-24 grid md:grid-cols-5 gap-10 items-center">
            <div class="md:col-span-3">
                <span class="inline-block text-xs font-bold uppercase tracking-widest text-accent border border-blue-300 border-opacity-40 rounded px-3 py-1 mb-5">Official Case Management System</span>
                <h1 class="font-serif-heading text-4xl md:text-5xl font-bold leading-tight mb-5">Criminal Case <span class="text-accent">Management Portal</span></h1>
                <p class="text-lg text-blue-100 mb-8 max-w-xl">Register, review and track criminal cases through every stage &mdash; from initial complaint to court hearing and appeal &mdash; in one system used across the Office of the Attorney General.</p>
                <div class="flex flex-wrap gap-3">
                    @auth
                        <a href="{{ url('/home') }}" class="inline-block px-6 py-3 bg-accent text-white rounded font-semibold transition">Go to Dashboard &rarr;</a>
                    @else
                        <a href="{{ route('login') }}" class="inline-block px-6 py-3 bg-accent text-white rounded font-semibold transition"><i class="fas fa-lock mr-2"></i>Staff Login</a>
                    @endauth
                </div>
            </div>
            <div class="md:col-span-2 hidden md:block">
                <div class="bg-white bg-opacity-5 border border-white border-opacity-10 rounded-lg p-6">
                    <div class="flex items-center gap-4 mb-6">
                        <img src="{{ asset('images/oag_logo.png') }}" alt="" class="h-16 bg-white rounded-full p-1">
                        <div>
                            <div class="text-xs uppercase tracking-widest text-accent font-bold">Republic of Kiribati</div>
                            <div class="font-serif-heading text-xl font-bold">Office of the Attorney General</div>
                        </div>
                    </div>
                    <ul class="space-y-3 text-sm text-blue-100">
                        <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Criminal, civil &amp; appeal matters</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Role-based access, fully audited</li>
                        <li class="flex items-center"><i class="fas fa-check-circle text-gold w-6"></i>Court hearings &amp; registry dispatches</li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- Divisions -->
    <main class="container mx-auto px-4 md:px-6 py-16 flex-1">
        <div class="text-center max-w-2xl mx-auto mb-10">
            <h2 class="font-serif-heading text-2xl md:text-3xl font-bold text-navy mb-3">About This System</h2>
            <p class="text-gray-600">
                This is the internal case management system for the Office of the Attorney General, Republic of Kiribati.
                It supports the registration, review and tracking of criminal, civil and appeal cases, court hearings and
                victim records, and is restricted to authorised staff.
            </p>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach ([
                ['fa-gavel', 'Criminal', 'Case registration, reviews, AG decisions, hearings and appeals.'],
                ['fa-balance-scale', 'Civil', 'Civil litigation matters from filing through to judgment.'],
                ['fa-comments', 'Legal Advice', 'Requests for advice from ministries and their responses.'],
                ['fa-pen-nib', 'Drafting', 'Bills and regulations tracked through each drafting stage.'],
            ] as [$icon, $title, $desc])
                <div class="module-card bg-white border border-gray-200 rounded-lg p-6">
                    <div class="icon-chip rounded bg-navy text-white flex items-center justify-center mb-4">
                        <i class="fas {{ $icon }}"></i>
                    </div>
                    <h3 class="font-bold text-gray-900 mb-1">{{ $title }}</h3>
                    <p class="text-sm text-gray-600">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-navy text-blue-100 py-8">
        <div class="container mx-auto px-4 md:px-6 text-center text-sm">
            <p class="mb-1 font-semibold text-white">Office of the Attorney General</p>
            <p class="mb-3">Republic of Kiribati &middot; Bairiki, Tarawa</p>
            <p class="text-xs text-blue-300">&copy; {{ date('Y') }} Government of Kiribati &middot; Office of the Attorney General. Internal system for authorised personnel only.</p>
        </div>
    </footer>

</body>
</html>
