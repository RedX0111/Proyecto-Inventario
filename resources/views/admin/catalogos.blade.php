@extends('admin.layout')

@section('title', 'Gestión de Catálogos')

@section('content')
@php
    $datosCatalogos = [
        'ubicaciones' => $ubicaciones->map(fn ($i) => [
            'id' => (int) $i->ubi_id,
            'nombre' => $i->ubi_nombre,
            'extra' => $i->ubi_codigo ?: '—',
            'usos' => (int) $i->usos,
            'registros_censo' => (int) $i->registros_censo,
            'puede_eliminar' => ((int) $i->registros_censo) === 0,
        ])->values(),
        'marcas' => $marcas->map(fn ($i) => [
            'id' => (int) $i->mar_id,
            'nombre' => $i->mar_nombre,
            'modelos_count' => (int) $i->modelos_count,
            'usos' => (int) $i->usos,
            'puede_eliminar' => ((int) $i->usos) === 0 && ((int) $i->modelos_count) === 0,
        ])->values(),
        'modelos' => $modelos->map(fn ($i) => [
            'id' => (int) $i->mod_id,
            'nombre' => $i->mod_nombre,
            'mar_id' => $i->mar_id ? (int) $i->mar_id : null,
            'mar_nombre' => $i->mar_nombre,
            'label' => $i->mar_nombre . ' — ' . $i->mod_nombre,
            'usos' => (int) $i->usos,
            'puede_eliminar' => ((int) $i->usos) === 0,
        ])->values(),
        'clasificadores' => $clasificadores->map(fn ($i) => [
            'id' => (int) $i->cla_id,
            'nombre' => $i->cla_descripcion,
            'usos' => (int) $i->usos,
            'puede_eliminar' => ((int) $i->usos) === 0,
        ])->values(),
        'colores' => $colores->map(fn ($i) => [
            'id' => (int) $i->col_id,
            'nombre' => $i->col_nombre,
            'usos' => (int) $i->usos,
            'puede_eliminar' => ((int) $i->usos) === 0,
        ])->values(),
        'denominaciones' => $denominaciones->map(fn ($i) => [
            'id' => null,
            'nombre' => $i->nombre,
            'usos' => (int) $i->usos,
            'puede_eliminar' => false,
        ])->values(),
        'estados' => $estados->map(function ($i) {
            $e = mb_strtoupper(trim((string) $i->est_nombre), 'UTF-8');
            $kpi = match (true) {
                str_contains($e, 'BUEN') => ['label' => 'Óptimo', 'clase' => 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'],
                str_contains($e, 'REGULAR') => ['label' => 'Regular', 'clase' => 'bg-amber-500/15 text-amber-400 border-amber-500/30'],
                str_contains($e, 'MAL') || str_contains($e, 'DETERIORADO') || str_contains($e, 'BAJA') || str_contains($e, 'INOPERATIVO') || str_contains($e, 'CHATARRA') || str_contains($e, 'RAEE') => ['label' => 'Estado Crítico', 'clase' => 'bg-red-500/15 text-red-400 border-red-500/30'],
                default => ['label' => 'General / Informativo', 'clase' => 'bg-gray-500/15 text-gray-300 border-gray-600/40'],
            };
            return [
                'id' => (int) $i->est_id,
                'nombre' => $i->est_nombre,
                'usos' => (int) $i->usos,
                'kpi_label' => $kpi['label'],
                'kpi_clase' => $kpi['clase'],
            ];
        })->values(),
    ];
@endphp

<div x-data="catalogosManager(@js($datosCatalogos), @js($tabActivo))" class="max-w-[96%] xl:max-w-7xl mx-auto pb-12 px-2 sm:px-4 text-gray-100">
    <!-- Encabezado -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-white tracking-tight">Gestión de Catálogos</h1>
            <p class="text-gray-400 text-sm mt-1">
                Normaliza las tablas maestras del inventario, detecta valores sin uso y unifica duplicados de forma segura.
            </p>
        </div>
        <div class="flex items-center gap-2 text-xs text-gray-400 bg-[#1e2330] border border-gray-800 px-3.5 py-2 rounded-xl">
            <span class="inline-block w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>Activos en uso protegidos · Fusión transaccional</span>
        </div>
    </div>

    <!-- Barra de Pestañas -->
    <div class="bg-[#161922] border border-gray-800 rounded-2xl p-2 mb-6 overflow-x-auto">
        <div class="flex items-center gap-1.5 min-w-max">
            <template x-for="tab in tabs" :key="tab.key">
                <button type="button"
                    @click="cambiarTab(tab.key)"
                    :class="tabActivo === tab.key
                        ? 'bg-blue-600 text-white shadow-md'
                        : 'text-gray-400 hover:bg-[#1e2330] hover:text-white'"
                    class="flex items-center gap-2 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition cursor-pointer">
                    <span x-text="tab.icon"></span>
                    <span x-text="tab.label"></span>
                    <span :class="tabActivo === tab.key ? 'bg-white/20 text-white' : 'bg-[#12141c] text-gray-400 border border-gray-800'"
                          class="text-[11px] font-bold px-2 py-0.5 rounded-full"
                          x-text="datos[tab.key].length"></span>
                    <span x-show="tab.protegido" title="Catálogo normativo protegido" class="text-xs opacity-80">🔒</span>
                </button>
            </template>
        </div>
    </div>

    <!-- Panel Principal de la Pestaña Activa -->
    <div class="bg-[#1e2330] border border-gray-800 rounded-2xl shadow-sm overflow-hidden">

        <!-- Cabecera contextual + Formulario de creación + Buscador -->
        <div class="p-5 border-b border-gray-800 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-white flex items-center gap-2">
                        <span x-text="tabActual().icon"></span>
                        <span x-text="tabActual().titulo"></span>
                    </h2>
                    <p class="text-xs text-gray-400 mt-0.5" x-text="tabActual().descripcion"></p>
                </div>

                <!-- Formulario Añadir Nuevo (visible en catálogos editables) -->
                <template x-if="tabActual().permiteCrear">
                    <form action="{{ route('admin.catalogos.store') }}" method="POST" class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full lg:w-auto">
                        @csrf
                        <input type="hidden" name="tipo_catalogo" :value="tabActual().tipo">
                        <input type="hidden" name="tab" :value="tabActivo">

                        <!-- Selector de Marca solo para la pestaña Modelos -->
                        <template x-if="tabActivo === 'modelos'">
                            <select name="mar_id" required
                                class="bg-[#12141c] border border-gray-700 text-white rounded-lg px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-emerald-500 min-w-[160px]">
                                <option value="">Selecciona marca...</option>
                                @foreach($marcas as $m)
                                    <option value="{{ $m->mar_id }}">{{ $m->mar_nombre }}</option>
                                @endforeach
                            </select>
                        </template>

                        <input type="text" name="nombre" :placeholder="tabActual().placeholder" required
                            class="bg-[#12141c] border border-gray-700 text-white rounded-lg px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-emerald-500 flex-1 sm:w-60">

                        <button type="submit"
                            class="bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-2 rounded-lg text-sm font-bold transition shadow-sm shrink-0 cursor-pointer">
                            + Añadir
                        </button>
                    </form>
                </template>
            </div>

            <!-- Aviso especial para Estados Físicos (Protegido) -->
            <div x-show="tabActivo === 'estados'" x-cloak
                class="bg-amber-950/40 border border-amber-500/30 text-amber-200 rounded-xl px-4 py-3 text-xs flex items-start gap-3">
                <span class="text-base leading-none mt-0.5">🔒</span>
                <div>
                    <p class="font-semibold text-amber-300">Catálogo Normativo Protegido</p>
                    <p class="mt-0.5 text-amber-200/80">
                        Los Estados Físicos controlan directamente los KPIs de <strong>Estado Crítico</strong> y <strong>Deterioro Interanual</strong> del Dashboard. Por seguridad, no se permite crear, renombrar ni eliminar estados libremente desde esta pantalla.
                    </p>
                </div>
            </div>

            <!-- Aviso especial para Denominaciones -->
            <div x-show="tabActivo === 'denominaciones'" x-cloak
                class="bg-blue-950/40 border border-blue-500/30 text-blue-200 rounded-xl px-4 py-3 text-xs flex items-start gap-3">
                <span class="text-base leading-none mt-0.5">ℹ️</span>
                <div>
                    <p class="font-semibold text-blue-300">Catálogo Derivado del Padrón Maestro</p>
                    <p class="mt-0.5 text-blue-200/80">
                        Las denominaciones se obtienen directamente de los activos registrados. Renombrar o fusionar una denominación actualiza masivamente todos los bienes asociados y registra la acción en la bitácora de trazabilidad.
                    </p>
                </div>
            </div>

            <!-- Barra de Búsqueda y Filtros -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                <div class="flex flex-wrap items-center gap-3 flex-1">
                    <div class="relative flex-1 max-w-md">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">🔍</span>
                        <input type="text" x-model="busqueda"
                            placeholder="Buscar por nombre..."
                            class="w-full bg-[#12141c] border border-gray-700 text-white rounded-xl pl-9 pr-8 py-2 text-sm outline-none focus:ring-2 focus:ring-blue-500">
                        <button type="button" x-show="busqueda.length > 0" @click="busqueda = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-white text-xs font-bold cursor-pointer">✕</button>
                    </div>

                    <!-- Filtro por Marca solo en Modelos -->
                    <template x-if="tabActivo === 'modelos'">
                        <select x-model="filtroMarca"
                            class="bg-[#12141c] border border-gray-700 text-white rounded-xl px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Todas las marcas</option>
                            @foreach($marcas as $m)
                                <option value="{{ $m->mar_id }}">{{ $m->mar_nombre }}</option>
                            @endforeach
                        </select>
                    </template>

                    <!-- Toggle Solo Sin Uso -->
                    <label x-show="tabActual().permiteFiltroSinUso"
                        class="inline-flex items-center gap-2 text-xs font-medium text-gray-300 bg-[#12141c] border border-gray-700 px-3 py-2 rounded-xl cursor-pointer select-none">
                        <input type="checkbox" x-model="soloSinUso" class="rounded border-gray-600 text-blue-600 focus:ring-blue-500">
                        <span>Solo sin uso (0)</span>
                        <span class="bg-amber-500/15 text-amber-400 border border-amber-500/30 px-1.5 py-0.5 rounded-md text-[10px] font-bold"
                              x-text="contarSinUso()"></span>
                    </label>
                </div>

                <div class="text-xs text-gray-400 shrink-0">
                    Mostrando <span class="font-bold text-white" x-text="itemsFiltrados().length"></span>
                    de <span class="font-bold text-white" x-text="datos[tabActivo].length"></span> registros
                </div>
            </div>
        </div>

        <!-- Tabla Principal -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#161922] border-b border-gray-800 text-[11px] font-bold uppercase tracking-wider text-gray-400">
                        <th class="py-3.5 px-5">Nombre / Descripción</th>
                        <th class="py-3.5 px-4" x-show="tabActivo === 'ubicaciones'">Código</th>
                        <th class="py-3.5 px-4" x-show="tabActivo === 'marcas'">Modelos</th>
                        <th class="py-3.5 px-4" x-show="tabActivo === 'modelos'">Marca</th>
                        <th class="py-3.5 px-4" x-show="tabActivo === 'estados'">Clasificación KPI</th>
                        <th class="py-3.5 px-4 text-center">Activos Vinculados</th>
                        <th class="py-3.5 px-5 text-right" x-show="tabActivo !== 'estados'">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800 text-sm">
                    <template x-for="item in itemsFiltrados()" :key="tabActivo + '-' + (item.id ?? item.nombre)">
                        <tr class="hover:bg-[#161922]/60 transition">
                            <!-- Nombre -->
                            <td class="py-3 px-5 font-medium text-white max-w-md">
                                <span class="block truncate" :title="item.nombre" x-text="item.nombre"></span>
                            </td>

                            <!-- Código (Ubicaciones) -->
                            <td class="py-3 px-4 text-xs text-gray-400 font-mono" x-show="tabActivo === 'ubicaciones'" x-text="item.extra"></td>

                            <!-- Modelos vinculados (Marcas) -->
                            <td class="py-3 px-4 text-xs text-gray-300" x-show="tabActivo === 'marcas'">
                                <span class="bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 px-2.5 py-1 rounded-full font-semibold"
                                      x-text="item.modelos_count + (item.modelos_count === 1 ? ' modelo' : ' modelos')"></span>
                            </td>

                            <!-- Marca padre (Modelos) -->
                            <td class="py-3 px-4 text-xs" x-show="tabActivo === 'modelos'">
                                <span class="bg-[#12141c] text-gray-300 border border-gray-700 px-2.5 py-1 rounded-lg font-medium"
                                      x-text="item.mar_nombre"></span>
                            </td>

                            <!-- Clasificación KPI (Estados) -->
                            <td class="py-3 px-4 text-xs" x-show="tabActivo === 'estados'">
                                <span :class="item.kpi_clase"
                                      class="border px-2.5 py-1 rounded-full font-semibold"
                                      x-text="item.kpi_label"></span>
                            </td>

                            <!-- Contador de Activos -->
                            <td class="py-3 px-4 text-center">
                                <span :class="item.usos > 0
                                        ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'
                                        : 'bg-amber-500/15 text-amber-400 border-amber-500/30'"
                                      class="inline-flex items-center gap-1 border px-2.5 py-1 rounded-full text-xs font-bold"
                                      x-text="item.usos + (item.usos === 1 ? ' activo' : ' activos')"></span>
                            </td>

                            <!-- Acciones -->
                            <td class="py-3 px-5 text-right" x-show="tabActivo !== 'estados'">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <!-- Editar -->
                                    <button type="button" @click="abrirEditar(item)"
                                        class="bg-blue-500/10 text-blue-400 hover:bg-blue-600 hover:text-white border border-blue-500/20 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer"
                                        title="Renombrar elemento">
                                        ✏️ Editar
                                    </button>

                                    <!-- Fusionar -->
                                    <button type="button"
                                        x-show="datos[tabActivo].length > 1"
                                        @click="abrirFusionar(item)"
                                        class="bg-purple-500/10 text-purple-300 hover:bg-purple-600 hover:text-white border border-purple-500/20 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer"
                                        title="Unificar este duplicado dentro de otro elemento">
                                        🔀 Fusionar
                                    </button>

                                    <!-- Eliminar (solo si 0 usos) -->
                                    <template x-if="tabActivo !== 'denominaciones'">
                                        <button type="button"
                                            :disabled="!item.puede_eliminar"
                                            @click="item.puede_eliminar && abrirEliminar(item)"
                                            :class="item.puede_eliminar
                                                ? 'bg-red-500/10 text-red-400 hover:bg-red-600 hover:text-white border-red-500/20 cursor-pointer'
                                                : 'bg-gray-800/40 text-gray-600 border-gray-800 cursor-not-allowed'"
                                            :title="item.puede_eliminar ? 'Eliminar registro sin uso' : 'En uso: usa Fusionar para reasignar antes de eliminar'"
                                            class="border px-2.5 py-1.5 rounded-lg text-xs font-semibold transition">
                                            🗑️
                                        </button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </template>

                    <!-- Estado vacío -->
                    <tr x-show="itemsFiltrados().length === 0">
                        <td colspan="6" class="py-12 text-center text-gray-400 text-sm">
                            No se encontraron registros con los filtros actuales.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================= MODAL EDICIÓN ================= -->
    <div id="modalEditarCatalogo" x-show="modalEditar.abierto" x-cloak
        @keydown.escape.window="modalEditar.abierto = false"
        class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div @click.outside="modalEditar.abierto = false"
            class="bg-[#161922] border border-gray-800 rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-800 flex justify-between items-center bg-[#1e2330]">
                <h3 class="text-base font-bold text-white flex items-center gap-2">
                    <span>✏️ Editar</span>
                    <span class="text-blue-400" x-text="tabActual().singular"></span>
                </h3>
                <button type="button" @click="modalEditar.abierto = false" class="text-gray-400 hover:text-white text-xl font-bold cursor-pointer">&times;</button>
            </div>

            <form action="{{ route('admin.catalogos.update') }}" method="POST" class="p-6 space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="tipo_catalogo" :value="modalEditar.tipo">
                <input type="hidden" name="tab" :value="tabActivo">
                <input type="hidden" name="id" :value="modalEditar.id ?? ''">
                <input type="hidden" name="viejo_nombre" :value="modalEditar.viejoNombre">

                <!-- Advertencia de actualización masiva en Denominaciones -->
                <div x-show="modalEditar.tipo === 'denominacion'"
                    class="bg-amber-950/50 border border-amber-500/40 text-amber-200 rounded-xl p-3 text-xs">
                    <strong>Atención:</strong> Este cambio modificará masivamente
                    <strong class="text-amber-300" x-text="modalEditar.usos"></strong> activo(s) del padrón maestro y quedará registrado en la bitácora.
                </div>

                <!-- Selector de Marca si se edita un Modelo -->
                <div x-show="modalEditar.tipo === 'modelo'">
                    <label class="block text-xs font-semibold text-gray-400 mb-1 uppercase">Marca Asociada</label>
                    <select name="mar_id" x-model="modalEditar.marId" :required="modalEditar.tipo === 'modelo'"
                        class="bg-[#12141c] border border-gray-700 text-white rounded-lg p-2.5 w-full text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                        <option value="">Selecciona marca...</option>
                        @foreach($marcas as $m)
                            <option value="{{ $m->mar_id }}">{{ $m->mar_nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-400 mb-1 uppercase">Nuevo Nombre / Descripción</label>
                    <input type="text" name="nombre" x-model="modalEditar.nombre" required
                        class="bg-[#12141c] border border-gray-700 text-white rounded-lg p-2.5 w-full text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-800">
                    <button type="button" @click="modalEditar.abierto = false"
                        class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white rounded-lg text-sm font-medium transition cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg text-sm font-medium transition shadow-md cursor-pointer">
                        Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL FUSIONAR DUPLICADOS ================= -->
    <div id="modalFusionarCatalogo" x-show="modalFusionar.abierto" x-cloak
        @keydown.escape.window="modalFusionar.abierto = false"
        class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div @click.outside="modalFusionar.abierto = false"
            class="bg-[#161922] border border-gray-800 rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-800 flex justify-between items-center bg-[#1e2330]">
                <h3 class="text-base font-bold text-white flex items-center gap-2">
                    <span>🔀 Fusionar</span>
                    <span class="text-purple-400" x-text="tabActual().singular"></span>
                </h3>
                <button type="button" @click="modalFusionar.abierto = false" class="text-gray-400 hover:text-white text-xl font-bold cursor-pointer">&times;</button>
            </div>

            <form action="{{ route('admin.catalogos.merge') }}" method="POST" class="p-6 space-y-4">
                @csrf
                <input type="hidden" name="tipo_catalogo" :value="modalFusionar.tipo">
                <input type="hidden" name="tab" :value="tabActivo">
                <input type="hidden" name="origen_id" :value="modalFusionar.origenId ?? ''">
                <input type="hidden" name="origen_nombre" :value="modalFusionar.origenNombre">

                <div class="bg-[#12141c] border border-gray-800 rounded-xl p-3.5 text-xs space-y-1">
                    <p class="text-gray-400 uppercase font-semibold text-[10px]">Registro duplicado a absorber y eliminar</p>
                    <p class="text-white font-bold text-sm" x-text="modalFusionar.origenLabel"></p>
                    <p class="text-amber-400">
                        Se reasignarán <strong x-text="modalFusionar.usos"></strong> activo(s) vinculados al registro destino.
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-400 mb-1 uppercase">Conservar e integrar dentro de:</label>
                    <template x-if="modalFusionar.tipo !== 'denominacion'">
                        <select name="destino_id" x-model="modalFusionar.destinoId" required
                            class="bg-[#12141c] border border-gray-700 text-white rounded-lg p-2.5 w-full text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <option value="">Selecciona registro destino...</option>
                            <template x-for="op in opcionesFusion()" :key="op.id">
                                <option :value="op.id" x-text="(op.label || op.nombre) + ' (' + op.usos + ' activos)'"></option>
                            </template>
                        </select>
                    </template>
                    <template x-if="modalFusionar.tipo === 'denominacion'">
                        <select name="destino_nombre" x-model="modalFusionar.destinoNombre" required
                            class="bg-[#12141c] border border-gray-700 text-white rounded-lg p-2.5 w-full text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <option value="">Selecciona denominación destino...</option>
                            <template x-for="op in opcionesFusion()" :key="op.nombre">
                                <option :value="op.nombre" x-text="op.nombre + ' (' + op.usos + ' activos)'"></option>
                            </template>
                        </select>
                    </template>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-800">
                    <button type="button" @click="modalFusionar.abierto = false"
                        class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white rounded-lg text-sm font-medium transition cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white rounded-lg text-sm font-medium transition shadow-md cursor-pointer">
                        Confirmar Fusión
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL ELIMINAR SIN USO ================= -->
    <div id="modalEliminarCatalogo" x-show="modalEliminar.abierto" x-cloak
        @keydown.escape.window="modalEliminar.abierto = false"
        class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div @click.outside="modalEliminar.abierto = false"
            class="bg-[#161922] border border-gray-800 rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-800 flex justify-between items-center bg-[#1e2330]">
                <h3 class="text-base font-bold text-white flex items-center gap-2">🗑️ Eliminar Registro Sin Uso</h3>
                <button type="button" @click="modalEliminar.abierto = false" class="text-gray-400 hover:text-white text-xl font-bold cursor-pointer">&times;</button>
            </div>

            <form action="{{ route('admin.catalogos.destroy') }}" method="POST" class="p-6 space-y-4">
                @csrf
                @method('DELETE')
                <input type="hidden" name="tipo_catalogo" :value="modalEliminar.tipo">
                <input type="hidden" name="tab" :value="tabActivo">
                <input type="hidden" name="id" :value="modalEliminar.id ?? ''">

                <p class="text-sm text-gray-300">
                    ¿Seguro que deseas eliminar permanentemente
                    <strong class="text-white" x-text="modalEliminar.nombre"></strong>?
                </p>
                <p class="text-xs text-gray-400">
                    Este elemento tiene <strong>0 activos asociados</strong>, por lo que su eliminación no afectará ningún bien ni registro histórico.
                </p>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-800">
                    <button type="button" @click="modalEliminar.abierto = false"
                        class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white rounded-lg text-sm font-medium transition cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-red-600 hover:bg-red-500 text-white rounded-lg text-sm font-medium transition shadow-md cursor-pointer">
                        Sí, Eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    [x-cloak] { display: none !important; }
</style>

<script>
    function catalogosManager(datosIniciales, tabInicial) {
        return {
            datos: datosIniciales,
            tabActivo: tabInicial || 'ubicaciones',
            busqueda: '',
            soloSinUso: false,
            filtroMarca: '',

            tabs: [
                {
                    key: 'ubicaciones',
                    tipo: 'ubicacion',
                    icon: '📍',
                    label: 'Ubicaciones',
                    titulo: 'Ubicaciones Físicas',
                    singular: 'Ubicación',
                    descripcion: 'Ambientes, oficinas y laboratorios donde se constatan los activos.',
                    placeholder: 'Nueva ubicación...',
                    permiteCrear: true,
                    permiteFiltroSinUso: true,
                    protegido: false,
                },
                {
                    key: 'marcas',
                    tipo: 'marca',
                    icon: '🏷️',
                    label: 'Marcas',
                    titulo: 'Marcas / Fabricantes',
                    singular: 'Marca',
                    descripcion: 'Fabricantes comerciales vinculados a los modelos de los equipos.',
                    placeholder: 'Nueva marca...',
                    permiteCrear: true,
                    permiteFiltroSinUso: true,
                    protegido: false,
                },
                {
                    key: 'modelos',
                    tipo: 'modelo',
                    icon: '🧩',
                    label: 'Modelos',
                    titulo: 'Modelos por Marca',
                    singular: 'Modelo',
                    descripcion: 'Modelos específicos asociados a cada marca del padrón maestro.',
                    placeholder: 'Nuevo modelo...',
                    permiteCrear: true,
                    permiteFiltroSinUso: true,
                    protegido: false,
                },
                {
                    key: 'clasificadores',
                    tipo: 'tipo',
                    icon: '📦',
                    label: 'Clasificadores',
                    titulo: 'Tipos / Clasificadores',
                    singular: 'Clasificador',
                    descripcion: 'Categorías patrimoniales utilizadas en filtros y reportes.',
                    placeholder: 'Nuevo clasificador...',
                    permiteCrear: true,
                    permiteFiltroSinUso: true,
                    protegido: false,
                },
                {
                    key: 'colores',
                    tipo: 'color',
                    icon: '🎨',
                    label: 'Colores',
                    titulo: 'Colores',
                    singular: 'Color',
                    descripcion: 'Colores predominantes asignados a los bienes patrimoniales.',
                    placeholder: 'Nuevo color...',
                    permiteCrear: true,
                    permiteFiltroSinUso: true,
                    protegido: false,
                },
                {
                    key: 'denominaciones',
                    tipo: 'denominacion',
                    icon: '📋',
                    label: 'Denominaciones',
                    titulo: 'Denominaciones del Padrón',
                    singular: 'Denominación',
                    descripcion: 'Nombres oficiales distintos presentes en el padrón maestro.',
                    placeholder: '',
                    permiteCrear: false,
                    permiteFiltroSinUso: false,
                    protegido: false,
                },
                {
                    key: 'estados',
                    tipo: 'estado',
                    icon: '🛡️',
                    label: 'Estados Físicos',
                    titulo: 'Estados Físicos (Normativo)',
                    singular: 'Estado Físico',
                    descripcion: 'Catálogo controlado que alimenta los indicadores de estado crítico y deterioro.',
                    placeholder: '',
                    permiteCrear: false,
                    permiteFiltroSinUso: false,
                    protegido: true,
                },
            ],

            modalEditar: {
                abierto: false,
                tipo: '',
                id: null,
                nombre: '',
                viejoNombre: '',
                marId: '',
                usos: 0,
            },

            modalFusionar: {
                abierto: false,
                tipo: '',
                origenId: null,
                origenNombre: '',
                origenLabel: '',
                destinoId: '',
                destinoNombre: '',
                usos: 0,
            },

            modalEliminar: {
                abierto: false,
                tipo: '',
                id: null,
                nombre: '',
            },

            tabActual() {
                return this.tabs.find(t => t.key === this.tabActivo) || this.tabs[0];
            },

            cambiarTab(key) {
                this.tabActivo = key;
                this.busqueda = '';
                this.soloSinUso = false;
                this.filtroMarca = '';
                const url = new URL(window.location);
                url.searchParams.set('tab', key);
                window.history.replaceState({}, '', url);
            },

            contarSinUso() {
                return (this.datos[this.tabActivo] || []).filter(i => i.usos === 0).length;
            },

            itemsFiltrados() {
                const lista = this.datos[this.tabActivo] || [];
                const q = this.busqueda.trim().toLowerCase();

                return lista.filter(item => {
                    if (this.soloSinUso && item.usos > 0) return false;
                    if (this.tabActivo === 'modelos' && this.filtroMarca && String(item.mar_id) !== String(this.filtroMarca)) {
                        return false;
                    }
                    if (!q) return true;
                    const texto = (item.nombre + ' ' + (item.mar_nombre || '') + ' ' + (item.extra || '')).toLowerCase();
                    return texto.includes(q);
                });
            },

            opcionesFusion() {
                const lista = this.datos[this.tabActivo] || [];
                if (this.modalFusionar.tipo === 'denominacion') {
                    return lista.filter(i => i.nombre !== this.modalFusionar.origenNombre);
                }
                return lista.filter(i => i.id !== this.modalFusionar.origenId);
            },

            abrirEditar(item) {
                this.modalEditar = {
                    abierto: true,
                    tipo: this.tabActual().tipo,
                    id: item.id,
                    nombre: item.nombre,
                    viejoNombre: item.nombre,
                    marId: item.mar_id || '',
                    usos: item.usos || 0,
                };
            },

            abrirFusionar(item) {
                this.modalFusionar = {
                    abierto: true,
                    tipo: this.tabActual().tipo,
                    origenId: item.id,
                    origenNombre: item.nombre,
                    origenLabel: item.label || item.nombre,
                    destinoId: '',
                    destinoNombre: '',
                    usos: item.usos || 0,
                };
            },

            abrirEliminar(item) {
                this.modalEliminar = {
                    abierto: true,
                    tipo: this.tabActual().tipo,
                    id: item.id,
                    nombre: item.label || item.nombre,
                };
            },
        };
    }
</script>
@endsection
