<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Masuk — PALM | PTPN IV Regional V</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.favicons')
    <link rel="preload" as="image" href="{{ asset('images/ptpn4-team-fieldwork.webp') }}" type="image/webp" media="(min-width: 1024px)">
    @vite(['resources/css/app.css'])
    <style>
        /* Keep browser autofill from painting a blue field, without removing the border or the focus ring */
        input:-webkit-autofill,
        input:-webkit-autofill:hover,
        input:-webkit-autofill:focus {
            -webkit-text-fill-color: var(--color-surface-900);
            box-shadow: 0 0 0 1000px #fff inset;
        }

        input:-webkit-autofill:focus {
            box-shadow: 0 0 0 1000px #fff inset, 0 0 0 2px rgb(from var(--color-primary-500) r g b / 0.2);
        }
    </style>
</head>

<body class="bg-surface-50 lg:bg-white min-h-screen font-sans antialiased text-surface-900">
    <div class="min-h-screen w-full flex items-center justify-center p-4 sm:p-6 short:py-2 lg:p-0 short:lg:p-0 lg:flex lg:items-stretch">
        <!-- Right 40% white editorial login column: first in DOM (mobile and Tab order), positioned right on desktop -->
        <main class="w-full max-w-[420px] bg-white rounded-2xl border border-surface-200 shadow-sm px-6 sm:px-8 py-6 short:py-3.5 lg:order-2 lg:w-[40%] lg:max-w-none lg:min-h-screen lg:rounded-none lg:border-0 lg:shadow-none lg:flex lg:flex-col lg:justify-between lg:px-10 xl:px-14 lg:py-8 short:lg:py-3">
            <!-- Unified Center Brand & Form Block -->
            <div class="w-full max-w-[380px] mx-auto lg:my-auto">
                <!-- Two-Line Brand Lockup -->
                <div id="loginBrand" class="flex items-center justify-center gap-3 mb-6 short:mb-2.5">
                    <img src="{{ asset('images/logo-PTPN4.png') }}" alt="Logo PTPN IV" width="320" height="320"
                        class="h-10 w-10 short:h-8 short:w-8 object-contain shrink-0" />
                    <div class="leading-tight text-left">
                        <span class="block text-lg font-bold tracking-tight text-surface-900">PALM</span>
                        <span class="block text-xs font-medium text-surface-500">PTPN IV Regional V</span>
                    </div>
                </div>

                @php
                    $loginError =
                        session('error') ??
                        ($errors->first('username') ??
                            ($errors->first('password') ?? ($errors->first('login') ?? null)));
                    $loginStatus = ! $loginError ? session('status') : null;
                @endphp

                <!-- Header Section -->
                <h1 class="text-3xl xl:text-[2rem] short:text-2xl font-bold text-surface-900 tracking-tight text-center leading-tight">Selamat Datang</h1>
                <p class="text-surface-600 text-sm font-medium leading-snug mt-2 {{ ($loginError || $loginStatus) ? 'mb-4' : 'mb-6' }} short:mb-3 text-center">Portal Administrasi dan Layanan Manajemen</p>

                <!-- Session Status Alert -->
                @if ($loginStatus)
                    <div id="loginStatus" role="status" class="mb-3 p-3 bg-primary-50 border border-primary-200 text-primary-800 rounded-xl">
                        <div class="flex items-baseline">
                            <i class="fas fa-circle-check text-primary-600 mr-2.5 shrink-0" aria-hidden="true"></i>
                            <span class="text-sm font-medium">{{ $loginStatus }}</span>
                        </div>
                    </div>
                @endif

                <!-- Error Alert -->
                @if ($loginError)
                    <div id="loginError" role="alert" class="mb-3 p-3 bg-danger-50 border border-danger-200 text-danger-700 rounded-xl">
                        <div class="flex items-baseline">
                            <i class="fas fa-circle-exclamation text-danger mr-2.5 shrink-0" aria-hidden="true"></i>
                            <span class="text-sm font-medium">{{ $loginError }}</span>
                        </div>
                    </div>
                @endif

                <!-- Login Form -->
                <form method="POST" action="{{ route('login.submit') }}" class="space-y-4 short:space-y-2.5" id="loginForm">
                    @csrf
                    <div class="space-y-3.5 short:space-y-2">
                        <!-- NIK Field (input name stays "username" for Laravel auth & browser autofill) -->
                        <div class="space-y-1.5">
                            <label for="username" class="block text-sm font-semibold text-surface-700">NIK</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 w-10 flex items-center justify-center text-surface-400">
                                    <i class="fas fa-user text-sm" aria-hidden="true"></i>
                                </span>
                                <input type="text" id="username" name="username" value="{{ old('username') }}"
                                    class="block w-full h-11 pl-10 pr-3.5 rounded-lg border border-surface-300 bg-white shadow-2xs text-base sm:text-sm text-surface-900 placeholder-surface-400 hover:border-surface-400 focus-visible:outline-none focus-visible:border-primary-600 focus-visible:ring-2 focus-visible:ring-primary-500/20 aria-invalid:border-danger aria-invalid:ring-2 aria-invalid:ring-danger/20 transition-colors"
                                    placeholder="Masukkan NIK (8 digit)" inputmode="numeric" required @if (!$loginError) autofocus @endif
                                    autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                                    @if ($loginError) aria-invalid="true" aria-describedby="loginError" @endif>
                            </div>
                        </div>

                        <!-- Password Field -->
                        <div class="space-y-1.5">
                            <label for="password" class="block text-sm font-semibold text-surface-700">Kata Sandi</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 w-10 flex items-center justify-center text-surface-400">
                                    <i class="fas fa-lock text-sm" aria-hidden="true"></i>
                                </span>
                                <input type="password" id="password" name="password" autocomplete="current-password"
                                    class="block w-full h-11 pl-10 pr-12 rounded-lg border border-surface-300 bg-white shadow-2xs text-base sm:text-sm text-surface-900 placeholder-surface-400 hover:border-surface-400 focus-visible:outline-none focus-visible:border-primary-600 focus-visible:ring-2 focus-visible:ring-primary-500/20 aria-invalid:border-danger aria-invalid:ring-2 aria-invalid:ring-danger/20 transition-colors"
                                    placeholder="Masukkan kata sandi" required @if ($loginError) autofocus @endif
                                    aria-describedby="{{ $loginError ? 'loginError capsLockHint' : 'capsLockHint' }}"
                                    @if ($loginError) aria-invalid="true" @endif>
                                <button type="button" id="togglePassword"
                                    class="absolute inset-y-0 right-0 w-12 flex items-center justify-center rounded-lg text-surface-500 hover:text-primary-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                                    aria-label="Tampilkan kata sandi" aria-pressed="false">
                                    <span id="eye"><i class="fas fa-eye text-base" aria-hidden="true"></i></span>
                                    <span id="eye-off" class="hidden"><i class="fas fa-eye-slash text-base" aria-hidden="true"></i></span>
                                </button>
                            </div>
                            <p id="capsLockHint" class="hidden text-xs font-medium text-warning-700" role="status">
                                <i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i>Caps Lock sedang aktif.
                            </p>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" id="submitBtn"
                        class="w-full h-11 inline-flex justify-center items-center gap-2 rounded-xl bg-primary-600 hover:bg-primary-700 active:bg-primary-800 text-white text-sm font-semibold shadow-xs transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed">
                        <span id="btnSpinner" class="hidden"><i class="fas fa-spinner motion-safe:animate-spin" aria-hidden="true"></i></span>
                        <span id="btnText">Masuk ke PALM</span>
                    </button>
                </form>

                <!-- Access Help Disclosure (placed after submit so primary Tab flow stays uninterrupted) -->
                <div class="mt-3 short:mt-2 text-center">
                    <button type="button" id="toggleLoginHelp" aria-expanded="false" aria-controls="loginHelpPanel"
                        class="text-xs font-medium text-primary-700 hover:text-primary-800 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded px-1 py-0.5">
                        Kendala masuk atau lupa kata sandi?
                    </button>
                    <div id="loginHelpPanel" role="region" aria-labelledby="loginHelpHeading"
                        class="hidden mt-2.5 p-3 rounded-xl bg-surface-50 border border-surface-200 text-left text-xs text-surface-600 leading-relaxed">
                        <p id="loginHelpHeading" class="font-semibold text-surface-800 mb-1">Bantuan Akses PALM</p>
                        <p>
                            Pengelolaan akun dan pengaturan ulang kata sandi dilakukan terpusat oleh Bagian SDM Regional V.
                            Hubungi <a href="mailto:sdm.regional5@ptpn4.co.id" class="font-medium text-primary-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded">sdm.regional5@ptpn4.co.id</a> atau petugas SDM unit kerja Anda.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Governance & Copyright Footer -->
            <footer class="w-full max-w-[380px] mx-auto mt-5 short:mt-2 lg:mt-4 pt-3 short:pt-2 border-t border-surface-100 text-center space-y-0.5">
                <p class="text-xs text-surface-500">
                    <i class="fas fa-shield-halved text-primary-700 mr-1" aria-hidden="true"></i>Akses terbatas untuk personel berwenang.
                </p>
                <p class="text-xs text-surface-500">
                    &copy; {{ date('Y') }} PTPN IV Regional V. Hak cipta dilindungi.
                </p>
            </footer>
        </main>

        <!-- Left 60% rounded inset executive panel: desktop lg+ only -->
        <aside aria-label="Tentang PALM" class="hidden lg:flex lg:order-1 lg:w-[60%] lg:h-screen lg:sticky lg:top-0 lg:p-3 xl:p-4 short:lg:p-2.5">
            <div class="w-full h-full flex flex-col justify-between gap-4 xl:gap-5 short:gap-3 overflow-hidden rounded-2xl bg-primary-900 p-7 xl:p-10 short:p-5">
                <!-- Top editorial eyebrow, headline, and summary on solid primary-900 (WCAG AAA contrast) -->
                <div id="loginHeroHeader" class="shrink-0">
                    <div id="loginHeroEyebrow">
                        <span class="text-xs font-semibold tracking-wider uppercase text-primary-100">PT Perkebunan Nusantara IV &middot; Regional V</span>
                    </div>
                    <h2 class="mt-2.5 short:mt-1.5 text-2xl xl:text-[2rem] short:text-xl font-bold leading-tight tracking-tight text-balance text-white max-w-xl">
                        Solusi Terintegrasi untuk Manajemen Sumber Daya Manusia
                    </h2>
                    <p class="mt-2 text-sm leading-relaxed text-primary-100 short:hidden max-w-lg">
                        Satu platform untuk mengintegrasikan administrasi, tata kelola, dan pengembangan SDM secara efektif dan efisien.
                    </p>
                </div>

                <!-- Middle clean full-color framed HR & plantation photograph (no dark veil, no text over people) -->
                <div class="flex-1 min-h-0 w-full rounded-xl overflow-hidden border border-white/15 bg-primary-950">
                    <div id="loginHeroPhoto" aria-hidden="true" class="w-full h-full bg-cover bg-no-repeat"
                        style="background-image: url('{{ asset('images/ptpn4-team-fieldwork.webp') }}'); background-position: center 24%;">
                    </div>
                </div>

                <!-- Bottom single-row governance strip -->
                <div id="loginHeroGov" class="shrink-0 pt-3.5 short:pt-2.5 border-t border-white/15 flex items-center gap-x-5 text-xs font-medium text-white whitespace-nowrap">
                    <span><i class="fas fa-shield-halved text-primary-200 mr-1.5" aria-hidden="true"></i>Akses Berbasis Peran</span>
                    <span><i class="fas fa-clock-rotate-left text-primary-200 mr-1.5" aria-hidden="true"></i>Jejak Audit Tercatat</span>
                    <span><i class="fas fa-lock text-primary-200 mr-1.5" aria-hidden="true"></i>Perlindungan Data Pribadi</span>
                </div>
            </div>
        </aside>
    </div>

    <!-- JavaScript -->
    <script>
        (function() {
            const pwd = document.getElementById('password');
            const toggle = document.getElementById('togglePassword');
            const eye = document.getElementById('eye');
            const eyeOff = document.getElementById('eye-off');
            const form = document.getElementById('loginForm');
            const submitBtn = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');
            const btnSpinner = document.getElementById('btnSpinner');
            const toggleHelp = document.getElementById('toggleLoginHelp');
            const helpPanel = document.getElementById('loginHelpPanel');

            // Password toggle functionality
            toggle.addEventListener('click', function() {
                const isPassword = pwd.type === 'password';
                pwd.type = isPassword ? 'text' : 'password';

                eye.classList.toggle('hidden', isPassword);
                eyeOff.classList.toggle('hidden', !isPassword);
                toggle.classList.toggle('text-primary-600', isPassword);
                toggle.classList.toggle('text-surface-500', !isPassword);
                toggle.setAttribute('aria-pressed', isPassword ? 'true' : 'false');
                toggle.setAttribute('aria-label', isPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            });

            // Caps Lock warning while typing the password
            const capsHint = document.getElementById('capsLockHint');
            const syncCaps = function(e) {
                if (typeof e.getModifierState === 'function') {
                    capsHint.classList.toggle('hidden', !e.getModifierState('CapsLock'));
                }
            };
            pwd.addEventListener('keydown', syncCaps);
            pwd.addEventListener('keyup', syncCaps);
            pwd.addEventListener('blur', function() {
                capsHint.classList.add('hidden');
            });

            // Access help disclosure
            const setHelpOpen = function(open) {
                helpPanel.classList.toggle('hidden', !open);
                toggleHelp.setAttribute('aria-expanded', open ? 'true' : 'false');
            };
            toggleHelp.addEventListener('click', function() {
                setHelpOpen(helpPanel.classList.contains('hidden'));
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && !helpPanel.classList.contains('hidden')) {
                    setHelpOpen(false);
                    toggleHelp.focus();
                }
            });

            // Form submission with loading state
            form.addEventListener('submit', function() {
                btnText.textContent = 'Memproses...';
                btnSpinner.classList.remove('hidden');
                setTimeout(function() {
                    submitBtn.disabled = true;
                }, 10);
            });

            // Restore the button when the page returns from the back/forward cache
            window.addEventListener('pageshow', function(e) {
                if (e.persisted) {
                    btnText.textContent = 'Masuk ke PALM';
                    btnSpinner.classList.add('hidden');
                    submitBtn.disabled = false;
                }
            });
        })();
    </script>
</body>

</html>
