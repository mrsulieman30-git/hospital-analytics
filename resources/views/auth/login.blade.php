@php
    $hospital = $hospital ?? \App\Models\HospitalSetting::current();
    $logoRel = ! empty($hospital->logo_path) ? ltrim($hospital->logo_path, '/') : 'images/kaafi_logo.png';
@endphp
<!DOCTYPE html>
<html lang="en" class="h-screen max-h-screen overflow-hidden">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $hospital->hospital_name ?? 'Kaafi Hospitals' }} — Operations & Analytics Portal">
    <title>{{ $hospital->hospital_name ?? 'Kaafi Hospitals' }} — Sign In</title>
    <link rel="icon" type="image/png" href="{{ asset($logoRel) }}">

    <!-- Immediate Theme Sync (Optional Light / Dark Mode) -->
    <script>
        try {
            if (localStorage.getItem('hospital_theme') === 'dark') {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        } catch (_) {}
    </script>

    <!-- Solid Brand Colors Inherited from Hospital Logo Settings -->
    <style>
        :root {
            --color-primary: {{ $hospital->primary_color ?? '#124E78' }};
            --color-secondary: {{ $hospital->secondary_color ?? '#1E293B' }};
            --color-accent: {{ $hospital->accent_color ?? '#C81D25' }};
        }

        html, body {
            height: 100vh;
            max-height: 100vh;
            overflow: hidden;
            margin: 0;
            padding: 0;
        }

        .login-page-bg {
            background-color: #F1F5F9;
            color: #0F172A;
        }
        html.dark .login-page-bg {
            background-color: #0B1220;
            color: #F8FAFC;
        }

        .login-card-solid {
            background-color: #FFFFFF;
            border: 1px solid #E2E8F0;
        }
        html.dark .login-card-solid {
            background-color: #111827;
            border: 1px solid #1F2937;
        }

        .login-input-solid {
            background-color: #F8FAFC;
            border: 1.5px solid #CBD5E1;
            color: #0F172A;
            transition: border-color 150ms ease, background-color 150ms ease;
        }
        .login-input-solid:focus {
            background-color: #FFFFFF;
            border-color: var(--color-primary);
            outline: none;
        }
        html.dark .login-input-solid {
            background-color: #1E293B;
            border-color: #334155;
            color: #F8FAFC;
        }
        html.dark .login-input-solid:focus {
            background-color: #0F172A;
            border-color: var(--color-accent);
        }
    </style>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page-bg h-screen max-h-screen w-screen overflow-hidden fixed inset-0 antialiased flex flex-col justify-between transition-colors duration-200"
      x-data="solidBrandLogin()"
      x-init="initLogin()">

    <!-- MOBILE BACKGROUND LARGE LOGO (Visible only behind login on mobile screens) -->
    <div id="mobile-bg-logo"
         class="fixed inset-0 flex items-center justify-center pointer-events-none lg:hidden z-0 overflow-hidden px-4">
        <img src="{{ asset($logoRel) }}?v=2"
             alt="{{ $hospital->hospital_name ?? 'Kaafi Hospitals' }}"
             class="w-[90vw] max-w-[440px] h-auto object-contain opacity-[0.16] select-none">
    </div>

    <!-- TOP BAR: Hospital Label & Optional Light / Dark Mode Switch -->
    <header class="relative z-20 w-full px-5 py-3 sm:px-8 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-2 text-xs font-bold tracking-wide uppercase"
             style="color: var(--color-primary);">
            <span class="w-2.5 h-2.5 rounded-full inline-block" style="background-color: var(--color-accent);"></span>
            <span class="dark:text-slate-200">{{ $hospital->hospital_name ?? 'Kaafi Hospitals' }}</span>
        </div>

        <div class="flex items-center gap-2">
            <!-- Single Opposite-Language Flag Switcher -->
            <button type="button"
                    @click="$store.app.setLocale($store.app.locale === 'en' ? 'so' : 'en')"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer"
                    :class="isDark
                        ? 'bg-slate-800 border-slate-700 text-slate-100 hover:bg-slate-700'
                        : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-100'"
                    :title="$store.app.locale === 'en' ? 'Switch language to Af-Soomaali (SO)' : 'Switch language to English (EN)'">
                <svg x-show="$store.app.locale === 'en'" class="w-5 h-3.5 rounded-[2px] shrink-0" viewBox="0 0 36 24" aria-hidden="true">
                    <rect width="36" height="24" fill="#4189DD"/>
                    <polygon points="18,4.2 19.76,9.62 25.46,9.62 20.85,12.97 22.61,18.38 18,15.03 13.39,18.38 15.15,12.97 10.54,9.62 16.24,9.62" fill="#FFFFFF"/>
                </svg>
                <svg x-show="$store.app.locale === 'so'" x-cloak class="w-5 h-3.5 rounded-[2px] shrink-0" viewBox="0 0 36 24" aria-hidden="true">
                    <rect width="36" height="24" fill="#B22234"/>
                    <rect y="2" width="36" height="2" fill="#FFFFFF"/>
                    <rect y="6" width="36" height="2" fill="#FFFFFF"/>
                    <rect y="10" width="36" height="2" fill="#FFFFFF"/>
                    <rect y="14" width="36" height="2" fill="#FFFFFF"/>
                    <rect y="18" width="36" height="2" fill="#FFFFFF"/>
                    <rect y="22" width="36" height="2" fill="#FFFFFF"/>
                    <rect width="16" height="13" fill="#3C3B6E"/>
                </svg>
                <span class="font-mono text-[11px]" x-text="$store.app.locale === 'en' ? 'SO' : 'EN'">SO</span>
            </button>

            <button type="button"
                    id="login-theme-toggle"
                    @click="toggleTheme()"
                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold border transition cursor-pointer"
                    :class="isDark
                        ? 'bg-slate-800 border-slate-700 text-amber-300 hover:bg-slate-700'
                        : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-100'"
                    title="Optional Light / Dark Mode">
                <svg x-show="isDark" x-cloak class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
                </svg>
                <svg x-show="!isDark" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
                </svg>
                <span x-text="isDark ? 'Dark Mode' : 'Light Mode'">Light Mode</span>
            </button>
        </div>
    </header>

    <!-- MAIN SOLID SPLIT LOGIN CONTAINER -->
    <main class="relative z-10 flex-1 flex items-center justify-center px-4 py-2 min-h-0">
        <div id="solid-login-card"
             class="login-card-solid relative w-full max-w-[900px] rounded-2xl shadow-xl overflow-hidden grid grid-cols-1 lg:grid-cols-12">

            <!-- Solid Accent Top Strip Inherited from Logo -->
            <div class="lg:col-span-12 h-1.5 w-full" style="background-color: var(--color-accent);"></div>

            <!-- DESKTOP LEFT PANEL: Solid Brand Primary Background + Full-Fill Large Logo -->
            <div id="desktop-large-logo-panel"
                 class="hidden lg:flex lg:col-span-6 flex-col items-center justify-center text-center p-8 text-white"
                 style="background-color: var(--color-primary);">

                <div class="w-full max-w-[380px] rounded-2xl bg-white px-4 py-3.5 flex items-center justify-center shadow-lg mb-6">
                    <img src="{{ asset($logoRel) }}?v=2"
                         alt="{{ $hospital->hospital_name ?? 'Kaafi Hospitals' }}"
                         class="w-full h-auto max-h-48 object-contain">
                </div>

                <h1 class="text-2xl font-black tracking-tight text-white">
                    {{ $hospital->hospital_name ?? 'Kaafi Hospitals' }}
                </h1>

                <div class="w-16 h-1 rounded-full my-3" style="background-color: var(--color-accent);"></div>

                <p class="text-xs font-medium text-white/90 max-w-xs leading-relaxed">
                    {{ $hospital->tagline ?? 'Clinical Analytics & Hospital Operations Intelligence Platform' }}
                </p>

                @if(!empty($hospital->address))
                    <p class="text-[11px] font-mono text-white/75 mt-3">
                        {{ $hospital->address }}
                    </p>
                @endif
            </div>

            <!-- FORM PANEL: Solid Surface + Brand Inherited Buttons/Accents -->
            <div class="lg:col-span-6 p-6 sm:p-10 flex flex-col justify-center">
                <div class="mb-6">
                    <span class="inline-block px-2.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider text-white mb-2"
                          style="background-color: var(--color-secondary);">
                        Staff Portal Access
                    </span>
                    <h2 class="text-2xl sm:text-3xl font-black tracking-tight text-slate-900 dark:text-white">
                        Sign In
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Enter your authorized hospital email and password.
                    </p>
                </div>

                @if($errors->any())
                    <div class="mb-4 p-3 rounded-lg bg-red-50 dark:bg-red-950/60 border border-red-300 dark:border-red-800 text-red-700 dark:text-red-300 text-xs font-semibold flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-4 p-3 rounded-lg bg-red-50 dark:bg-red-950/60 border border-red-300 dark:border-red-800 text-red-700 dark:text-red-300 text-xs font-semibold flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <form action="{{ route('login.post') }}" method="POST" class="space-y-4">
                    @csrf

                    <div class="space-y-1.5">
                        <label for="email" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                            Hospital Email / Username
                        </label>
                        <div class="relative">
                            <input type="text"
                                   name="email"
                                   id="email"
                                   value="{{ old('email') }}"
                                   required
                                   autofocus
                                   placeholder="staff@kaafihospitals.org"
                                   class="login-input-solid w-full py-2.5 pl-3.5 pr-10 rounded-lg text-sm font-medium">
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                            Password
                        </label>
                        <div class="relative">
                            <input :type="showPassword ? 'text' : 'password'"
                                   name="password"
                                   id="password"
                                   required
                                   placeholder="Enter your password"
                                   class="login-input-solid w-full py-2.5 pl-3.5 pr-10 rounded-lg text-sm font-medium">
                            <button type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer"
                                    :title="showPassword ? 'Hide password' : 'Show password'">
                                <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="showPassword" x-cloak class="w-4 h-4" style="color: var(--color-accent);" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-0.5 text-xs">
                        <label class="flex items-center gap-2 cursor-pointer select-none text-slate-600 dark:text-slate-300">
                            <input type="checkbox"
                                   name="remember"
                                   value="1"
                                   class="w-3.5 h-3.5 rounded border-slate-300 dark:border-slate-600 cursor-pointer"
                                   style="accent-color: var(--color-primary);">
                            <span>Remember me</span>
                        </label>
                        <button type="button"
                                @click="fillAdmin()"
                                class="font-bold hover:underline cursor-pointer"
                                style="color: var(--color-primary);">
                            Forgot password?
                        </button>
                    </div>

                    <div class="pt-2">
                        <button type="submit"
                                class="w-full py-3 px-6 rounded-lg text-white font-bold text-sm tracking-wide shadow-sm hover:opacity-95 active:opacity-90 transition cursor-pointer flex items-center justify-center gap-2"
                                style="background-color: var(--color-primary);">
                            <span>Sign In</span>
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <!-- FOOTER -->
    <footer class="relative z-20 w-full px-4 py-2.5 text-center text-[10px] text-slate-500 dark:text-slate-400 font-mono shrink-0">
        {{ $hospital->hospital_name ?? 'Kaafi Hospitals' }} &bull; Developed by SEHTECH Healthcare Solutions (Mohammad Sulieman)
    </footer>

    <!-- Custom Red Highlighted Cursor Halo -->
    <div id="kaafi-red-cursor-halo" class="kaafi-red-cursor-halo" aria-hidden="true"></div>

    <script>
        function solidBrandLogin() {
            return {
                showPassword: false,
                isDark: false,

                initLogin() {
                    this.isDark = document.documentElement.classList.contains('dark');

                    const halo = document.getElementById('kaafi-red-cursor-halo');
                    if (halo && window.matchMedia('(pointer: fine)').matches) {
                        window.addEventListener('pointermove', (e) => {
                            halo.style.opacity = '1';
                            halo.style.transform = `translate3d(${e.clientX}px, ${e.clientY}px, 0)`;
                            const interactive = e.target instanceof Element && e.target.closest('a, button, [role="button"], select, label, .cursor-pointer');
                            halo.classList.toggle('is-interactive', Boolean(interactive));
                        }, { passive: true });
                        document.addEventListener('mouseleave', () => {
                            halo.style.opacity = '0';
                        });
                    }
                },

                toggleTheme() {
                    this.isDark = !this.isDark;
                    if (this.isDark) {
                        document.documentElement.classList.add('dark');
                        try { localStorage.setItem('hospital_theme', 'dark'); } catch (_) {}
                    } else {
                        document.documentElement.classList.remove('dark');
                        try { localStorage.setItem('hospital_theme', 'light'); } catch (_) {}
                    }
                },

                fillAdmin() {
                    const emailEl = document.getElementById('email');
                    const passEl = document.getElementById('password');
                    if (emailEl) emailEl.value = 'muse@kaafihospitals.org';
                    if (passEl) passEl.value = '11111111';
                }
            };
        }
    </script>
</body>
</html>
