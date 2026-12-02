<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso al Sistema | Control Patrimonial ITEL</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Animación sutil de movimiento en la imagen de fondo */
        @keyframes kenburns {
            0% {
                transform: scale(1) translate(0, 0);
            }
            50% {
                transform: scale(1.08) translate(-1%, -1%);
            }
            100% {
                transform: scale(1) translate(0, 0);
            }
        }

        .bg-dinamico {
            animation: kenburns 24s ease-in-out infinite;
        }

        /* Animación de entrada de la tarjeta */
        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .animate-card {
            animation: fadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
    </style>
</head>
<body class="relative min-h-screen flex items-center justify-center overflow-hidden bg-[#0b0e14] text-gray-100 font-sans antialiased selection:bg-blue-600 selection:text-white">

    <!-- IMAGEN DE FONDO CON MOVIMIENTO Y OVERLAY -->
    <div class="fixed inset-0 z-0 overflow-hidden">
        <!-- Puedes cambiar esta URL por una imagen local en public/images/fondo-itel.jpg usando asset('images/fondo-itel.jpg') -->
        <img 
            src="https://images.unsplash.com/photo-1558494949-ef010cbdcc31?q=80&w=2034&auto=format&fit=crop" 
            alt="Infraestructura Tecnológica ITEL" 
            class="w-full h-full object-cover object-center opacity-35 bg-dinamico"
        >
        <!-- Degradado oscuro para garantizar contraste -->
        <div class="absolute inset-0 bg-gradient-to-br from-[#0b0e14]/90 via-[#111827]/80 to-[#0f172a]/95"></div>
        
        <!-- Resplandores ambientales -->
        <div class="absolute -top-32 -left-32 w-96 h-96 bg-blue-600/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-32 -right-32 w-96 h-96 bg-indigo-600/20 rounded-full blur-3xl pointer-events-none"></div>
    </div>

    <!-- CONTENEDOR PRINCIPAL -->
    <div class="relative z-10 w-full max-w-4xl mx-4 animate-card">
        <div class="grid grid-cols-1 lg:grid-cols-12 rounded-2xl overflow-hidden border border-white/10 shadow-[0_20px_60px_rgba(0,0,0,0.75)] backdrop-blur-xl bg-[#161b26]/80">

            <!-- COLUMNA IZQUIERDA: FORMULARIO DE ACCESO -->
            <div class="lg:col-span-7 p-8 sm:p-11 flex flex-col justify-center">
                <div class="mb-7">
                    <h1 class="text-3xl font-extrabold text-white tracking-tight">Bienvenido</h1>
                    <p class="text-gray-400 text-sm mt-1.5">
                        Ingresa tus credenciales para acceder al panel de auditoría y limpieza de datos.
                    </p>
                </div>

                <!-- Alertas de error de autenticación -->
                @if ($errors->any())
                    <div class="mb-5 p-3.5 rounded-xl bg-red-500/10 border border-red-500/30 text-red-300 text-xs flex items-start gap-2.5">
                        <svg class="w-4 h-4 text-red-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div>
                            @foreach ($errors->all() as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </div>
                    </div>
                @endif

                <form id="loginForm" method="POST" action="{{ route('login.post') }}" class="space-y-5">
                    @csrf

                    <!-- Campo DNI -->
                    <div>
                        <label for="usu_dni" class="block text-xs font-semibold uppercase tracking-wider text-gray-300 mb-2">
                            Documento de Identidad (DNI)
                        </label>
                        <div class="relative group">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400 group-focus-within:text-blue-400 transition-colors">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/>
                                </svg>
                            </div>
                            <input 
                                type="text" 
                                id="usu_dni" 
                                name="usu_dni" 
                                value="{{ old('usu_dni') }}"
                                maxlength="15"
                                required 
                                autofocus
                                placeholder="Ingresa tu DNI"
                                oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                class="w-full pl-11 pr-4 py-3 bg-[#0e121a]/90 border border-gray-700/80 rounded-xl text-sm text-white placeholder-gray-500 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/25 transition-all"
                            >
                        </div>
                    </div>

                    <!-- Campo Contraseña -->
                    <div>
                        <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-gray-300 mb-2">
                            Contraseña
                        </label>
                        <div class="relative group">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400 group-focus-within:text-blue-400 transition-colors">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                            </div>
                            <input 
                                type="password" 
                                id="password" 
                                name="password" 
                                required 
                                placeholder="••••••••"
                                class="w-full pl-11 pr-11 py-3 bg-[#0e121a]/90 border border-gray-700/80 rounded-xl text-sm text-white placeholder-gray-500 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/25 transition-all"
                            >
                            <!-- Botón mostrar/ocultar contraseña -->
                            <button 
                                type="button" 
                                onclick="togglePassword()" 
                                class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-400 hover:text-gray-200 transition-colors focus:outline-none cursor-pointer"
                                title="Mostrar / Ocultar contraseña"
                            >
                                <svg id="eyeIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Botón Ingresar con estado de carga -->
                    <button 
                        type="submit" 
                        id="btnSubmit"
                        class="w-full py-3 px-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 active:scale-[0.99] text-white font-semibold text-sm rounded-xl shadow-lg shadow-blue-600/25 transition-all duration-200 flex items-center justify-center gap-2 cursor-pointer mt-2"
                    >
                        <span id="btnText">Ingresar al Sistema</span>
                        <svg id="btnArrow" class="w-4 h-4 transition-transform group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                        </svg>
                        <svg id="btnSpinner" class="hidden w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                    </button>
                </form>
            </div>

            <!-- COLUMNA DERECHA: PANEL INFORMATIVO VISUAL -->
            <div class="lg:col-span-5 relative p-8 sm:p-10 flex flex-col justify-between bg-gradient-to-br from-blue-600/90 via-blue-700/90 to-indigo-900/95 text-white overflow-hidden">
                <!-- Patrón geométrico decorativo -->
                <div class="absolute -top-16 -right-16 w-48 h-48 rounded-full border border-white/15"></div>
                <div class="absolute -bottom-20 -left-20 w-64 h-64 rounded-full border border-white/10 bg-white/5"></div>

                <div class="relative z-10">
                    <div class="w-12 h-12 rounded-xl bg-white/15 backdrop-blur-md border border-white/20 flex items-center justify-center mb-6 shadow-inner">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                    </div>

                    <h2 class="text-2xl font-bold leading-snug tracking-tight">
                        Control Patrimonial ITEL
                    </h2>
                    <p class="text-blue-100/90 text-sm mt-3 leading-relaxed">
                        Plataforma para el control de trazabilidad, conciliación y auditoría anuales de activos mediante arquitectura ETL automatizada.
                    </p>
                </div>
            </div>

        </div>
    </div>

    <script>
        // Mostrar / Ocultar contraseña
        function togglePassword() {
            const input = document.getElementById('password');
            const eyeIcon = document.getElementById('eyeIcon');

            if (input.type === 'password') {
                input.type = 'text';
                eyeIcon.innerHTML = `
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                `;
            } else {
                input.type = 'password';
                eyeIcon.innerHTML = `
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                `;
            }
        }

        // Feedback visual de carga al enviar el formulario
        document.getElementById('loginForm').addEventListener('submit', function() {
            const btn = document.getElementById('btnSubmit');
            const text = document.getElementById('btnText');
            const arrow = document.getElementById('btnArrow');
            const spinner = document.getElementById('btnSpinner');

            btn.disabled = true;
            btn.classList.add('opacity-80', 'cursor-not-allowed');
            text.textContent = 'Verificando credenciales...';
            arrow.classList.add('hidden');
            spinner.classList.remove('hidden');
        });
    </script>
</body>
</html>