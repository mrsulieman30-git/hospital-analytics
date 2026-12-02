<!DOCTYPE html>
<html lang="en" class="h-screen max-h-screen overflow-hidden bg-[#030d22]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="description" content="Kaafi Hospitals Specialized Clinical Analytics & Operations Intelligence Portal">
    <title>Kaafi Hospitals — Clinical Analytics &amp; Operations Portal</title>
    <link rel="icon" type="image/png" href="{{ asset('images/kaafi_logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        html, body {
            height: 100vh;
            max-height: 100vh;
            overflow: hidden;
            margin: 0;
            padding: 0;
            touch-action: pan-x pan-y;
        }

        /* Ambient Brick Wall Base & Lighting */
        .brick-wall-dark {
            background-image: url('{{ asset('images/dark_brick_wall_hd.jpg') }}');
            background-size: cover;
            background-position: center top;
            background-repeat: no-repeat;
        }

        .brick-wall-lit {
            background-image: url('{{ asset('images/lit_brick_wall_hd.jpg') }}');
            background-size: cover;
            background-position: center top;
            background-repeat: no-repeat;
        }

        /* Glassmorphic Frosted Login Card */
        .glass-login-card {
            background: rgba(18, 28, 54, 0.45);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.18);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.65), 0 0 40px rgba(255, 220, 130, 0.12);
        }

        .glass-login-card.card-dimmed {
            background: rgba(8, 14, 28, 0.65);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.85);
        }

        /* Pill Input Fields matching reference image */
        .pill-input {
            background: rgba(255, 255, 255, 0.09);
            border: 1px solid rgba(255, 255, 255, 0.22);
            color: #ffffff;
            transition: all 0.2s ease;
        }

        .pill-input:focus {
            background: rgba(255, 255, 255, 0.15);
            border-color: rgba(255, 255, 255, 0.60);
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.15);
            outline: none;
        }

        .pill-input::placeholder {
            color: rgba(255, 255, 255, 0.55);
        }

        /* Crisp Draggable Lamp & Cord Cursors */
        .lamp-mover {
            cursor: grab;
            touch-action: none;
            user-select: none;
            will-change: transform;
        }
        .lamp-mover:active, .lamp-mover.is-moving-lamp {
            cursor: grabbing;
        }

        .cord-grabber {
            cursor: grab;
            touch-action: none;
            user-select: none;
        }

        .cord-grabber:active, .cord-grabber.is-dragging {
            cursor: grabbing;
        }

        @keyframes cordHintPulse {
            0%, 100% { opacity: 0.85; transform: translateY(0); }
            50% { opacity: 1; transform: translateY(3px); }
        }

        .cord-hint-anim {
            animation: cordHintPulse 2.2s infinite ease-in-out;
        }
    </style>
</head>
<body class="h-screen max-h-screen w-screen overflow-hidden fixed inset-0 bg-[#030d22] text-slate-100 antialiased selection:bg-amber-400 selection:text-slate-950 flex flex-col justify-between"
      x-data="lampScene()"
      x-init="initScene()">

    <!-- LAYER 1: Dark Navy Brick Wall Base (Always underneath) -->
    <div class="fixed inset-0 brick-wall-dark z-0 pointer-events-none"></div>

    <!-- LAYER 2: Lit Brick Wall with Warm Downward Spotlight Cone (Follows beamIntensity smoothly) -->
    <div class="fixed inset-0 brick-wall-lit z-0 pointer-events-none will-change-[opacity]"
         :style="'opacity: ' + beamIntensity.toFixed(3)"></div>

    <!-- LAYER 3: Dynamic 4K Radial Ambient Bloom tracking the movable Lamp position -->
    <div class="fixed inset-0 z-0 pointer-events-none overflow-hidden will-change-[opacity]"
         :style="'opacity: ' + (beamIntensity * 0.92).toFixed(3)">
        <div class="absolute w-[620px] h-[540px] rounded-full blur-3xl -translate-x-1/2"
             :style="`left: ${lampX + 120}px; top: ${lampY + 40}px; background: radial-gradient(circle, rgba(254, 240, 138, 0.30) 0%, rgba(245, 158, 11, 0.12) 45%, transparent 72%);`"></div>
    </div>

    <!-- TOP BAR: Minimalist Status & Reposition Reset -->
    <header class="relative z-20 w-full px-5 py-2.5 sm:px-8 flex items-center justify-end gap-2 shrink-0">
        <button type="button"
                x-show="lampMoved"
                x-cloak
                @click="resetLampPosition()"
                class="px-2.5 py-1 rounded-full text-[11px] font-mono backdrop-blur-md border border-white/15 bg-slate-900/55 text-slate-200 hover:bg-slate-800/80 transition cursor-pointer">
            Center Switch
        </button>
        <button type="button" 
                @click="triggerPull()"
                class="px-3 py-1 rounded-full text-xs font-mono backdrop-blur-md border transition-all duration-300 flex items-center gap-1.5 cursor-pointer"
                :class="lightOn ? 'bg-amber-400/15 border-amber-400/40 text-amber-200 hover:bg-amber-400/25' : 'bg-slate-800/60 border-slate-700 text-slate-400 hover:bg-slate-700/60'">
            <span class="w-2 h-2 rounded-full transition-colors duration-300"
                  :class="lightOn ? 'bg-amber-400 shadow-[0_0_10px_#fbbf24]' : 'bg-slate-500'"></span>
            <span x-text="lightOn ? 'Light ON' : 'Light OFF'"></span>
        </button>
    </header>

    <!-- ======================================================== -->
    <!-- MOVABLE 4K ARCHITECTURAL SCONCE + INTERACTIVE PULL SWITCH -->
    <!-- Can be dragged anywhere on the screen                    -->
    <!-- ======================================================== -->
    <div id="movable-lamp-rig"
         class="fixed top-0 left-0 z-40 pointer-events-none select-none will-change-transform"
         :style="`transform: translate3d(${lampX}px, ${lampY}px, 0);`">
        <div class="relative w-[240px] h-[220px]">

            <!-- Subtle Drag Anchor Pill on hover/move -->
            <div @pointerdown="onLampPointerDown($event)"
                 @dblclick="resetLampPosition()"
                 :class="{ 'is-moving-lamp': isMovingLamp }"
                 class="lamp-mover pointer-events-auto absolute left-[44px] top-0 w-[152px] h-[68px]"
                 title="Drag light fixture anywhere on screen (Double-click to center)">
            </div>

            <!-- Unified High-Precision 4K Vector SVG Architectural Sconce, Light Cone & Beaded Pull-Chain -->
            <svg id="rope-svg"
                 class="w-full h-full overflow-visible pointer-events-none"
                 viewBox="0 0 240 220"
                 shape-rendering="geometricPrecision">
                <defs>
                    <!-- Anodized Titanium Brushed Sconce Body -->
                    <linearGradient id="sconceBodyGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#33486e" />
                        <stop offset="35%" stop-color="#15233f" />
                        <stop offset="78%" stop-color="#091326" />
                        <stop offset="100%" stop-color="#1e3154" />
                    </linearGradient>

                    <linearGradient id="sconceMountGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#0f172a" />
                        <stop offset="50%" stop-color="#334155" />
                        <stop offset="100%" stop-color="#0f172a" />
                    </linearGradient>

                    <linearGradient id="sconceSpecularRim" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="rgba(148,163,184,0)" />
                        <stop offset="30%" stop-color="rgba(186,230,253,0.45)" />
                        <stop offset="70%" stop-color="rgba(186,230,253,0.45)" />
                        <stop offset="100%" stop-color="rgba(148,163,184,0)" />
                    </linearGradient>

                    <!-- Crystal Lens Warm Filament Glow -->
                    <linearGradient id="diffuserOnGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#f59e0b" />
                        <stop offset="22%" stop-color="#fef08a" />
                        <stop offset="50%" stop-color="#ffffff" />
                        <stop offset="78%" stop-color="#fef08a" />
                        <stop offset="100%" stop-color="#f59e0b" />
                    </linearGradient>

                    <!-- Volumetric Light Cone Falloff -->
                    <linearGradient id="coneRayGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#fef3c7" stop-opacity="0.58" />
                        <stop offset="38%" stop-color="#fde68a" stop-opacity="0.18" />
                        <stop offset="100%" stop-color="#f59e0b" stop-opacity="0" />
                    </linearGradient>

                    <!-- Solid 4K Brass Chain & Acorn Gradient -->
                    <linearGradient id="brassGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#fef9c3" />
                        <stop offset="32%" stop-color="#facc15" />
                        <stop offset="68%" stop-color="#b45309" />
                        <stop offset="100%" stop-color="#451a03" />
                    </linearGradient>

                    <radialGradient id="knobGradient" cx="35%" cy="28%" r="72%">
                        <stop offset="0%" stop-color="#ffffff" />
                        <stop offset="22%" stop-color="#fef08a" />
                        <stop offset="58%" stop-color="#d97706" />
                        <stop offset="100%" stop-color="#78350f" />
                    </radialGradient>

                    <radialGradient id="beadSpec" cx="32%" cy="28%" r="70%">
                        <stop offset="0%" stop-color="#ffffff" />
                        <stop offset="35%" stop-color="#fde047" />
                        <stop offset="100%" stop-color="#92400e" />
                    </radialGradient>

                    <filter id="lensHalo" x="-60%" y="-60%" width="220%" height="260%">
                        <feGaussianBlur stdDeviation="8" result="blur"/>
                        <feMerge>
                            <feMergeNode in="blur"/>
                            <feMergeNode in="SourceGraphic"/>
                        </feMerge>
                    </filter>

                    <filter id="knobGlow" x="-60%" y="-60%" width="220%" height="220%">
                        <feDropShadow dx="0" dy="3" stdDeviation="3.5" flood-color="#f59e0b" flood-opacity="0.55"/>
                    </filter>
                </defs>

                <!-- Volumetric Downward Optical Cone -->
                <polygon points="62,56 178,56 268,280 -28,280"
                         fill="url(#coneRayGrad)"
                         :style="'opacity: ' + (beamIntensity * 0.72).toFixed(3)" />

                <!-- Precision Mounting Plate + Hex Rivets -->
                <rect x="86" y="4" width="68" height="7" rx="3" fill="url(#sconceMountGrad)" stroke="#475569" stroke-width="0.6" />
                <circle cx="95" cy="7.5" r="1.3" fill="#94a3b8" />
                <circle cx="145" cy="7.5" r="1.3" fill="#94a3b8" />

                <!-- Main Architectural Trapezoidal Shade Body -->
                <path d="M 74 11 L 166 11 L 182 50 C 183 53 180 56 176 56 L 64 56 C 60 56 57 53 58 50 Z"
                      fill="url(#sconceBodyGrad)"
                      stroke="rgba(148,163,184,0.32)"
                      stroke-width="0.9" />

                <!-- Micro Top Chamfer Highlight -->
                <line x1="76" y1="12.2" x2="164" y2="12.2" stroke="url(#sconceSpecularRim)" stroke-width="1.2" />
                <!-- Grip Texture Dots Indicator (shows fixture is movable) -->
                <circle cx="114" cy="31" r="1.1" fill="rgba(148,163,184,0.45)" />
                <circle cx="120" cy="31" r="1.1" fill="rgba(148,163,184,0.45)" />
                <circle cx="126" cy="31" r="1.1" fill="rgba(148,163,184,0.45)" />

                <!-- Brass Switch Collar Under Right Edge of Sconce -->
                <rect x="163" y="55" width="10" height="5" rx="1.5" fill="url(#brassGradient)" stroke="#451a03" stroke-width="0.5" />

                <!-- Frosted Quartz Diffuser Lens -->
                <rect x="64" y="49" width="112" height="7" rx="3"
                      fill="#09111f" stroke="#1e293b" stroke-width="0.6" />
                <rect x="65" y="49.5" width="110" height="6" rx="2.5"
                      fill="url(#diffuserOnGrad)"
                      filter="url(#lensHalo)"
                      :style="'opacity: ' + beamIntensity.toFixed(3)" />

                <!-- Pull Tension Arc Halo near Socket -->
                <path id="rope-path"
                      d="M 168 60 C 168 95, 168 125, 168 162"
                      stroke="url(#brassGradient)"
                      stroke-width="2.1"
                      stroke-linecap="round"
                      fill="none" />

                <!-- Micro Metallic Chain Beads along Curve -->
                <g id="rope-beads"></g>

                <!-- 4K Weighted Knurled Brass Acorn Pendulum Handle -->
                <g id="rope-handle-group"
                   transform="translate(168, 162)"
                   class="cord-grabber pointer-events-auto"
                   @pointerdown="onCordPointerDown($event)">

                    <!-- Wide Effortless Touch Target -->
                    <circle cx="0" cy="12" r="26" fill="transparent" />

                    <!-- Top Swivel Clevis Ring -->
                    <circle cx="0" cy="0" r="3" fill="url(#beadSpec)" stroke="#78350f" stroke-width="0.5" />

                    <!-- Knurled Brass Collar -->
                    <rect x="-4.2" y="3" width="8.4" height="3.2" rx="1.2" fill="url(#brassGradient)" stroke="#78350f" stroke-width="0.5" />

                    <!-- Precision Lathe-Turned Acorn Pendant -->
                    <path d="M -5.8 6.5 L 5.8 6.5 C 6.6 14 5.2 21.5 0 25.5 C -5.2 21.5 -6.6 14 -5.8 6.5 Z"
                          fill="url(#knobGradient)"
                          stroke="#78350f"
                          stroke-width="0.7"
                          filter="url(#knobGlow)" />

                    <!-- Crisp Studio Specular Strip -->
                    <path d="M -2.2 8 L -1.2 8 C -1.5 14 -1 19.5 0.2 22.5"
                          stroke="rgba(255,255,255,0.78)"
                          stroke-width="1"
                          stroke-linecap="round"
                          fill="none" />

                    <!-- Finial Bead -->
                    <circle cx="0" cy="27" r="2.2" fill="url(#beadSpec)" stroke="#78350f" stroke-width="0.4" />
                </g>
            </svg>

            <!-- Interactive Onboarding Tooltip -->
            <div x-show="showHint"
                 x-transition.opacity.duration.350ms
                 class="absolute left-[184px] top-[146px] bg-slate-900/90 border border-amber-400/40 text-amber-200 text-[10px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap shadow-xl pointer-events-none cord-hint-anim flex items-center gap-1 backdrop-blur-md">
                <span>Pull cord &bull; Drag fixture</span>
            </div>
        </div>
    </div>

    <!-- MAIN SCENE: Auto-Adjustable & Non-Scrollable Centered View -->
    <main class="relative z-10 flex-1 flex flex-col items-center justify-center px-4 pt-12 pb-2 min-h-0">

        <!-- ======================================================== -->
        <!-- FLOATING GLASSMORPHISM LOGIN CARD                        -->
        <!-- Auto-adjustable to screen size, fits within 100vh        -->
        <!-- ======================================================== -->
        <div class="w-full max-w-[360px] sm:max-w-[385px] transition-all duration-500 ease-out shrink-0">
            <div class="glass-login-card rounded-2xl sm:rounded-3xl p-5 sm:p-7 text-white transition-all duration-500"
                 :class="{ 'card-dimmed': !lightOn }">

                <!-- Header: Clean Crest & Bold "Login" title -->
                <div class="text-center mb-4 sm:mb-5">
                    <div class="inline-flex items-center justify-center mb-1.5">
                        <img src="{{ asset('images/kaafi_logo.png') }}" 
                             alt="Kaafi Hospitals" 
                             class="h-8 sm:h-9 w-auto object-contain drop-shadow-[0_2px_10px_rgba(255,255,255,0.2)]">
                    </div>
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                        Login
                    </h2>
                    <p class="text-[11px] text-slate-300/80 mt-0.5 font-medium">
                        Kaafi Hospitals Operations &amp; Analytics Portal
                    </p>
                </div>

                <!-- Error Messages Box -->
                @if($errors->any())
                    <div class="mb-4 p-2.5 rounded-xl bg-rose-500/20 border border-rose-500/40 text-rose-200 text-xs font-semibold flex items-center gap-2 backdrop-blur-md">
                        <svg class="w-4 h-4 shrink-0 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-4 p-2.5 rounded-xl bg-rose-500/20 border border-rose-500/40 text-rose-200 text-xs font-semibold flex items-center gap-2 backdrop-blur-md">
                        <svg class="w-4 h-4 shrink-0 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <!-- Credentials Form (Registration removed completely) -->
                <form action="{{ route('login.post') }}" method="POST" class="space-y-3 sm:space-y-3.5">
                    @csrf

                    <!-- Username / Email Input Pill with User Icon on Right -->
                    <div class="relative">
                        <input type="text" 
                               name="email" 
                               id="email" 
                               value="{{ old('email') }}" 
                               required 
                               autofocus
                               placeholder="Username"
                               class="pill-input w-full py-2.5 sm:py-3 pl-5 pr-11 rounded-full text-xs sm:text-sm font-medium">
                        
                        <!-- User Silhouette Icon on Right -->
                        <div class="absolute inset-y-0 right-0 pr-3.5 flex items-center pointer-events-none text-slate-300/80">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Password Input Pill with Lock Icon on Right -->
                    <div class="relative">
                        <input type="password" 
                               name="password" 
                               id="password" 
                               required 
                               placeholder="Password"
                               class="pill-input w-full py-2.5 sm:py-3 pl-5 pr-11 rounded-full text-xs sm:text-sm font-medium">
                        
                        <!-- Lock Icon on Right -->
                        <div class="absolute inset-y-0 right-0 pr-3.5 flex items-center pointer-events-none text-slate-300/80">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Options Row: Remember Me (Left) & Forgot Password / Admin Assist (Right) -->
                    <div class="flex items-center justify-between px-1.5 pt-0.5">
                        <label class="flex items-center gap-1.5 cursor-pointer select-none text-[11px] sm:text-xs text-slate-200">
                            <input type="checkbox" 
                                   name="remember" 
                                   value="1" 
                                   class="w-3.5 h-3.5 rounded border-white/30 bg-white/10 text-amber-500 focus:ring-0 focus:ring-offset-0 cursor-pointer">
                            <span>Remember me</span>
                        </label>
                        <a href="javascript:void(0)" 
                           @click="fillAdmin()"
                           class="text-[11px] sm:text-xs text-slate-300 hover:text-white transition font-medium">
                            Forgot password?
                        </a>
                    </div>

                    <!-- Pure White Solid Pill Submit Button -->
                    <div class="pt-1">
                        <button type="submit" 
                                class="w-full py-2.5 sm:py-3 px-6 rounded-full bg-white text-slate-950 font-bold text-xs sm:text-sm tracking-wide hover:bg-slate-100 active:scale-[0.99] transition shadow-[0_10px_25px_rgba(0,0,0,0.35)] cursor-pointer flex items-center justify-center">
                            Login
                        </button>
                    </div>
                </form>
            </div>

            <!-- Author & Hospital Credit Caption -->
            <p class="text-center text-[10px] sm:text-[11px] text-slate-400/75 mt-2.5 font-medium tracking-wide">
                Kaafi Hospitals &bull; Designed &amp; Developed by SEHTECH Healthcare Solutions (Mohammad Sulieman)
            </p>
        </div>
    </main>

    <!-- FOOTER: Security Status (Compact, non-scrollable) -->
    <footer class="relative z-20 w-full px-4 py-2 text-center text-[10px] text-slate-400/50 font-mono shrink-0">
        &copy; {{ date('Y') }} Kaafi Hospitals. Protected Healthcare System. Authorized Personnel Only.
    </footer>

    <!-- ================================================================== -->
    <!-- 4K MOVABLE LAMP + DT-NORMALIZED SPRING CORD PHYSICS ENGINE         -->
    <!-- ================================================================== -->
    <script>
        function lampScene() {
            return {
                lightOn: true,
                beamIntensity: 1,
                showHint: true,

                // Movable viewport coordinates for the whole lamp + switch assembly
                lampX: 0,
                lampY: 28,
                lampMoved: false,
                isMovingLamp: false,
                lampDragOffsetX: 0,
                lampDragOffsetY: 0,

                // Rope anchor and rest coordinates inside viewBox (0 0 240 220)
                anchorX: 168,
                anchorY: 60,
                restX: 168,
                restY: 162,

                // Current handle position & velocities
                hx: 168,
                hy: 162,
                vx: 0,
                vy: 0,

                // Interaction tracking
                isDragging: false,
                dragStartTime: 0,
                svgRect: null,
                lastTick: 0,

                initScene() {
                    this.resetLampPosition(false);
                    this.hx = this.restX;
                    this.hy = this.restY;
                    this.beamIntensity = this.lightOn ? 1 : 0;
                    this.lastTick = performance.now();
                    this.updateRopeGraphics();

                    requestAnimationFrame((t) => this.physicsLoop(t));

                    window.addEventListener('pointermove', (e) => {
                        this.onLampPointerMove(e);
                        this.onCordPointerMove(e);
                    });
                    window.addEventListener('pointerup', (e) => {
                        this.onLampPointerUp(e);
                        this.onCordPointerUp(e);
                    });
                    window.addEventListener('pointercancel', (e) => {
                        this.onLampPointerUp(e);
                        this.onCordPointerUp(e);
                    });
                    window.addEventListener('resize', () => {
                        if (!this.lampMoved) {
                            this.resetLampPosition(false);
                        } else {
                            this.clampLampToViewport();
                        }
                    });
                },

                resetLampPosition(markReset = true) {
                    const vw = window.innerWidth || 1280;
                    const vh = window.innerHeight || 800;
                    this.lampX = Math.max(8, Math.round((vw - 240) / 2));
                    this.lampY = Math.max(12, Math.min(48, Math.round(vh * 0.045)));
                    if (markReset) {
                        this.lampMoved = false;
                    }
                },

                clampLampToViewport() {
                    const vw = window.innerWidth || 1280;
                    const vh = window.innerHeight || 800;
                    this.lampX = Math.max(-40, Math.min(vw - 200, this.lampX));
                    this.lampY = Math.max(4, Math.min(vh - 140, this.lampY));
                },

                // Dragging the whole lamp fixture anywhere on screen
                onLampPointerDown(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.isMovingLamp = true;
                    this.showHint = false;
                    this.lampDragOffsetX = e.clientX - this.lampX;
                    this.lampDragOffsetY = e.clientY - this.lampY;
                },

                onLampPointerMove(e) {
                    if (!this.isMovingLamp) return;
                    const prevX = this.lampX;
                    this.lampX = e.clientX - this.lampDragOffsetX;
                    this.lampY = e.clientY - this.lampDragOffsetY;
                    this.clampLampToViewport();
                    this.lampMoved = true;
                    // Subtle inertia impulse on hanging brass chain when sliding fixture
                    this.vx += (prevX - this.lampX) * 0.35;
                },

                onLampPointerUp() {
                    this.isMovingLamp = false;
                },

                // Frame-rate independent damped harmonic spring physics + smooth optical lerp
                physicsLoop(now) {
                    const dt = Math.min(0.032, Math.max(0.004, (now - this.lastTick) / 1000));
                    this.lastTick = now;

                    // Smooth beam intensity (reacts live as you pull + glides smoothly after toggle)
                    const pullRatio = this.isDragging ? Math.max(0, Math.min(1, (this.hy - this.restY) / 48)) : 0;
                    const targetBeam = this.lightOn ? 1 : (this.isDragging ? pullRatio * 0.35 : 0);
                    this.beamIntensity += (targetBeam - this.beamIntensity) * Math.min(1, dt * 14);

                    if (!this.isDragging) {
                        const stiffness = 175;
                        const damping = 9.5;
                        const ax = (this.restX - this.hx) * stiffness - this.vx * damping;
                        const ay = (this.restY - this.hy) * stiffness - this.vy * damping;

                        this.vx += ax * dt;
                        this.vy += ay * dt;

                        this.hx += this.vx * dt * 60 / 60;
                        this.hy += this.vy * dt * 60 / 60;

                        if (Math.abs(this.hx - this.restX) < 0.05 && Math.abs(this.hy - this.restY) < 0.05 &&
                            Math.abs(this.vx) < 0.25 && Math.abs(this.vy) < 0.25) {
                            this.hx = this.restX;
                            this.hy = this.restY;
                            this.vx = 0;
                            this.vy = 0;
                        }
                    }

                    this.updateRopeGraphics();
                    requestAnimationFrame((t) => this.physicsLoop(t));
                },

                updateRopeGraphics() {
                    const path = document.getElementById('rope-path');
                    const handle = document.getElementById('rope-handle-group');
                    const beadsEl = document.getElementById('rope-beads');
                    if (!path || !handle) return;

                    const dx = this.hx - this.anchorX;
                    const dy = this.hy - this.anchorY;

                    const cp1x = this.anchorX + dx * 0.22;
                    const cp1y = this.anchorY + dy * 0.42;
                    const cp2x = this.hx - dx * 0.18;
                    const cp2y = this.hy - dy * 0.22;

                    path.setAttribute('d', `M ${this.anchorX} ${this.anchorY} C ${cp1x} ${cp1y}, ${cp2x} ${cp2y}, ${this.hx} ${this.hy}`);

                    // Natural pendulum tilt angle proportional to horizontal offset/swing
                    const tiltDeg = Math.max(-24, Math.min(24, -dx * 0.38));
                    handle.setAttribute('transform', `translate(${this.hx}, ${this.hy}) rotate(${tiltDeg.toFixed(2)})`);

                    // Distribute 4K micro-beads evenly along the cubic spline
                    if (beadsEl) {
                        const beadCount = 13;
                        let html = '';
                        for (let i = 1; i < beadCount; i++) {
                            const t = i / beadCount;
                            const u = 1 - t;
                            const bx = (u * u * u * this.anchorX)
                                + (3 * u * u * t * cp1x)
                                + (3 * u * t * t * cp2x)
                                + (t * t * t * this.hx);
                            const by = (u * u * u * this.anchorY)
                                + (3 * u * u * t * cp1y)
                                + (3 * u * t * t * cp2y)
                                + (t * t * t * this.hy);
                            html += `<circle cx="${bx.toFixed(1)}" cy="${by.toFixed(1)}" r="2.1" fill="url(#beadSpec)" stroke="#78350f" stroke-width="0.35" />`;
                        }
                        beadsEl.innerHTML = html;
                    }
                },

                onCordPointerDown(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    this.isDragging = true;
                    this.dragStartTime = Date.now();
                    this.showHint = false;

                    const svg = document.getElementById('rope-svg');
                    if (svg) {
                        this.svgRect = svg.getBoundingClientRect();
                    }

                    const handle = document.getElementById('rope-handle-group');
                    if (handle) {
                        handle.classList.add('is-dragging');
                    }
                },

                onCordPointerMove(e) {
                    if (!this.isDragging || !this.svgRect) return;

                    const scaleX = 240 / this.svgRect.width;
                    const scaleY = 220 / this.svgRect.height;

                    const mouseSvgX = (e.clientX - this.svgRect.left) * scaleX;
                    const mouseSvgY = (e.clientY - this.svgRect.top) * scaleY;

                    this.hx = Math.max(96, Math.min(235, mouseSvgX));

                    if (mouseSvgY < this.restY - 22) {
                        this.hy = this.restY - 22;
                    } else if (mouseSvgY > this.restY) {
                        const stretch = mouseSvgY - this.restY;
                        this.hy = this.restY + Math.min(72, stretch * 0.85);
                    } else {
                        this.hy = mouseSvgY;
                    }

                    this.vx = 0;
                    this.vy = 0;
                },

                onCordPointerUp() {
                    if (!this.isDragging) return;
                    this.isDragging = false;

                    const handle = document.getElementById('rope-handle-group');
                    if (handle) {
                        handle.classList.remove('is-dragging');
                    }

                    const pullDistance = this.hy - this.restY;
                    const duration = Date.now() - this.dragStartTime;

                    if (pullDistance > 16 || duration < 240) {
                        this.toggleLight();
                        this.vy = -Math.max(420, pullDistance * 16);
                    } else {
                        this.vy = -pullDistance * 10;
                    }
                },

                triggerPull() {
                    this.showHint = false;
                    this.hy = this.restY + 34;
                    this.vy = -480;
                    this.toggleLight();
                },

                toggleLight() {
                    this.lightOn = !this.lightOn;
                    this.playSwitchSound(this.lightOn);
                },

                // Realistic mechanical switch click sound (Web Audio API)
                playSwitchSound(isTurnOn) {
                    try {
                        const AudioCtx = window.AudioContext || window.webkitAudioContext;
                        if (!AudioCtx) return;
                        const ctx = new AudioCtx();
                        if (ctx.state === 'suspended') ctx.resume();

                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();

                        osc.type = isTurnOn ? 'triangle' : 'sine';
                        osc.frequency.setValueAtTime(isTurnOn ? 180 : 130, ctx.currentTime);
                        osc.frequency.exponentialRampToValueAtTime(32, ctx.currentTime + 0.045);

                        gain.gain.setValueAtTime(0.25, ctx.currentTime);
                        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.045);

                        osc.connect(gain);
                        gain.connect(ctx.destination);

                        osc.start();
                        osc.stop(ctx.currentTime + 0.05);
                    } catch(e) {}
                },

                // Quick staff credential fillers
                fillAdmin() {
                    document.getElementById('email').value = 'muse@kaafihospitals.org';
                    document.getElementById('password').value = '11111111';
                },

                fillSuperadmin() {
                    document.getElementById('email').value = 'superadmin@kaafi.org';
                    document.getElementById('password').value = '0905243072';
                }
            };
        }
    </script>
</body>
</html>
