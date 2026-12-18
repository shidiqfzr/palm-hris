<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @hasSection('title')
        <title>@yield('title') — {{ config('app.name', 'PALM') }} | PTPN IV Regional V</title>
    @else
        <title>{{ config('app.name', 'PALM') }} — PTPN IV Regional V</title>
    @endif
    @include('partials.favicons')
    @vite(['resources/css/app.css', 'resources/js/app.js'])

</head>

<body class="bg-surface-50 text-surface-800 flex flex-col min-h-screen">

    <!-- Navbar -->
    <header class="bg-white shadow sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center py-4">
                <!-- Brand -->
                <div class="flex items-center gap-3">
                    <img src="{{ asset('images/logo-PTPN4.png') }}" alt="" class="h-8 w-8 object-contain shrink-0">
                    <div class="leading-tight">
                        <p class="text-sm font-bold text-surface-900">PALM</p>
                        <p class="text-xs text-surface-500">PTPN IV Regional V</p>
                    </div>
                </div>

                <!-- Hamburger (mobile) -->
                <div class="sm:hidden">
                    <button id="navToggle" type="button" class="text-surface-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 text-2xl"
                        aria-label="Buka menu" aria-controls="mobileMenu" aria-expanded="false">
                        <span aria-hidden="true">☰</span>
                    </button>
                </div>

                <!-- Desktop Nav -->
                <nav aria-label="Navigasi utama" class="hidden sm:flex items-center space-x-6 font-medium text-sm sm:text-base">
                    <a href="{{ route('user.employees.index') }}" class="text-surface-700 hover:text-info transition" @if (request()->routeIs('user.employees.*')) aria-current="page" @endif>Karyawan</a>
                    <a href="{{ route('user.trainings.index') }}" class="text-surface-700 hover:text-info transition" @if (request()->routeIs('user.trainings.*')) aria-current="page" @endif>Pelatihan</a>
                </nav>
            </div>

            <!-- Mobile Nav -->
            <nav id="mobileMenu" aria-label="Navigasi seluler" class="sm:hidden hidden pb-4 space-y-2 text-sm font-medium border-t pt-4">
                <a href="{{ route('user.employees.index') }}" class="block text-surface-700 hover:text-info transition px-2" @if (request()->routeIs('user.employees.*')) aria-current="page" @endif>Karyawan</a>
                <a href="{{ route('user.trainings.index') }}" class="block text-surface-700 hover:text-info transition px-2" @if (request()->routeIs('user.trainings.*')) aria-current="page" @endif>Pelatihan</a>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-1 py-10 px-4 sm:px-6 lg:px-8">
        <div class="max-w-7xl mx-auto">
            @yield('content')
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-white border-t py-4 text-center text-sm text-surface-500">
        &copy; {{ date('Y') }} PTPN IV Regional V. Hak cipta dilindungi.
    </footer>

    <!-- Mobile Toggle Script -->
    <script>
        const navToggle = document.getElementById('navToggle');
        const mobileMenu = document.getElementById('mobileMenu');

        navToggle.addEventListener('click', () => {
            const open = mobileMenu.classList.toggle('hidden') === false;
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            navToggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
        });
    </script>
</body>

</html>
