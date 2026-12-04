<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ficha Técnica {{ $activo->act_codigo }} | Inventario ITEL</title>
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>
<body class="min-h-screen bg-[#0f1117] text-gray-100 font-sans antialiased">

    <header class="bg-[#161922] border-b border-gray-800 sticky top-0 z-30">
        <div class="max-w-5xl mx-auto px-4 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/logo-itel.svg') }}" alt="ITEL UNJBG" class="w-9 h-9 rounded-lg">
                <div>
                    <p class="text-[11px] uppercase tracking-wider text-blue-400 font-bold">ITEL — UNJBG</p>
                    <h1 class="text-sm sm:text-base font-bold text-white leading-tight">Ficha Técnica y Trazabilidad de Activo</h1>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('activos.etiquetasQr', ['codigo' => $activo->act_codigo]) }}" target="_blank"
                   class="bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold px-3 py-2 rounded-lg transition">
                    🖨️ Imprimir Etiqueta QR
                </a>
                @if(Auth::user() && Auth::user()->rol_id == 1)
                    <a href="{{ route('admin.dashboard') }}" class="bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 text-xs font-semibold px-3 py-2 rounded-lg transition">
                        Panel Admin
                    </a>
                @else
                    <a href="{{ route('auditoria.padron') }}" class="bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 text-xs font-semibold px-3 py-2 rounded-lg transition">
                        Padrón Maestro
                    </a>
                @endif
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 py-6 space-y-6">

        <!-- Tarjeta Principal del Activo + Código QR -->
        <section class="bg-[#161922] border border-gray-800 rounded-2xl p-5 sm:p-6 shadow-xl">
            <div class="flex flex-col md:flex-row justify-between gap-6">
                <div class="space-y-4 flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-3 py-1 rounded-lg bg-blue-600/15 border border-blue-500/30 text-blue-300 font-mono text-sm font-bold">
                            {{ $activo->act_codigo }}
                        </span>
                        @if((int) $activo->act_es_temporal === 1)
                            <span class="px-2.5 py-1 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-300 text-xs font-semibold">
                                Provisional / Sobrante
                            </span>
                        @else
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-xs font-semibold">
                                Bien Patrimonial Oficial
                            </span>
                        @endif
                    </div>

                    <h2 class="text-xl sm:text-2xl font-extrabold text-white break-words">
                        {{ $activo->act_denominacion }}
                    </h2>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 pt-2">
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Estado Operativo Actual</span>
                            <span class="block text-sm font-bold text-white mt-0.5">{{ $ultimoCenso->estado ?? 'SIN REGISTRO' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Ubicación Verificada</span>
                            <span class="block text-sm font-bold text-white mt-0.5 break-words">{{ $ultimoCenso->ubicacion ?? 'SIN UBICACIÓN' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3 col-span-2 sm:col-span-1">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Constatación Física</span>
                            <span class="block text-sm font-bold text-emerald-400 mt-0.5">{{ $ultimoCenso->constatado ?? 'PENDIENTE' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Marca</span>
                            <span class="block text-sm text-gray-200 mt-0.5">{{ $activo->marca ?? 'SIN MARCA' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Modelo</span>
                            <span class="block text-sm text-gray-200 mt-0.5">{{ $activo->modelo ?? 'SIN MODELO' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Número de Serie</span>
                            <span class="block text-sm font-mono text-gray-200 mt-0.5 break-all">{{ $activo->act_serie ?: 'SIN SERIE' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Clasificador / Tipo</span>
                            <span class="block text-sm text-gray-200 mt-0.5">{{ $activo->tipo ?? 'SIN TIPO' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Color</span>
                            <span class="block text-sm text-gray-200 mt-0.5">{{ $activo->color ?? 'SIN COLOR' }}</span>
                        </div>
                        <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3">
                            <span class="block text-[10px] uppercase tracking-wider text-gray-400 font-semibold">Dimensiones</span>
                            <span class="block text-sm text-gray-200 mt-0.5">{{ $activo->act_dimensiones ?: 'SIN DIMENSIONES' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Bloque Código QR ISO/IEC 18004 -->
                <div class="flex flex-col items-center justify-center bg-[#12141c] border border-gray-800 rounded-2xl p-4 shrink-0 self-center md:self-start">
                    <div class="bg-white p-2 rounded-xl shadow-md">
                        {!! $qrSvg !!}
                    </div>
                    <p class="text-[11px] font-mono text-gray-300 mt-2.5 font-semibold">{{ $activo->act_codigo }}</p>
                    <p class="text-[10px] text-gray-500 text-center mt-0.5 max-w-[180px]">Identificador QR ISO/IEC 18004 vinculado a la red local</p>
                </div>
            </div>
        </section>

        <!-- Trazabilidad Anual por Períodos Fiscales -->
        <section class="bg-[#161922] border border-gray-800 rounded-2xl p-5 sm:p-6 shadow-xl">
            <h3 class="text-base sm:text-lg font-bold text-white mb-4">📅 Trazabilidad Histórica por Período Fiscal</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm text-gray-300">
                    <thead class="bg-[#12141c] text-gray-400 uppercase text-[11px] border-y border-gray-800">
                        <tr>
                            <th class="px-4 py-3">Año Fiscal</th>
                            <th class="px-4 py-3">Fecha Censo</th>
                            <th class="px-4 py-3">Ubicación Verificada</th>
                            <th class="px-4 py-3">Estado Operativo</th>
                            <th class="px-4 py-3">Constatación</th>
                            <th class="px-4 py-3">Movimiento</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800">
                        @forelse($historialCensos as $h)
                            <tr class="hover:bg-[#1e2330]/60">
                                <td class="px-4 py-3 font-bold text-white">
                                    {{ $h->per_anio }}
                                    @if((int) $h->per_cerrado === 1)
                                        <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-gray-800 text-gray-400 border border-gray-700">Cerrado</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $h->cer_fecha }}</td>
                                <td class="px-4 py-3">{{ $h->ubicacion ?: 'SIN UBICACIÓN' }}</td>
                                <td class="px-4 py-3">{{ $h->estado ?: 'SIN ESTADO' }}</td>
                                <td class="px-4 py-3">{{ $h->constatado ?: '-' }}</td>
                                <td class="px-4 py-3">{{ $h->alerta_movimiento ?: 'SIN VARIACIÓN' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-gray-500">Sin registros históricos de censo aún.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Bitácora Inmutable de Auditoría -->
        <section class="bg-[#161922] border border-gray-800 rounded-2xl p-5 sm:p-6 shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h3 class="text-base sm:text-lg font-bold text-white">🛡️ Bitácora Inmutable de Cambios</h3>
                <span class="text-[11px] text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-2.5 py-1 rounded-lg font-semibold">
                    Protegida por Trigger SQL (Solo INSERT)
                </span>
            </div>

            <div class="space-y-3">
                @forelse($bitacora as $evento)
                    <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-bold text-blue-400 uppercase">{{ $evento->aud_accion }}</span>
                                <span class="text-[11px] text-gray-500">•</span>
                                <span class="text-xs text-gray-300 font-medium">
                                    {{ trim(($evento->usu_nombres ?? '') . ' ' . ($evento->usu_apellidos ?? '')) ?: 'Sistema' }}
                                    @if(!empty($evento->usu_dni)) ({{ $evento->usu_dni }}) @endif
                                </span>
                            </div>
                            <p class="text-xs text-gray-400 mt-1">{{ $evento->aud_detalle }}</p>
                        </div>
                        <span class="text-[11px] font-mono text-gray-500 shrink-0">{{ $evento->created_at }}</span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 text-center py-4">No se registran eventos en la bitácora para este activo.</p>
                @endforelse
            </div>
        </section>

    </main>
</body>
</html>
