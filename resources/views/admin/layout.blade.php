<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Panel Administrativo') | Inventario Patrimonial ITEL</title>

    <!-- Recursos locales compilados para operación 100% autónoma en LAN (RNF-06, CP-10) -->
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <script defer src="{{ asset('assets/app.js') }}"></script>

    <!-- Lógica CSS para el Modo Claro -->
    <style>
        [x-cloak] { display: none !important; }
        body.light-mode { background-color: #f3f4f6 !important; color: #1f2937 !important; }
        
        body.light-mode aside, 
        body.light-mode .bg-\[\#161922\], 
        body.light-mode .bg-\[\#1e2330\],
        body.light-mode #modalEditar > div,
        body.light-mode #modalEditarActivo > div,
        body.light-mode #modalNuevo > div,
        body.light-mode #modalEditarCatalogo > div,
        body.light-mode #modalFusionarCatalogo > div,
        body.light-mode #modalEliminarCatalogo > div { 
            background-color: #ffffff !important; 
            border-color: #e5e7eb !important; 
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        body.light-mode h1, 
        body.light-mode h2, 
        body.light-mode h3, 
        body.light-mode .text-white { color: #111827 !important; }
        
        body.light-mode .text-gray-400, 
        body.light-mode .text-gray-300 { color: #4b5563 !important; }
        
        body.light-mode input, 
        body.light-mode select,
        body.light-mode textarea { 
            background-color: #f9fafb !important; 
            color: #111827 !important; 
            border-color: #d1d5db !important; 
        }

        body.light-mode .divide-gray-800 > :not([hidden]) ~ :not([hidden]) {
            border-color: #e5e7eb !important;
        }
    </style>
</head>
<body class="bg-[#0f1117] text-gray-100 font-sans antialiased flex h-screen overflow-hidden transition-colors duration-300">

    <!-- Botonera superior derecha (Escáner QR móvil + Tema) -->
    <div class="fixed top-4 right-6 z-40 flex items-center gap-2.5">
        <button type="button" onclick="window.ItelQrScanner && window.ItelQrScanner.abrir()"
                class="bg-[#1e2330] hover:bg-indigo-600 text-gray-200 hover:text-white border border-gray-700 px-3 py-2 rounded-full shadow-lg transition flex items-center gap-1.5 text-xs font-semibold cursor-pointer"
                title="Escanear Etiqueta QR">
            <span>📷</span>
            <span class="hidden sm:inline">Escanear QR</span>
        </button>
        <button type="button" onclick="toggleTheme()"
                class="bg-[#1e2330] hover:bg-blue-600 text-gray-300 hover:text-white border border-gray-700 p-2.5 rounded-full shadow-lg transition flex items-center justify-center cursor-pointer"
                title="Alternar Modo Oscuro / Claro">
            <span id="theme-icon" class="text-base leading-none">☀️</span>
        </button>
    </div>

    <!-- Barra Lateral -->
    <aside class="w-64 bg-[#161922] border-r border-gray-800 hidden md:flex flex-col justify-between h-screen shrink-0">
        <div>
            <div class="p-6 border-b border-gray-800">
                <h2 class="text-base font-black text-white tracking-wider">Inventario ITEL</h2>
                <p class="text-xs text-gray-400 mt-0.5">Control y Trazabilidad LAN</p>
            </div>

            <nav class="p-4 space-y-1.5 mt-2">
                <a href="{{ route('admin.dashboard') }}" 
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('admin.dashboard') ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:bg-[#1e2330] hover:text-white' }}">
                    📊 Vista Ejecutiva
                </a>
                <a href="{{ route('admin.catalogos') }}"
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('admin.catalogos*') ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:bg-[#1e2330] hover:text-white' }}">
                    📚 Catálogos
                </a>
                <a href="{{ route('admin.reportes.config') }}" 
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('admin.reportes*') ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:bg-[#1e2330] hover:text-white' }}">
                    📄 Reportes PDF / Excel
                </a>
                <a href="{{ route('activos.etiquetasQr') }}" target="_blank"
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition text-gray-400 hover:bg-[#1e2330] hover:text-white">
                    🏷️ Etiquetas QR
                </a>
                <a href="{{ route('admin.validarPatrimonio') }}" 
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('admin.validarPatrimonio*') ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:bg-[#1e2330] hover:text-white' }}">
                    📜 Validar Patrimonio
                </a>
                <a href="{{ route('admin.bitacora') }}" 
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('admin.bitacora*') ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:bg-[#1e2330] hover:text-white' }}">
                    🛡️ Bitácora Auditoría
                </a>
                <a href="{{ route('admin.usuarios.index') }}" 
                   class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('admin.usuarios*') ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:bg-[#1e2330] hover:text-white' }}">
                    👥 Gestión de Usuarios
                </a>
            </nav>
        </div>

        <!-- Pie de barra lateral con icono SVG inline (sin CDN externo) -->
        <div class="p-4 border-t border-gray-800 bg-[#12141c]/50">
            <div class="flex items-center justify-between gap-2">
                <div class="truncate pr-1">
                    <p class="text-xs font-bold text-white truncate">{{ Auth::user()->usu_nombres ?? 'Administrador' }}</p>
                    <p class="text-[10px] text-gray-400 truncate">{{ Auth::user()->usu_correo ?? 'Administrador' }}</p>
                </div>
                <form action="{{ route('logout') }}" method="POST" class="m-0 shrink-0">
                    @csrf
                    <button type="submit" class="group relative bg-gray-800 hover:bg-red-600 text-gray-300 hover:text-white border border-gray-700 hover:border-red-500 p-2.5 rounded-xl transition-all duration-200 flex items-center justify-center shadow-md cursor-pointer" title="Cerrar Sesión" aria-label="Cerrar Sesión">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Contenido Dinámico -->
    <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-10 pt-16">
        @if(session('success'))
            <div class="max-w-7xl mx-auto mb-6 bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 px-4 py-3 rounded-xl text-sm font-medium">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="max-w-7xl mx-auto mb-6 bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl text-sm font-medium">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="max-w-7xl mx-auto mb-6 bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl text-sm">
                @foreach($errors->all() as $err)
                    <p>• {{ $err }}</p>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>

    @include('partials.modal_escaner_qr')

    <script>
        function toggleTheme() {
            const body = document.body;
            const icon = document.getElementById('theme-icon');
            body.classList.toggle('light-mode');
            const isLight = body.classList.contains('light-mode');
            icon.textContent = isLight ? '🌙' : '☀️';
            localStorage.setItem('theme', isLight ? 'light' : 'dark');
        }

        document.addEventListener('DOMContentLoaded', () => {
            if (localStorage.getItem('theme') === 'light') {
                document.body.classList.add('light-mode');
                const icon = document.getElementById('theme-icon');
                if (icon) icon.textContent = '🌙';
            }
        });
    </script>
</body>
</html>
