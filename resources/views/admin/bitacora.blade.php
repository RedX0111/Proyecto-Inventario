@extends('admin.layout')

@section('title', 'Bitácora de Auditoría')

@section('content')
<div class="max-w-[96%] xl:max-w-7xl mx-auto pb-10 px-2 sm:px-4 text-gray-100 space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <span class="text-xs font-semibold uppercase tracking-wider text-emerald-400 bg-emerald-950/60 px-3 py-1 rounded-full border border-emerald-800/60">
                Trazabilidad Inmutable (RF-13 / RNF-03)
            </span>
            <h1 class="text-2xl font-bold text-white mt-2">Bitácora General de Auditoría</h1>
            <p class="text-gray-400 text-sm mt-1">Registro histórico protegido por disparadores en base de datos (solo inserción permitida).</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.bitacora') }}" class="bg-[#1e2330] border border-gray-800 rounded-xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
        <div class="md:col-span-2">
            <label class="block text-xs font-semibold text-gray-400 mb-1 uppercase">Código, Detalle o Usuario</label>
            <input type="text" name="buscar" value="{{ request('buscar') }}" placeholder="Ej. 7408, CIERRE, Admin..."
                   class="bg-[#12141c] border border-gray-700 text-white rounded-lg p-2.5 w-full text-sm outline-none focus:border-blue-500">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-400 mb-1 uppercase">Tipo de Evento</label>
            <select name="accion" class="bg-[#12141c] border border-gray-700 text-white rounded-lg p-2.5 w-full text-sm outline-none">
                <option value="">Todas las acciones</option>
                @foreach($accionesDisponibles as $acc)
                    <option value="{{ $acc }}" {{ request('accion') === $acc ? 'selected' : '' }}>{{ $acc }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white px-4 py-2.5 rounded-lg text-sm font-semibold w-full transition cursor-pointer">
                Filtrar
            </button>
            <a href="{{ route('admin.bitacora') }}" class="bg-gray-800 hover:bg-gray-700 text-gray-300 border border-gray-700 px-4 py-2.5 rounded-lg text-sm font-semibold text-center transition">
                Limpiar
            </a>
        </div>
    </form>

    <div class="bg-[#1e2330] border border-gray-800 rounded-2xl overflow-hidden shadow-lg">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-300">
                <thead class="bg-[#12141c] text-gray-400 text-xs uppercase border-b border-gray-800">
                    <tr>
                        <th class="px-4 py-3">ID</th>
                        <th class="px-4 py-3">Fecha y Hora</th>
                        <th class="px-4 py-3">Activo</th>
                        <th class="px-4 py-3">Evento</th>
                        <th class="px-4 py-3">Usuario Responsable</th>
                        <th class="px-4 py-3">Detalle Registrado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                    @forelse($eventos as $ev)
                        <tr class="hover:bg-[#262c3d] transition">
                            <td class="px-4 py-3 font-mono text-xs text-gray-400">#{{ $ev->aud_id }}</td>
                            <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">{{ $ev->created_at }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <a href="{{ route('activos.ficha', ['codigo' => $ev->act_codigo]) }}" class="text-blue-400 hover:underline font-mono font-bold">
                                    {{ $ev->act_codigo }}
                                </a>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-md bg-blue-950/80 border border-blue-800/60 text-blue-300 text-xs font-bold">
                                    {{ $ev->aud_accion }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-xs">
                                {{ trim(($ev->usu_nombres ?? '') . ' ' . ($ev->usu_apellidos ?? '')) ?: 'Sistema' }}
                                @if(!empty($ev->usu_dni))
                                    <span class="text-gray-500">({{ $ev->usu_dni }})</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-300">{{ $ev->aud_detalle }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-gray-500">No se encontraron registros en la bitácora.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($eventos->hasPages())
            <div class="px-4 py-3 border-t border-gray-800 bg-[#161922]">
                {{ $eventos->appends(request()->query())->links('pagination::tailwind') }}
            </div>
        @endif
    </div>
</div>
@endsection
