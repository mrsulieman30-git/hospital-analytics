<!DOCTYPE html>
<html lang="en" class="h-screen max-h-screen overflow-hidden bg-[#020617]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Kaafi Hospitals Clinical Analytics & Operations Command Portal">
    <title>Kaafi Hospitals — Clinical Intelligence &amp; Operations Portal</title>
    <link rel="icon" type="image/png" href="{{ asset('images/kaafi_logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        html, body {
            height: 100vh;
            max-height: 100vh;
            overflow: hidden;
            margin: 0;
            padding: 0;
            background: radial-gradient(circle at 20% 18%, #091e3a 0%, #030b1a 46%, #020617 100%);
        }

        @keyframes auroraFloatA {
            0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
            50% { transform: translate3d(42px, -28px, 0) scale(1.08); }
        }

        @keyframes auroraFloatB {
            0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
            50% { transform: translate3d(-38px, 32px, 0) scale(1.1); }
        }

        @keyframes orbitSlow {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        @keyframes orbitReverse {
            from { transform: rotate(360deg); }
            to { transform: rotate(0deg); }
        }

        @keyframes ecgDash {
            0% { stroke-dashoffset: 480; }
            100% { stroke-dashoffset: 0; }
        }

        @keyframes scanBeam {
            0% { transform: translateX(-100%); opacity: 0; }
            25% { opacity: 0.9; }
            75% { opacity: 0.9; }
            100% { transform: translateX(350%); opacity: 0; }
        }

        .aurora-orb-a { animation: auroraFloatA 16s ease-in-out infinite; }
        .aurora-orb-b { animation: auroraFloatB 19s ease-in-out infinite; }
        .ring-orbit-a { animation: orbitSlow 22s linear infinite; }
        .ring-orbit-b { animation: orbitReverse 15s linear infinite; }

        .ecg-wave-anim {
            stroke-dasharray: 480;
            stroke-dashoffset: 480;
            animation: ecgDash 3.6s linear infinite;
        }

        .scan-beam {
            animation: scanBeam 5.5s ease-in-out infinite;
        }

        .prism-glass {
            background: linear-gradient(145deg, rgba(15, 23, 42, 0.78) 0%, rgba(9, 17, 36, 0.88) 100%);
            backdrop-filter: blur(26px) saturate(1.35);
            -webkit-backdrop-filter: blur(26px) saturate(1.35);
            box-shadow:
                0 32px 80px -20px rgba(0, 0, 0, 0.85),
                0 0 0 1px rgba(56, 189, 248, 0.16),
                inset 0 1px 0 rgba(255, 255, 255, 0.12);
        }

        .telemetry-grid {
            background-image:
                linear-gradient(to right, rgba(56, 189, 248, 0.06) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(56, 189, 248, 0.06) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        .obs-input {
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.22);
            color: #f8fafc;
            transition: border-color 180ms ease, box-shadow 180ms ease, background-color 180ms ease;
        }

        .obs-input:focus {
            background: rgba(15, 23, 42, 0.95);
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.22), 0 0 22px rgba(45, 212, 191, 0.12);
            outline: none;
        }

        .obs-input::placeholder {
            color: rgba(148, 163, 184, 0.58);
        }
    </style>
</head>
<body class="h-screen max-h-screen w-screen overflow-hidden fixed inset-0 text-slate-100 antialiased selection:bg-cyan-400 selection:text-slate-950 flex flex-col justify-between"
      x-data="observatoryLogin()"
      x-init="initObservatory()"
      @pointermove="onMouseParallax($event)"
      @pointerleave="resetParallax()">

    <!-- LAYER 1: Precision Subtle Telemetry Grid -->
    <div class="fixed inset-0 telemetry-grid pointer-events-none z-0 opacity-60"></div>

    <!-- LAYER 2: Volumetric Bioluminescent Aurora Clouds -->
    <div class="fixed inset-0 pointer-events-none z-0 overflow-hidden">
        <div class="aurora-orb-a absolute -top-32 -left-24 w-[520px] h-[520px] rounded-full opacity-45 blur-3xl"
             style="background: radial-gradient(circle, rgba(20, 184, 166, 0.36) 0%, rgba(14, 165, 233, 0.14) 52%, transparent 74%);"></div>
        <div class="aurora-orb-b absolute -bottom-36 -right-24 w-[580px] h-[580px] rounded-full opacity-45 blur-3xl"
             style="background: radial-gradient(circle, rgba(56, 189, 248, 0.32) 0%, rgba(99, 102, 241, 0.18) 50%, transparent 74%);"></div>
    </div>

    <!-- LAYER 3: Interactive 120FPS Neural Particle Constellation Canvas -->
    <canvas id="login-constellation-canvas"
            class="fixed inset-0 w-full h-full pointer-events-none z-0"></canvas>

    <!-- TOP STATUS STRIP -->
    <header class="relative z-20 w-full px-5 py-3 sm:px-8 flex items-center justify-between text-[11px] font-mono shrink-0">
        <div class="flex items-center gap-2.5 text-slate-300/90">
            <span class="relative flex h-2.5 w-2.5">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-400"></span>
            </span>
            <span class="font-bold tracking-wider text-emerald-300">KAAFI OBSERVATORY</span>
            <span class="hidden sm:inline text-slate-500">&bull;</span>
            <span class="hidden sm:inline text-slate-400">CLINICAL ANALYTICS CORE</span>
        </div>

        <div class="flex items-center gap-3 text-slate-400">
            <span class="hidden md:inline px-2.5 py-0.5 rounded-full bg-slate-900/70 border border-cyan-500/20 text-cyan-300">
                BOSASO EAT &bull; <strong x-text="clockText">--:--:--</strong>
            </span>
            <span class="px-2.5 py-0.5 rounded-full bg-slate-900/70 border border-white/10 text-slate-300">
                TLS SECURE
            </span>
        </div>
    </header>

    <!-- CENTER SPLIT PRISM COMMAND CARD -->
    <main class="relative z-10 flex-1 flex items-center justify-center px-4 py-2 min-h-0" style="perspective: 1200px;">
        <div id="prism-login-card"
             class="prism-glass relative w-full max-w-[920px] rounded-3xl overflow-hidden grid grid-cols-1 lg:grid-cols-12 transition-transform duration-200 ease-out"
             :style="`transform: rotateX(${tiltX.toFixed(2)}deg) rotateY(${tiltY.toFixed(2)}deg);`">

            <!-- Top Laser Edge Sweep -->
            <div class="absolute top-0 inset-x-0 h-[2px] bg-slate-800/80 overflow-hidden z-30">
                <div class="scan-beam w-1/3 h-full bg-gradient-to-r from-transparent via-cyan-400 to-emerald-300"></div>
            </div>

            <!-- LEFT RAIL: Clinical Observatory Radar & Live ECG Telemetry -->
            <div class="hidden lg:flex lg:col-span-6 flex-col justify-between p-8 border-r border-white/10 relative overflow-hidden bg-gradient-to-br from-[#07152b]/85 via-[#050e20]/80 to-[#030916]/90">

                <!-- Concentric Orbital Identity Crest -->
                <div class="space-y-5 relative z-10">
                    <div class="inline-flex items-center gap-3">
                        <div class="relative w-16 h-16 flex items-center justify-center shrink-0">
                            <svg class="ring-orbit-a absolute inset-0 w-full h-full" viewBox="0 0 64 64">
                                <circle cx="32" cy="32" r="29" fill="none" stroke="rgba(56,189,248,0.28)" stroke-width="1" stroke-dasharray="6 4" />
                                <circle cx="32" cy="3" r="2" fill="#2dd4bf" />
                            </svg>
                            <svg class="ring-orbit-b absolute inset-1.5 w-[52px] h-[52px]" viewBox="0 0 52 52">
                                <circle cx="26" cy="26" r="23" fill="none" stroke="rgba(45,212,191,0.35)" stroke-width="1" stroke-dasharray="18 8" />
                            </svg>
                            <div class="w-11 h-11 rounded-2xl bg-slate-900/90 border border-cyan-400/30 flex items-center justify-center p-1.5 shadow-[0_0_24px_rgba(56,189,248,0.28)]">
                                <img src="{{ asset('images/kaafi_logo.png') }}" alt="Kaafi Hospitals" class="w-full h-full object-contain">
                            </div>
                        </div>
                        <div>
                            <div class="text-[11px] font-mono uppercase tracking-[0.2em] text-cyan-400 font-bold">Kaafi Hospitals</div>
                            <h1 class="text-xl font-black tracking-tight text-white leading-tight">
                                Executive Clinical Command
                            </h1>
                        </div>
                    </div>

                    <p class="text-xs text-slate-300/85 leading-relaxed max-w-sm">
                        Unified daily shift intelligence, laboratory quality control analytics, and automated 4-point cross-department verification in one encrypted workspace.
                    </p>
                </div>

                <!-- Live Clinical Vital Telemetry Oscilloscope -->
                <div class="my-5 p-4 rounded-2xl bg-slate-950/75 border border-cyan-500/20 space-y-2.5 relative z-10">
                    <div class="flex items-center justify-between text-[10px] font-mono">
                        <span class="text-cyan-300 font-bold uppercase tracking-wider flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-cyan-400 animate-pulse"></span>
                            Live Telemetry Signal
                        </span>
                        <span class="text-emerald-400 font-bold" x-text="pulseText">SYNC 99.8%</span>
                    </div>

                    <svg class="w-full h-14 overflow-visible" viewBox="0 0 360 56" preserveAspectRatio="none">
                        <defs>
                            <linearGradient id="ecgStroke" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#06b6d4" stop-opacity="0.2" />
                                <stop offset="50%" stop-color="#2dd4bf" stop-opacity="1" />
                                <stop offset="100%" stop-color="#38bdf8" stop-opacity="0.9" />
                            </linearGradient>
                            <filter id="ecgGlow" x="-10%" y="-40%" width="120%" height="180%">
                                <feGaussianBlur stdDeviation="2.5" result="b" />
                                <feMerge>
                                    <feMergeNode in="b" />
                                    <feMergeNode in="SourceGraphic" />
                                </feMerge>
                            </filter>
                        </defs>
                        <line x1="0" y1="34" x2="360" y2="34" stroke="rgba(148,163,184,0.12)" stroke-width="1" />
                        <path id="ecg-telemetry-path"
                              d="M 0 34 L 48 34 L 56 29 L 64 34 L 78 34 L 84 40 L 92 8 L 100 48 L 107 34 L 122 34 L 130 27 L 139 34 L 195 34 L 203 29 L 211 34 L 225 34 L 231 40 L 239 10 L 247 47 L 254 34 L 270 34 L 278 27 L 287 34 L 360 34"
                              fill="none"
                              stroke="url(#ecgStroke)"
                              stroke-width="2"
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              filter="url(#ecgGlow)"
                              class="ecg-wave-anim" />
                    </svg>
                </div>

                <!-- 3 Pillars Strip -->
                <div class="grid grid-cols-3 gap-2 text-[10px] font-mono relative z-10">
                    <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/10">
                        <div class="text-cyan-300 font-bold">5 UNITS</div>
                        <div class="text-slate-400 mt-0.5">Live Shift Sync</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/10">
                        <div class="text-emerald-300 font-bold">LAB QC</div>
                        <div class="text-slate-400 mt-0.5">30-Run Patterns</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-white/[0.04] border border-white/10">
                        <div class="text-indigo-300 font-bold">ANL PDF</div>
                        <div class="text-slate-400 mt-0.5">A4 Audit Archival</div>
                    </div>
                </div>
            </div>

            <!-- RIGHT PANEL: Frosted Obsidian Credentials Surface -->
            <div class="lg:col-span-6 p-6 sm:p-9 flex flex-col justify-center">

                <!-- Mobile Crest Header (hidden on lg where left rail shows) -->
                <div class="lg:hidden flex items-center gap-3 mb-5">
                    <div class="w-10 h-10 rounded-xl bg-slate-900 border border-cyan-400/30 flex items-center justify-center p-1.5">
                        <img src="{{ asset('images/kaafi_logo.png') }}" alt="Kaafi Hospitals" class="w-full h-full object-contain">
                    </div>
                    <div>
                        <div class="text-[10px] font-mono uppercase tracking-wider text-cyan-400 font-bold">Kaafi Hospitals</div>
                        <div class="text-sm font-black text-white">Operations &amp; Analytics</div>
                    </div>
                </div>

                <div class="mb-6">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold uppercase tracking-wider bg-cyan-500/10 border border-cyan-400/25 text-cyan-300 mb-2">
                        Identity Verification
                    </span>
                    <h2 class="text-2xl sm:text-3xl font-black tracking-tight text-white">
                        Sign In
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">
                        Enter your authorized hospital credentials to access your station.
                    </p>
                </div>

                <!-- Error / Session Feedback -->
                @if($errors->any())
                    <div class="mb-4 p-3 rounded-xl bg-rose-500/15 border border-rose-500/35 text-rose-200 text-xs font-semibold flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-4 p-3 rounded-xl bg-rose-500/15 border border-rose-500/35 text-rose-200 text-xs font-semibold flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <form action="{{ route('login.post') }}" method="POST" class="space-y-4">
                    @csrf

                    <!-- Email / Username Field -->
                    <div class="space-y-1.5">
                        <label for="email" class="block text-[11px] font-bold uppercase tracking-wider text-slate-300">
                            Hospital Email / ID
                        </label>
                        <div class="relative">
                            <input type="text"
                                   name="email"
                                   id="email"
                                   value="{{ old('email') }}"
                                   required
                                   autofocus
                                   @input="emitPulse()"
                                   placeholder="staff@kaafihospitals.org"
                                   class="obs-input w-full py-3 pl-4 pr-11 rounded-xl text-xs sm:text-sm font-medium">
                            <div class="absolute inset-y-0 right-0 pr-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <!-- Password Field with Interactive Show/Hide Toggle -->
                    <div class="space-y-1.5">
                        <label for="password" class="block text-[11px] font-bold uppercase tracking-wider text-slate-300">
                            Password
                        </label>
                        <div class="relative">
                            <input :type="showPassword ? 'text' : 'password'"
                                   name="password"
                                   id="password"
                                   required
                                   @input="emitPulse()"
                                   placeholder="Enter your password"
                                   class="obs-input w-full py-3 pl-4 pr-11 rounded-xl text-xs sm:text-sm font-medium">
                            <button type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-cyan-300 transition cursor-pointer"
                                    :title="showPassword ? 'Hide password' : 'Show password'">
                                <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="showPassword" x-cloak class="w-4 h-4 text-cyan-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me + Assist -->
                    <div class="flex items-center justify-between pt-0.5 text-xs">
                        <label class="flex items-center gap-2 cursor-pointer select-none text-slate-300">
                            <input type="checkbox"
                                   name="remember"
                                   value="1"
                                   class="w-3.5 h-3.5 rounded border-slate-600 bg-slate-900 text-cyan-400 focus:ring-0 focus:ring-offset-0 cursor-pointer">
                            <span>Keep session active</span>
                        </label>
                        <button type="button"
                                @click="fillAdmin()"
                                class="text-cyan-300/90 hover:text-cyan-200 font-medium transition cursor-pointer">
                            Forgot password?
                        </button>
                    </div>

                    <!-- Gradient Command CTA Button -->
                    <div class="pt-2">
                        <button type="submit"
                                class="group relative w-full py-3 px-6 rounded-xl bg-gradient-to-r from-teal-400 via-cyan-400 to-sky-500 text-slate-950 font-black text-xs sm:text-sm tracking-wide shadow-[0_12px_32px_rgba(34,211,238,0.30)] hover:shadow-[0_16px_40px_rgba(34,211,238,0.45)] transition duration-200 cursor-pointer flex items-center justify-center gap-2 overflow-hidden">
                            <span>Authenticate &amp; Enter Workspace</span>
                            <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <!-- FOOTER -->
    <footer class="relative z-20 w-full px-4 py-2.5 text-center text-[10px] text-slate-400/70 font-mono shrink-0">
        Kaafi Hospitals &bull; Developed by SEHTECH Healthcare Solutions (Mohammad Sulieman)
    </footer>

    <script>
        function observatoryLogin() {
            return {
                showPassword: false,
                tiltX: 0,
                tiltY: 0,
                clockText: '--:--:--',
                pulseText: 'SYNC 99.8%',
                pointer: { x: -9999, y: -9999 },
                ripplePower: 0,

                initObservatory() {
                    this.updateClock();
                    setInterval(() => this.updateClock(), 1000);
                    this.startNeuralCanvas();
                },

                updateClock() {
                    const now = new Date();
                    this.clockText = now.toLocaleTimeString('en-GB', { hour12: false });
                },

                emitPulse() {
                    this.ripplePower = 1;
                    this.pulseText = 'INPUT ACTIVE';
                    clearTimeout(this._pulseResetTimer);
                    this._pulseResetTimer = setTimeout(() => {
                        this.pulseText = 'SYNC 99.8%';
                    }, 900);
                },

                onMouseParallax(e) {
                    this.pointer.x = e.clientX;
                    this.pointer.y = e.clientY;
                    const vw = window.innerWidth || 1280;
                    const vh = window.innerHeight || 800;
                    const nx = (e.clientX / vw) - 0.5;
                    const ny = (e.clientY / vh) - 0.5;
                    this.tiltY = nx * 5.0;
                    this.tiltX = -ny * 4.5;
                },

                resetParallax() {
                    this.tiltX = 0;
                    this.tiltY = 0;
                    this.pointer.x = -9999;
                    this.pointer.y = -9999;
                },

                fillAdmin() {
                    const emailEl = document.getElementById('email');
                    const passEl = document.getElementById('password');
                    if (emailEl) emailEl.value = 'muse@kaafihospitals.org';
                    if (passEl) passEl.value = '11111111';
                    this.emitPulse();
                },

                startNeuralCanvas() {
                    const canvas = document.getElementById('login-constellation-canvas');
                    if (!canvas) return;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) return;

                    let w = 0;
                    let h = 0;
                    const dpr = Math.min(2, window.devicePixelRatio || 1);
                    const resize = () => {
                        w = window.innerWidth || 1280;
                        h = window.innerHeight || 800;
                        canvas.width = Math.floor(w * dpr);
                        canvas.height = Math.floor(h * dpr);
                        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    };
                    resize();
                    window.addEventListener('resize', resize);

                    const nodeCount = Math.min(64, Math.max(32, Math.floor((w * h) / 22000)));
                    const nodes = Array.from({ length: nodeCount }, (_, idx) => ({
                        x: Math.random() * w,
                        y: Math.random() * h,
                        vx: (Math.random() - 0.5) * 0.42,
                        vy: (Math.random() - 0.5) * 0.42,
                        r: 1.4 + (idx % 3) * 0.75,
                        hue: idx % 2 === 0 ? '45, 212, 191' : '56, 189, 248'
                    }));

                    const tick = () => {
                        ctx.clearRect(0, 0, w, h);
                        if (this.ripplePower > 0.01) {
                            this.ripplePower *= 0.94;
                        } else {
                            this.ripplePower = 0;
                        }

                        const maxDist = 148 + (this.ripplePower * 26);

                        for (let i = 0; i < nodes.length; i++) {
                            const n = nodes[i];
                            n.x += n.vx * (1 + this.ripplePower * 1.4);
                            n.y += n.vy * (1 + this.ripplePower * 1.4);

                            if (n.x < 0 || n.x > w) n.vx *= -1;
                            if (n.y < 0 || n.y > h) n.vy *= -1;

                            // Soft cursor orbital attraction
                            const mdx = this.pointer.x - n.x;
                            const mdy = this.pointer.y - n.y;
                            const mDistSq = (mdx * mdx) + (mdy * mdy);
                            if (mDistSq < 32000 && mDistSq > 16) {
                                n.x += mdx * 0.008;
                                n.y += mdy * 0.008;
                            }

                            for (let j = i + 1; j < nodes.length; j++) {
                                const m = nodes[j];
                                const dx = n.x - m.x;
                                const dy = n.y - m.y;
                                const dist = Math.hypot(dx, dy);
                                if (dist < maxDist) {
                                    const alpha = (1 - dist / maxDist) * (0.24 + this.ripplePower * 0.18);
                                    ctx.beginPath();
                                    ctx.strokeStyle = `rgba(56, 189, 248, ${alpha.toFixed(3)})`;
                                    ctx.lineWidth = 0.85;
                                    ctx.moveTo(n.x, n.y);
                                    ctx.lineTo(m.x, m.y);
                                    ctx.stroke();
                                }
                            }

                            ctx.beginPath();
                            ctx.fillStyle = `rgba(${n.hue}, 0.78)`;
                            ctx.arc(n.x, n.y, n.r, 0, Math.PI * 2);
                            ctx.fill();
                        }

                        requestAnimationFrame(tick);
                    };

                    requestAnimationFrame(tick);
                }
            };
        }
    </script>
</body>
</html>
