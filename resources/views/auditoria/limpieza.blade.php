<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bandeja de Conciliación | Control Patrimonial ITEL</title>
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>
<body class="bg-[#0f1117] text-gray-100 min-h-screen p-4 sm:p-8 font-sans antialiased">

    <div class="max-w-7xl mx-auto bg-[#161922] border border-gray-800 p-5 sm:p-6 rounded-2xl shadow-xl">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6 border-b border-gray-800 pb-4">
            <div>
                <h2 class="text-xl sm:text-2xl font-bold text-white">Bandeja de Limpieza y Conciliación</h2>
                <p class="text-gray-400 text-sm mt-1">Revisa y concilia los levantamientos pendientes realizados en campo.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('auditoria.padron') }}" class="bg-blue-600 hover:bg-blue-500 text-white text-xs sm:text-sm font-semibold px-4 py-2 rounded-xl transition">
                    Padrón Maestro
                </a>
                @if(Auth::user() && Auth::user()->rol_id == 1)
                    <a href="{{ route('admin.dashboard') }}" class="bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 text-xs sm:text-sm font-semibold px-4 py-2 rounded-xl transition">
                        Panel Admin
                    </a>
                @endif
                <form action="{{ route('logout') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="bg-red-600 hover:bg-red-500 text-white text-xs sm:text-sm font-semibold px-4 py-2 rounded-xl cursor-pointer transition">
                        Cerrar Sesión
                    </button>
                </form>
            </div>
        </div>

        @if(session('success'))
            <div class="bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 p-4 rounded-xl mb-4 text-sm">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="bg-red-500/10 border border-red-500/30 text-red-400 p-4 rounded-xl mb-4 text-sm">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="bg-red-500/10 border border-red-500/30 text-red-400 p-4 rounded-xl mb-4 text-sm">
                @foreach($errors->all() as $error)
                    <p>• {{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="overflow-x-auto rounded-xl border border-gray-800">
            <table class="min-w-full text-sm text-gray-300">
                <thead class="bg-[#12141c] text-gray-400 uppercase text-xs border-b border-gray-800">
                    <tr>
                        <th class="py-3 px-4 text-left">Fecha</th>
                        <th class="py-3 px-4 text-left">Código</th>
                        <th class="py-3 px-4 text-left">Activo</th>
                        <th class="py-3 px-4 text-left">Ubicación Hallada</th>
                        <th class="py-3 px-4 text-left">Estado</th>
                        <th class="py-3 px-4 text-left">Origen</th>
                        <th class="py-3 px-4 text-center">Acción de Auditoría</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                    @forelse($pendientes as $censo)
                    <tr class="hover:bg-[#1e2330] transition">
                        <td class="py-3 px-4 whitespace-nowrap">{{ $censo->cen_fecha }}</td>
                        <td class="py-3 px-4 font-mono font-bold text-blue-400">
                            <a href="{{ route('activos.ficha', ['codigo' => $censo->act_codigo]) }}" class="hover:underline">
                                {{ $censo->act_codigo }}
                            </a>
                        </td>
                        <td class="py-3 px-4">{{ $censo->act_denominacion }}</td>
                        <td class="py-3 px-4">{{ $censo->ubicacion_hallada }}</td>
                        <td class="py-3 px-4">
                            <span class="px-2.5 py-1 bg-amber-500/15 text-amber-400 border border-amber-500/30 rounded-md text-xs font-bold">
                                {{ $censo->estado_hallado }}
                            </span>
                        </td>
                        <td class="py-3 px-4 text-xs text-gray-400">{{ $censo->operador }}</td>
                        <td class="py-3 px-4 text-center whitespace-nowrap">
                            <form action="{{ route('auditoria.conciliar') }}" method="POST" class="inline-block">
                                @csrf
                                <input type="hidden" name="cen_id" value="{{ $censo->cen_id }}">
                                <input type="hidden" name="accion" value="APROBADO_SIN_CAMBIOS">
                                <button type="submit" class="bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-1.5 px-3 rounded-lg text-xs cursor-pointer transition">
                                    Aprobar
                                </button>
                            </form>
                            <form action="{{ route('auditoria.conciliar') }}" method="POST" class="inline-block ml-1">
                                @csrf
                                <input type="hidden" name="cen_id" value="{{ $censo->cen_id }}">
                                <input type="hidden" name="accion" value="RECHAZADO">
                                <button type="submit" class="bg-red-600 hover:bg-red-500 text-white font-bold py-1.5 px-3 rounded-lg text-xs cursor-pointer transition">
                                    Rechazar
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-8 px-4 text-center text-gray-500">No hay registros pendientes de limpieza.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $pendientes->links('pagination::tailwind') }}
        </div>
    </div>
</body>
</html>
