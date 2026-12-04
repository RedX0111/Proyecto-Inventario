<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Padrón Maestro | Control Patrimonial ITEL</title>
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <script defer src="{{ asset('assets/app.js') }}"></script>
</head>
<body class="bg-[#0f1117] text-gray-100 min-h-screen p-4 sm:p-8 font-sans antialiased">

    <div class="max-w-7xl mx-auto bg-[#161922] border border-gray-800 p-5 sm:p-6 rounded-2xl shadow-xl">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-5 border-b border-gray-800 pb-4">
            <div>
                <span class="text-[11px] font-bold uppercase tracking-wider text-blue-400">ITEL — UNJBG</span>
                <h2 class="text-xl sm:text-2xl font-bold text-white">Padrón Maestro Institucional</h2>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" onclick="window.ItelQrScanner && window.ItelQrScanner.abrir()"
                        class="bg-indigo-600 hover:bg-indigo-500 text-white text-xs sm:text-sm font-semibold px-3.5 py-2 rounded-xl transition cursor-pointer">
                    📷 Escanear QR
                </button>
                @if(Auth::user() && in_array(Auth::user()->rol_id, [1, 2]))
                    <a href="{{ route('auditoria.limpieza') }}" class="bg-amber-600 hover:bg-amber-500 text-white text-xs sm:text-sm font-semibold px-3.5 py-2 rounded-xl transition">
                        Bandeja de Conciliación
                    </a>
                @endif
                @if(Auth::user() && Auth::user()->rol_id == 1)
                    <a href="{{ route('admin.dashboard') }}" class="bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 text-xs sm:text-sm font-semibold px-3.5 py-2 rounded-xl transition">
                        Panel Admin
                    </a>
                @endif
                <form action="{{ route('logout') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="bg-red-600 hover:bg-red-500 text-white text-xs sm:text-sm font-semibold px-3.5 py-2 rounded-xl cursor-pointer transition">
                        Cerrar Sesión
                    </button>
                </form>
            </div>
        </div>

        <form method="GET" action="{{ route('auditoria.padron') }}" class="mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-xs text-gray-400 uppercase font-semibold mb-1">Búsqueda rápida</label>
                <input type="text" name="buscar" value="{{ request('buscar') }}" placeholder="Código, denominación, serie, marca..."
                       class="bg-[#12141c] border border-gray-700 text-white rounded-xl px-3.5 py-2.5 w-full text-sm outline-none focus:border-blue-500">
            </div>

            <div>
                <label class="block text-xs text-gray-400 uppercase font-semibold mb-1">Año Fiscal</label>
                <select name="anio" class="bg-[#12141c] border border-gray-700 text-white rounded-xl px-3 py-2.5 w-full text-sm outline-none">
                    <option value="">Todos</option>
                    @foreach($periodos as $per)
                        <option value="{{ $per->per_anio }}" {{ (string) request('anio') === (string) $per->per_anio ? 'selected' : '' }}>
                            {{ $per->per_anio }} {{ $per->per_cerrado ? '(Cerrado)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs text-gray-400 uppercase font-semibold mb-1">Ubicación</label>
                <select name="ubicacion" class="bg-[#12141c] border border-gray-700 text-white rounded-xl px-3 py-2.5 w-full text-sm outline-none">
                    <option value="">Todas</option>
                    @foreach($ubicaciones as $u)
                        <option value="{{ $u->ubi_nombre }}" {{ request('ubicacion') === $u->ubi_nombre ? 'selected' : '' }}>
                            {{ $u->ubi_nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white font-bold py-2.5 px-4 rounded-xl text-sm w-full cursor-pointer transition">Filtrar</button>
                <a href="{{ route('auditoria.padron') }}" class="bg-gray-800 hover:bg-gray-700 text-gray-300 border border-gray-700 font-semibold py-2.5 px-4 rounded-xl text-sm text-center transition">Limpiar</a>
            </div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-gray-800">
            <table class="min-w-full text-sm text-gray-300">
                <thead class="bg-[#12141c] text-gray-400 uppercase text-xs border-b border-gray-800">
                    <tr>
                        <th class="py-3 px-4 text-left">Código</th>
                        <th class="py-3 px-4 text-left">Activo</th>
                        <th class="py-3 px-4 text-left">Ubicación Actual</th>
                        <th class="py-3 px-4 text-left">Estado Físico</th>
                        <th class="py-3 px-4 text-center">Constatación</th>
                        <th class="py-3 px-4 text-center">Ficha / QR</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                    @forelse($activos as $activo)
                    <tr class="hover:bg-[#1e2330] transition">
                        <td class="py-3 px-4 font-mono font-bold text-white">{{ $activo->codigo_patrimonial }}</td>
                        <td class="py-3 px-4">{{ $activo->denominacion }}</td>
                        <td class="py-3 px-4">{{ $activo->ubicacion ?: 'SIN UBICACIÓN' }}</td>
                        <td class="py-3 px-4">{{ $activo->estado ?: 'SIN ESTADO' }}</td>
                        <td class="py-3 px-4 text-center">
                            @if($activo->constatado_actual == 'CENSADO')
                                <span class="px-2.5 py-1 bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 rounded-md text-xs font-bold">CENSADO</span>
                            @elseif($activo->constatado_actual == 'PENDIENTE')
                                <span class="px-2.5 py-1 bg-amber-500/15 text-amber-400 border border-amber-500/30 rounded-md text-xs font-bold">PENDIENTE</span>
                            @else
                                <span class="px-2.5 py-1 bg-red-500/15 text-red-400 border border-red-500/30 rounded-md text-xs font-bold">{{ $activo->constatado_actual ?: 'NO LOCALIZADO' }}</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-center">
                            <a href="{{ route('activos.ficha', ['codigo' => $activo->codigo_patrimonial]) }}"
                               class="inline-flex items-center gap-1 bg-blue-600/15 hover:bg-blue-600 text-blue-300 hover:text-white border border-blue-500/30 px-3 py-1.5 rounded-lg text-xs font-semibold transition">
                                🔍 Ficha QR
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-8 px-4 text-center text-gray-500">No se encontraron activos registrados.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $activos->links('pagination::tailwind') }}
        </div>
    </div>

    @include('partials.modal_escaner_qr')
</body>
</html>
