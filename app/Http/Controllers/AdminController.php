<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Barryvdh\DomPDF\Facade\Pdf;

class AdminController extends Controller
{
    /**
     * Normaliza un texto a mayúsculas colapsando espacios múltiples.
     */
    private function normalizarTexto(?string $valor): string
    {
        $limpio = preg_replace('/\s+/u', ' ', trim((string) $valor));

        return mb_strtoupper($limpio ?? '', 'UTF-8');
    }

    /**
     * Determina si una ubicación representa un ambiente físico válido.
     */
    private function esUbicacionValida(?string $ubicacion): bool
    {
        $ubiNorm = $this->normalizarTexto($ubicacion);

        $invalidas = [
            '',
            '-',
            'N/A',
            'NA',
            'NINGUNA',
            'NINGUNO',
            'SIN UBICACION',
            'SIN UBICACIÓN',
            'NO ENCONTRADO',
            'NO LOCALIZADO',
            'PENDIENTE',
            'FALTANTE',
            'DESCONOCIDA',
            'DESCONOCIDO',
        ];

        return !in_array($ubiNorm, $invalidas, true);
    }

    /**
     * Calcula constatado_actual ('CENSADO' | 'NO ENCONTRADO') de forma estricta y normalizada.
     */
    private function calcularConstatadoActual(?string $constatadoRaw, ?string $ubicacionRaw, ?string $estadoRaw): string
    {
        $constatadoNorm = $this->normalizarTexto($constatadoRaw);
        $estadoNorm = $this->normalizarTexto($estadoRaw);

        $valoresNoConstatados = [
            'NO ENCONTRADO',
            'NO LOCALIZADO',
            'PENDIENTE',
            'FALTANTE',
            'NO CENSADO',
            'SIN CONSTATAR',
            'NO',
        ];

        if (in_array($constatadoNorm, $valoresNoConstatados, true)) {
            return 'NO ENCONTRADO';
        }

        if (!$this->esUbicacionValida($ubicacionRaw)) {
            return 'NO ENCONTRADO';
        }

        $estadosInvalidos = [
            '',
            '-',
            'N/A',
            'NA',
            'SIN ESTADO',
            'NO ENCONTRADO',
            'NO LOCALIZADO',
            'PENDIENTE',
            'FALTANTE',
        ];

        if (in_array($estadoNorm, $estadosInvalidos, true)) {
            return 'NO ENCONTRADO';
        }

        return 'CENSADO';
    }

    /**
     * Busca o crea una ubicación ignorando diferencias de mayúsculas y espacios extra.
     *
     * @return array{0: int|null, 1: string}
     */
    private function buscarOCrearUbicacion(?string $ubicacionRaw): array
    {
        if (!$this->esUbicacionValida($ubicacionRaw)) {
            return [null, ''];
        }

        $ubiNorm = $this->normalizarTexto($ubicacionRaw);

        $ubicacion = DB::table('bd_ubicaciones')
            ->whereRaw("REGEXP_REPLACE(UPPER(TRIM(ubi_nombre)), '\\s+', ' ', 'g') = ?", [$ubiNorm])
            ->first();

        $ubiId = $ubicacion
            ? (int) $ubicacion->ubi_id
            : (int) DB::table('bd_ubicaciones')->insertGetId([
                'ubi_nombre' => $ubiNorm,
                'ubi_codigo' => uniqid('U-'),
            ], 'ubi_id');

        return [$ubiId, $ubiNorm];
    }

    /**
     * Obtiene el registro previo de censo en bd_censo_campo para un activo,
     * priorizando períodos anteriores al año actual o el último censo registrado.
     */
    private function buscarRegistroCensoPrevio(int $actId, int $anioActual): ?object
    {
        $previoAnterior = DB::table('bd_censo_campo as cc')
            ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
            ->join('bd_periodos_fiscales as p', 'ce.per_id', '=', 'p.per_id')
            ->leftJoin('bd_ubicaciones as u', 'cc.ubi_id', '=', 'u.ubi_id')
            ->where('cc.act_id', $actId)
            ->where('p.per_anio', '<', $anioActual)
            ->orderBy('p.per_anio', 'desc')
            ->orderBy('ce.cer_fecha', 'desc')
            ->orderBy('cc.cdc_id', 'desc')
            ->select('cc.cdc_id', 'cc.cer_id', 'cc.ubi_id', 'u.ubi_nombre')
            ->first();

        if ($previoAnterior) {
            return $previoAnterior;
        }

        return DB::table('bd_censo_campo as cc')
            ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
            ->join('bd_periodos_fiscales as p', 'ce.per_id', '=', 'p.per_id')
            ->leftJoin('bd_ubicaciones as u', 'cc.ubi_id', '=', 'u.ubi_id')
            ->where('cc.act_id', $actId)
            ->orderBy('p.per_anio', 'desc')
            ->orderBy('ce.cer_fecha', 'desc')
            ->orderBy('cc.cdc_id', 'desc')
            ->select('cc.cdc_id', 'cc.cer_id', 'cc.ubi_id', 'u.ubi_nombre')
            ->first();
    }

    /**
     * Calcula alerta_movimiento ('NUEVO REGISTRO' | 'REUBICADO' | 'SIN VARIACIÓN').
     */
    private function calcularAlertaMovimiento(
        ?object $activoExistente,
        ?object $registroPrevio,
        ?int $ubiIdActual,
        string $ubicacionActualNorm = ''
    ): string {
        if (!$activoExistente || !$registroPrevio) {
            return 'NUEVO REGISTRO';
        }

        if ($ubiIdActual === null) {
            return 'SIN VARIACIÓN';
        }

        if ($registroPrevio->ubi_id === null) {
            return 'REUBICADO';
        }

        if ((int) $ubiIdActual !== (int) $registroPrevio->ubi_id) {
            $ubiPrevNorm = $this->normalizarTexto($registroPrevio->ubi_nombre ?? '');
            if ($ubiPrevNorm !== '' && $ubicacionActualNorm !== '' && $ubiPrevNorm === $ubicacionActualNorm) {
                return 'SIN VARIACIÓN';
            }

            return 'REUBICADO';
        }

        return 'SIN VARIACIÓN';
    }

    public function index(Request $request)
    {
        // 1. Obtener los períodos fiscales
        $periodos = DB::table('bd_periodos_fiscales')->orderBy('per_anio', 'desc')->get();

        // Período seleccionado
        $periodoSeleccionado = $request->input('periodo');
        if (!$periodoSeleccionado) {
            $periodoActivo = $periodos->where('per_cerrado', 0)->first();
            $periodoSeleccionado = $periodoActivo ? $periodoActivo->per_id : ($periodos->first()->per_id ?? 1);
        }

        $periodoActualObj = $periodos->where('per_id', $periodoSeleccionado)->first();
        $anioSeleccionado = $periodoActualObj ? $periodoActualObj->per_anio : date('Y');

        // 2. Obtener catálogos
        try {
            $ubicaciones = DB::table('bd_ubicaciones')->orderBy('ubi_nombre')->get();
            $colores = DB::table('col_colores')->orderBy('col_nombre')->get();
            $modelos = DB::table('mod_modelos')->orderBy('mod_nombre')->get();
            $clasificadores = DB::table('sla_clasificadores')->orderBy('cla_descripcion')->get();
            $marcas = DB::table('mar_marcas')->orderBy('mar_nombre')->get();
            $estados = DB::table('bd_estados_fisicos')->orderBy('est_nombre')->get();
        } catch (\Exception $e) {
            $ubicaciones = $colores = $modelos = $clasificadores = $marcas = $estados = collect([]);
        }

        // 3. Consulta base para la tabla principal
        $query = DB::table('v_bd_tabla_master')->where('anio_auditoria', $anioSeleccionado);

        if ($request->filled('buscar')) {
            $busqueda = trim($request->input('buscar'));
            $palabras = explode(' ', $busqueda);

            $query->where(function ($q) use ($palabras) {
                foreach ($palabras as $palabra) {
                    if (empty(trim($palabra))) {
                        continue;
                    }

                    $q->where(function ($subQ) use ($palabra) {
                        $subQ->where('codigo_patrimonial', 'ILIKE', "%{$palabra}%")
                            ->orWhere('denominacion', 'ILIKE', "%{$palabra}%")
                            ->orWhere('serie', 'ILIKE', "%{$palabra}%")
                            ->orWhere('marca', 'ILIKE', "%{$palabra}%")
                            ->orWhere('modelo', 'ILIKE', "%{$palabra}%");
                    });
                }
            });
        }

        if ($request->filled('ubicacion')) {
            $query->where('ubicacion', $request->input('ubicacion'));
        }

        if ($request->filled('estado')) {
            $estadoFiltro = $this->normalizarTexto($request->input('estado'));
            if ($estadoFiltro === 'MALO') {
                $query->whereRaw("UPPER(TRIM(estado)) IN ('MALO', 'DETERIORADO', 'BAJA', 'INOPERATIVO')");
            } else {
                $query->whereRaw("UPPER(TRIM(estado)) = ?", [$estadoFiltro]);
            }
        }

        if ($request->filled('alerta')) {
            $alertaVal = $this->normalizarTexto($request->input('alerta'));
            if (in_array($alertaVal, ['ALTA NUEVA', 'NUEVO REGISTRO'], true)) {
                $query->whereRaw("UPPER(TRIM(alerta_movimiento)) IN ('NUEVO REGISTRO', 'ALTA NUEVA')");
            } else {
                $query->whereRaw("UPPER(TRIM(alerta_movimiento)) = ?", [$alertaVal]);
            }
        }

        if ($request->filled('constatado')) {
            $constatadoVal = $this->normalizarTexto($request->input('constatado'));
            if ($constatadoVal === 'FALTANTES') {
                $query->whereRaw("COALESCE(UPPER(TRIM(constatado_actual)), 'NO ENCONTRADO') IN ('NO ENCONTRADO', 'NO LOCALIZADO', 'PENDIENTE')");
            } else {
                $query->whereRaw("COALESCE(UPPER(TRIM(constatado_actual)), 'NO ENCONTRADO') = ?", [$constatadoVal]);
            }
        }

        $registrosVista = $query->orderBy('codigo_patrimonial', 'asc')->paginate(15)->withQueryString();

        // 4. Indicadores Clave (KPIs)
        $basePeriodo = DB::table('v_bd_tabla_master')
            ->where('anio_auditoria', $anioSeleccionado);

        $totalActivos = (clone $basePeriodo)->count();

        $verificados = (clone $basePeriodo)
            ->whereRaw("UPPER(TRIM(constatado_actual)) = 'CENSADO'")
            ->count();

        $pendientes = $totalActivos - $verificados;
        $porcentajeAvance = $totalActivos > 0 ? round(($verificados / $totalActivos) * 100, 1) : 0;

        $noLocalizados = (clone $basePeriodo)
            ->whereRaw("COALESCE(UPPER(TRIM(constatado_actual)), 'NO ENCONTRADO') IN ('NO ENCONTRADO', 'NO LOCALIZADO', 'PENDIENTE')")
            ->count();

        $alertasMovimiento = (clone $basePeriodo)
            ->whereRaw("UPPER(TRIM(alerta_movimiento)) IN ('REUBICADO', 'NUEVO REGISTRO', 'ALTA NUEVA')")
            ->count();

        $reubicados = (clone $basePeriodo)
            ->whereRaw("UPPER(TRIM(alerta_movimiento)) = 'REUBICADO'")
            ->count();

        $altasNuevas = (clone $basePeriodo)
            ->whereRaw("UPPER(TRIM(alerta_movimiento)) IN ('NUEVO REGISTRO', 'ALTA NUEVA')")
            ->count();

        $estadoCritico = (clone $basePeriodo)
            ->whereRaw("UPPER(TRIM(estado)) IN ('MALO', 'DETERIORADO', 'BAJA', 'INOPERATIVO')")
            ->count();

        // 5. Gráfico de Ubicaciones (Consulta optimizada)
        $ubicacionesStats = DB::table('v_bd_tabla_master')
            ->where('anio_auditoria', $anioSeleccionado)
            ->select(
                'ubicacion',
                DB::raw('COUNT(*) as total_activos'),
                DB::raw("SUM(CASE WHEN UPPER(TRIM(constatado_actual)) = 'CENSADO' THEN 1 ELSE 0 END) as verificados")
            )
            ->groupBy('ubicacion')
            ->orderBy('total_activos', 'desc')
            ->limit(10)
            ->get();

        $chartUbiLabels = [];
        $chartUbiVerificados = [];
        $chartUbiPendientes = [];

        foreach ($ubicacionesStats as $stat) {
            $chartUbiLabels[] = $stat->ubicacion ?: 'SIN UBICACIÓN';
            $chartUbiVerificados[] = (int) $stat->verificados;
            $chartUbiPendientes[] = (int) $stat->total_activos - (int) $stat->verificados;
        }

        // Gráfico de Estados Físicos
        $estadosFisicos = DB::table('v_bd_tabla_master')
            ->where('anio_auditoria', $anioSeleccionado)
            ->select('estado', DB::raw('count(*) as total'))
            ->groupBy('estado')
            ->get();

        $chartEstLabels = $estadosFisicos->pluck('estado');
        $chartEstData = $estadosFisicos->pluck('total');

        // 6. Gráfico: Distribución por Tipo de Activo
        $tiposActivos = DB::table('v_bd_tabla_master')
            ->where('anio_auditoria', $anioSeleccionado)
            ->whereNotNull('tipo')
            ->where('tipo', '!=', '')
            ->select('tipo', DB::raw('COUNT(*) as total'))
            ->groupBy('tipo')
            ->orderBy('total', 'desc')
            ->limit(7)
            ->get();

        $chartTipoLabels = $tiposActivos->pluck('tipo')->toArray();
        $chartTipoData = $tiposActivos->pluck('total')->toArray();

        // 7. Deterioro interanual comparando contra el período anterior
        $deterioro = 0;
        $anioAnterior = (int) $anioSeleccionado - 1;
        $estadosActuales = DB::table('v_bd_tabla_master')
            ->where('anio_auditoria', $anioSeleccionado)
            ->whereNotNull('estado')
            ->pluck('estado', 'codigo_patrimonial');

        if ($estadosActuales->isNotEmpty()) {
            $estadosAnteriores = DB::table('v_bd_tabla_master')
                ->where('anio_auditoria', $anioAnterior)
                ->whereNotNull('estado')
                ->pluck('estado', 'codigo_patrimonial');

            if ($estadosAnteriores->isNotEmpty()) {
                $rangoEstado = function (?string $est): int {
                    $e = $this->normalizarTexto($est);
                    return match (true) {
                        str_contains($e, 'BUEN') => 1,
                        str_contains($e, 'REGULAR') => 2,
                        str_contains($e, 'MUY MAL') => 4,
                        str_contains($e, 'MAL') => 3,
                        str_contains($e, 'CHATARRA'), str_contains($e, 'RAEE'), str_contains($e, 'BAJA') => 5,
                        default => 0,
                    };
                };

                $comparados = 0;
                $empeorados = 0;
                foreach ($estadosActuales as $cod => $estAct) {
                    if (!isset($estadosAnteriores[$cod])) {
                        continue;
                    }
                    $rAct = $rangoEstado($estAct);
                    $rAnt = $rangoEstado($estadosAnteriores[$cod]);
                    if ($rAct > 0 && $rAnt > 0) {
                        $comparados++;
                        if ($rAct > $rAnt) {
                            $empeorados++;
                        }
                    }
                }
                if ($comparados > 0) {
                    $deterioro = round(($empeorados / $comparados) * 100, 1);
                }
            }
        }

        // Retorno a la vista
        return view('admin.dashboard', compact(
            'periodos',
            'periodoSeleccionado',
            'ubicaciones',
            'registrosVista',
            'totalActivos',
            'verificados',
            'pendientes',
            'noLocalizados',
            'alertasMovimiento',
            'reubicados',
            'altasNuevas',
            'estadoCritico',
            'porcentajeAvance',
            'deterioro',
            'chartUbiLabels',
            'chartUbiVerificados',
            'chartUbiPendientes',
            'chartEstLabels',
            'chartEstData',
            'chartTipoLabels',
            'chartTipoData',
            'colores',
            'modelos',
            'clasificadores',
            'marcas',
            'estados'
        ));
    }

    /**
     * Resuelve el mod_id apropiado sin mutar modelos compartidos por otros activos.
     */
    private function resolveMarcaModelo(?int $marId, ?int $modId, ?int $fallbackModId = null): ?int
    {
        if ($marId) {
            if ($modId) {
                $modelo = DB::table('mod_modelos')->where('mod_id', $modId)->first();
                if ($modelo && (int) $modelo->mar_id === $marId) {
                    return $modId;
                }
                $nombreMod = $modelo ? $modelo->mod_nombre : 'SIN MODELO';
            } else {
                $nombreMod = 'SIN MODELO';
            }

            $existente = DB::table('mod_modelos')
                ->where('mar_id', $marId)
                ->where('mod_nombre', 'ILIKE', $nombreMod)
                ->first();

            return $existente
                ? $existente->mod_id
                : DB::table('mod_modelos')->insertGetId([
                    'mod_nombre' => $nombreMod,
                    'mar_id' => $marId,
                ], 'mod_id');
        }

        return $modId ?: $fallbackModId;
    }

    /**
     * Sincroniza los datos desde el Web App de Google Sheets hacia la tabla Staging.
     */
    public function jalarDataDeSheets()
    {
        $urlGoogleScript = env('GOOGLE_SHEETS_WEBAPP_URL');

        if (!$urlGoogleScript) {
            return back()->with('error', 'La URL de Google Sheets no está configurada en el archivo .env.');
        }

        DB::beginTransaction();
        try {
            $response = Http::withoutVerifying()->timeout(60)->get($urlGoogleScript);

            if (!$response->successful()) {
                throw new \Exception('No se pudo establecer conexión con Google Sheets.');
            }

            $items = $response->json();

            if (!is_array($items)) {
                throw new \Exception('La respuesta de Google Sheets no tiene un formato JSON válido.');
            }

            if (isset($items['status']) && $items['status'] === 'error') {
                throw new \Exception('Error en Apps Script: ' . ($items['message'] ?? 'Error desconocido'));
            }

            if (isset($items['data']) && is_array($items['data'])) {
                $items = $items['data'];
            }

            foreach ($items as $item) {
                if (!is_array($item) || empty($item['codigo'])) {
                    continue;
                }

                $codigo = $this->normalizarTexto((string) $item['codigo']);
                if ($codigo === '') {
                    continue;
                }

                $orden = (isset($item['orden']) && trim((string) $item['orden']) !== '')
                    ? (int) $item['orden']
                    : null;

                $denominacion = $this->normalizarTexto($item['denominacion'] ?? '') ?: 'SIN DENOMINACION';
                $marca = $this->normalizarTexto($item['marca'] ?? '');
                $modelo = $this->normalizarTexto($item['modelo'] ?? '');
                $tipo = $this->normalizarTexto($item['tipo'] ?? '');
                $color = $this->normalizarTexto($item['color'] ?? '');
                $serie = $this->normalizarTexto($item['serie'] ?? '');
                $dimensiones = $this->normalizarTexto($item['dimensiones'] ?? '') ?: 'SIN DIMENSIONES';
                $fechaCenso = !empty($item['fecha']) ? trim((string) $item['fecha']) : now()->toDateString();
                $anioAuditoria = !empty($item['anio_auditoria']) ? (int) $item['anio_auditoria'] : (int) date('Y', strtotime($fechaCenso));
                $estado = $this->normalizarTexto($item['estado'] ?? '') ?: 'SIN ESTADO';
                $ubicacionRaw = $item['ubicacion'] ?? '';
                $ubicacion = $this->esUbicacionValida($ubicacionRaw)
                    ? $this->normalizarTexto($ubicacionRaw)
                    : 'SIN UBICACIÓN';
                $dniAuditor = $this->normalizarTexto($item['dni_auditor'] ?? '') ?: 'SISTEMA';

                // Resolución del estado de constatación dentro del sistema
                $constatado = $this->calcularConstatadoActual(
                    $item['constatado'] ?? $item['constatado_actual'] ?? null,
                    $ubicacionRaw,
                    $item['estado'] ?? null
                );

                // Valor base coherente en staging; el cálculo definitivo se realiza en aprobarLote()
                $alerta = $this->normalizarTexto($item['alerta_movimiento'] ?? '') ?: 'SIN VARIACIÓN';
                if (!in_array($alerta, ['NUEVO REGISTRO', 'REUBICADO', 'SIN VARIACIÓN'], true)) {
                    $alerta = $alerta === 'ALTA NUEVA' ? 'NUEVO REGISTRO' : 'SIN VARIACIÓN';
                }

                DB::table('bd_staging_censo')->insert([
                    'stg_orden' => $orden,
                    'codigo_patrimonial' => $codigo,
                    'denominacion' => $denominacion,
                    'marca' => $marca,
                    'modelo' => $modelo,
                    'tipo' => $tipo,
                    'color' => $color,
                    'serie' => $serie,
                    'dimensiones' => $dimensiones,
                    'fecha_censo' => $fechaCenso,
                    'anio_auditoria' => $anioAuditoria,
                    'estado' => $estado,
                    'constatado_actual' => $constatado,
                    'alerta_movimiento' => $alerta,
                    'ubicacion' => $ubicacion,
                    'dni_auditor' => $dniAuditor,
                    'creado_en' => now(),
                ]);
            }

            DB::commit();
            return back()->with('success', '¡Sincronización desde Google Sheets completada con éxito!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al sincronizar con Google Sheets: ' . $e->getMessage());
        }
    }

    /**
     * Aprueba masivamente los registros pendientes de Staging hacia el Padrón Maestro,
     * calculando constatado_actual y alerta_movimiento desde la base de datos.
     */
    public function aprobarLote()
    {
        try {
            DB::beginTransaction();

            $registros = DB::table('bd_staging_censo')->orderBy('stg_id', 'asc')->get();

            if ($registros->isEmpty()) {
                DB::rollBack();
                return back()->with('error', 'No hay datos en el lote para aprobar.');
            }

            $cacheCensos = [];

            foreach ($registros as $reg) {
                $codigo = $this->normalizarTexto($reg->codigo_patrimonial);
                if ($codigo === '') {
                    continue;
                }

                $anio = !empty($reg->anio_auditoria)
                    ? (int) $reg->anio_auditoria
                    : (int) date('Y', strtotime($reg->fecha_censo ?? now()));

                if (!isset($cacheCensos[$anio])) {
                    $periodo = DB::table('bd_periodos_fiscales')->where('per_anio', $anio)->first();

                    $per_id = $periodo ? $periodo->per_id : DB::table('bd_periodos_fiscales')->insertGetId([
                        'per_anio' => $anio,
                        'per_cerrado' => 0,
                    ], 'per_id');

                    $censo = DB::table('cen_censos')->where('per_id', $per_id)->first();

                    $cer_id = $censo ? $censo->cer_id : DB::table('cen_censos')->insertGetId([
                        'per_id' => $per_id,
                        'cer_fecha' => $reg->fecha_censo ?? now()->toDateString(),
                        'cer_observaciones' => "Censo importado de $anio",
                    ], 'cer_id');

                    $cacheCensos[$anio] = $cer_id;
                }

                $cer_id = $cacheCensos[$anio];

                $mar_nombre = $this->normalizarTexto($reg->marca) ?: 'SIN MARCA';
                $marca = DB::table('mar_marcas')->where('mar_nombre', 'ILIKE', $mar_nombre)->first();
                $mar_id = $marca ? $marca->mar_id : DB::table('mar_marcas')->insertGetId(['mar_nombre' => $mar_nombre], 'mar_id');

                $mod_nombre = $this->normalizarTexto($reg->modelo) ?: 'SIN MODELO';
                $modelo = DB::table('mod_modelos')->where('mod_nombre', 'ILIKE', $mod_nombre)->where('mar_id', $mar_id)->first();
                $mod_id = $modelo ? $modelo->mod_id : DB::table('mod_modelos')->insertGetId(['mod_nombre' => $mod_nombre, 'mar_id' => $mar_id], 'mod_id');

                $col_nombre = $this->normalizarTexto($reg->color) ?: 'SIN COLOR';
                $color = DB::table('col_colores')->where('col_nombre', 'ILIKE', $col_nombre)->first();
                $col_id = $color ? $color->col_id : DB::table('col_colores')->insertGetId(['col_nombre' => $col_nombre], 'col_id');

                $cla_nombre = $this->normalizarTexto($reg->tipo) ?: 'SIN TIPO';
                $clasificador = DB::table('sla_clasificadores')->where('cla_descripcion', 'ILIKE', $cla_nombre)->first();
                $cla_id = $clasificador ? $clasificador->cla_id : DB::table('sla_clasificadores')->insertGetId(['cla_descripcion' => $cla_nombre], 'cla_id');

                [$ubi_id, $ubi_nombre_norm] = $this->buscarOCrearUbicacion($reg->ubicacion);

                $est_nombre = $this->normalizarTexto($reg->estado) ?: 'SIN ESTADO';
                $estado = DB::table('bd_estados_fisicos')->where('est_nombre', 'ILIKE', $est_nombre)->first();
                $est_id = $estado ? $estado->est_id : DB::table('bd_estados_fisicos')->insertGetId(['est_nombre' => $est_nombre], 'est_id');

                // Consultar estado previo del activo antes de hacer updateOrInsert
                $activoPrevio = DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->first();
                $censoPrevio = $activoPrevio
                    ? $this->buscarRegistroCensoPrevio((int) $activoPrevio->act_id, $anio)
                    : null;

                // Calcular constatado_actual y alerta_movimiento en el sistema
                $constatadoActual = $this->calcularConstatadoActual(
                    $reg->constatado_actual,
                    $reg->ubicacion,
                    $reg->estado
                );
                $alertaMovimiento = $this->calcularAlertaMovimiento(
                    $activoPrevio,
                    $censoPrevio,
                    $ubi_id,
                    $ubi_nombre_norm
                );

                $datosMaestro = [
                    'act_denominacion' => $this->normalizarTexto($reg->denominacion) ?: 'SIN DENOMINACION',
                    'act_serie' => $this->normalizarTexto($reg->serie) ?: 'SIN SERIE',
                    'act_dimensiones' => $this->normalizarTexto($reg->dimensiones) ?: 'SIN DIMENSIONES',
                    'mod_id' => $mod_id,
                    'col_id' => $col_id,
                    'cla_id' => $cla_id,
                    'updated_at' => now(),
                ];
                if ($reg->stg_orden !== null) {
                    $datosMaestro['act_orden'] = $reg->stg_orden;
                }

                DB::table('bd_activos_maestro')->updateOrInsert(
                    ['act_codigo' => $codigo],
                    $datosMaestro
                );

                $activo = DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->first();

                DB::table('bd_censo_campo')->updateOrInsert(
                    ['cer_id' => $cer_id, 'act_id' => $activo->act_id],
                    [
                        'est_id' => $est_id,
                        'ubi_id' => $ubi_id,
                        'cdk_estado_limpieza' => $constatadoActual,
                        'cdk_etiqueta_estado' => $alertaMovimiento,
                    ]
                );
            }

            DB::table('bd_staging_censo')->truncate();

            DB::commit();
            return back()->with('success', '¡Lote aprobado, normalizado y enlazado exitosamente al periodo correspondiente!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al aprobar el lote: ' . $e->getMessage());
        }
    }

    /**
     * Cierra el período fiscal actual.
     */
    public function cerrarPeriodo(Request $request, $id)
    {
        try {
            $periodo = DB::table('bd_periodos_fiscales')->where('per_id', $id)->first();

            if (!$periodo) {
                return back()->with('error', 'El período no existe.');
            }

            if ($periodo->per_cerrado == 1) {
                return back()->with('error', 'Acción denegada: Este período ya fue cerrado el ' . $periodo->per_fecha_cierre . ' y no puede modificarse.');
            }

            DB::table('bd_periodos_fiscales')
                ->where('per_id', $id)
                ->update([
                    'per_cerrado' => 1,
                    'per_fecha_cierre' => now()->toDateString(),
                ]);

            return back()->with('success', '¡El período ha sido cerrado definitivamente!');

        } catch (\Exception $e) {
            return back()->with('error', 'Error al cerrar el período: ' . $e->getMessage());
        }
    }

    /**
     * Actualiza un activo patrimonial y toda su información relacionada desde el modal del dashboard.
     */
    public function activosUpdate(Request $request, $codigo)
    {
        $request->validate([
            'denominacion' => 'required|string|max:255',
            'serie'        => 'nullable|string|max:100',
            'dimensiones'  => 'nullable|string|max:100',
            'mar_id'       => 'nullable|integer',
            'mod_id'       => 'nullable|integer',
            'col_id'       => 'nullable|integer',
            'cla_id'       => 'nullable|integer',
            'est_id'       => 'nullable|integer',
            'ubi_id'       => 'nullable|integer',
            'per_id'       => 'nullable|integer',
        ]);

        try {
            DB::beginTransaction();

            $codigoNormalizado = $this->normalizarTexto($codigo);
            $activo = DB::table('bd_activos_maestro')->where('act_codigo', $codigoNormalizado)->first()
                ?? DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->first();

            if (!$activo) {
                DB::rollBack();
                return back()->with('error', "No se encontró el activo con código {$codigo}.");
            }

            // 1. Resolver Marca -> Modelo sin alterar registros compartidos en mod_modelos
            $marId = $request->filled('mar_id') ? (int) $request->input('mar_id') : null;
            $modInput = $request->filled('mod_id') ? (int) $request->input('mod_id') : null;
            $modId = $this->resolveMarcaModelo($marId, $modInput, $activo->mod_id);

            // 2. Actualizar datos maestros en bd_activos_maestro
            DB::table('bd_activos_maestro')
                ->where('act_id', $activo->act_id)
                ->update([
                    'act_denominacion' => $this->normalizarTexto($request->input('denominacion')),
                    'act_serie'        => $request->filled('serie') ? $this->normalizarTexto($request->input('serie')) : 'SIN SERIE',
                    'act_dimensiones'  => $request->filled('dimensiones') ? $this->normalizarTexto($request->input('dimensiones')) : 'SIN DIMENSIONES',
                    'mod_id'           => $modId,
                    'col_id'           => $request->filled('col_id') ? (int) $request->input('col_id') : $activo->col_id,
                    'cla_id'           => $request->filled('cla_id') ? (int) $request->input('cla_id') : $activo->cla_id,
                    'updated_at'       => now(),
                ]);

            // 3. Actualizar datos de ubicación, estado físico y constatación en bd_censo_campo
            $datosCenso = [];
            if ($request->filled('est_id')) {
                $datosCenso['est_id'] = (int) $request->input('est_id');
            }
            if ($request->filled('ubi_id')) {
                $datosCenso['ubi_id'] = (int) $request->input('ubi_id');
            }
            if ($request->filled('constatado_actual')) {
                $constatadoNorm = $this->normalizarTexto($request->input('constatado_actual'));
                $datosCenso['cdk_estado_limpieza'] = in_array($constatadoNorm, ['NO LOCALIZADO', 'PENDIENTE', 'FALTANTE'], true)
                    ? 'NO ENCONTRADO'
                    : $constatadoNorm;
            }
            if ($request->filled('alerta_movimiento')) {
                $alertaNorm = $this->normalizarTexto($request->input('alerta_movimiento'));
                $datosCenso['cdk_etiqueta_estado'] = $alertaNorm === 'ALTA NUEVA' ? 'NUEVO REGISTRO' : $alertaNorm;
            }

            if (!empty($datosCenso)) {
                $cerId = null;
                if ($request->filled('per_id')) {
                    $cerId = DB::table('cen_censos')
                        ->where('per_id', (int) $request->input('per_id'))
                        ->value('cer_id');
                }

                if ($cerId) {
                    DB::table('bd_censo_campo')->updateOrInsert(
                        ['cer_id' => $cerId, 'act_id' => $activo->act_id],
                        $datosCenso
                    );
                } else {
                    DB::table('bd_censo_campo')
                        ->where('act_id', $activo->act_id)
                        ->update($datosCenso);
                }
            }

            // 4. Registrar la modificación completa en la bitácora de trazabilidad
            DB::table('aud_bitacora_trazabilidad')->insert([
                'act_id'      => $activo->act_id,
                'usu_id'      => auth()->id() ?? 1,
                'aud_accion'  => 'ACTUALIZACION INTEGRAL',
                'aud_detalle' => "Actualización completa del activo {$activo->act_codigo} (Denominación, Serie, Catálogos y Estado/Ubicación).",
                'created_at'  => now(),
            ]);

            DB::commit();
            return back()->with('success', "¡Activo {$activo->act_codigo} y todos sus datos relacionados fueron actualizados correctamente!");

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al actualizar el activo: ' . $e->getMessage());
        }
    }

    /**
     * Registra un activo patrimonial individual de forma manual.
     */
    public function activosStore(Request $request)
    {
        if ($request->filled('codigo_patrimonial')) {
            $request->merge([
                'codigo_patrimonial' => $this->normalizarTexto((string) $request->input('codigo_patrimonial')),
            ]);
        }

        $request->validate([
            'codigo_patrimonial' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9\/\-]+$/',
                'unique:bd_activos_maestro,act_codigo',
            ],
            'denominacion' => 'required|string|max:255',
            'mar_id' => 'nullable|integer',
            'mod_id' => 'nullable|integer',
            'col_id' => 'nullable|integer',
            'cla_id' => 'nullable|integer',
            'ubi_id' => 'nullable|integer',
            'est_id' => 'nullable|integer',
            'serie' => 'nullable|string|max:100',
            'dimensiones' => 'nullable|string|max:100',
        ]);

        try {
            DB::beginTransaction();

            $codigo = $this->normalizarTexto($request->input('codigo_patrimonial'));
            $marId = $request->filled('mar_id') ? (int) $request->input('mar_id') : null;
            $modInput = $request->filled('mod_id') ? (int) $request->input('mod_id') : null;
            $modId = $this->resolveMarcaModelo($marId, $modInput);

            $act_id = DB::table('bd_activos_maestro')->insertGetId([
                'act_codigo' => $codigo,
                'act_denominacion' => $this->normalizarTexto($request->input('denominacion')),
                'act_serie' => $request->filled('serie') ? $this->normalizarTexto($request->input('serie')) : 'SIN SERIE',
                'act_dimensiones' => $request->filled('dimensiones') ? $this->normalizarTexto($request->input('dimensiones')) : 'SIN DIMENSIONES',
                'mod_id' => $modId,
                'col_id' => $request->filled('col_id') ? (int) $request->input('col_id') : null,
                'cla_id' => $request->filled('cla_id') ? (int) $request->input('cla_id') : null,
                'act_es_temporal' => (int) $request->input('es_temporal', 0),
                'created_at' => now(),
                'updated_at' => now(),
            ], 'act_id');

            DB::table('aud_bitacora_trazabilidad')->insert([
                'act_id' => $act_id,
                'usu_id' => auth()->id() ?? 1,
                'aud_accion' => 'CREACION MANUAL',
                'aud_detalle' => "Ingreso manual del activo patrimonial {$codigo}",
                'created_at' => now(),
            ]);

            $periodo = DB::table('bd_periodos_fiscales')->where('per_cerrado', 0)->orderBy('per_anio', 'desc')->first();

            if ($periodo) {
                $censo = DB::table('cen_censos')->where('per_id', $periodo->per_id)->first();

                $cer_id = $censo ? $censo->cer_id : DB::table('cen_censos')->insertGetId([
                    'per_id' => $periodo->per_id,
                    'cer_fecha' => now()->toDateString(),
                    'cer_observaciones' => 'Generado por ingreso manual',
                ], 'cer_id');

                $estId = $request->filled('est_id') ? (int) $request->input('est_id') : null;
                $ubiId = $request->filled('ubi_id') ? (int) $request->input('ubi_id') : null;

                $ubiNombre = $ubiId ? DB::table('bd_ubicaciones')->where('ubi_id', $ubiId)->value('ubi_nombre') : null;
                $estNombre = $estId ? DB::table('bd_estados_fisicos')->where('est_id', $estId)->value('est_nombre') : null;

                $constatado = $this->calcularConstatadoActual(null, $ubiNombre, $estNombre);

                DB::table('bd_censo_campo')->insert([
                    'cer_id' => $cer_id,
                    'act_id' => $act_id,
                    'est_id' => $estId,
                    'ubi_id' => $ubiId,
                    'cdk_estado_limpieza' => $constatado,
                    'cdk_etiqueta_estado' => 'NUEVO REGISTRO',
                ]);
            }

            DB::commit();
            return back()->with('success', "¡Activo {$codigo} registrado y vinculado al censo exitosamente!");

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al registrar el activo: ' . $e->getMessage());
        }
    }

    /**
     * Muestra el panel de gestión de usuarios.
     */
    public function usuariosIndex()
    {
        $usuarios = DB::table('bd_usuarios')
            ->join('bd_roles', 'bd_usuarios.rol_id', '=', 'bd_roles.rol_id')
            ->select('bd_usuarios.*', 'bd_roles.rol_nombre')
            ->paginate(10);

        $roles = DB::table('bd_roles')->get()->unique('rol_nombre');

        return view('admin.usuarios', compact('usuarios', 'roles'));
    }

    public function usuariosStore(Request $request)
    {
        $dni = $request->input('dni') ?? $request->input('usu_dni');
        $nombres = $request->input('nombres') ?? $request->input('usu_nombres');
        $apellidos = $request->input('apellidos') ?? $request->input('usu_apellidos');
        $correo = $request->input('correo') ?? $request->input('usu_correo');

        $request->merge([
            'usu_dni' => $dni,
            'usu_nombres' => $nombres,
            'usu_apellidos' => $apellidos,
            'usu_correo' => $correo,
        ]);

        $request->validate([
            'usu_dni' => 'required|string|max:20|unique:bd_usuarios,usu_dni',
            'usu_nombres' => 'required|string|max:100',
            'usu_apellidos' => 'required|string|max:100',
            'usu_correo' => 'required|email|max:150|unique:bd_usuarios,usu_correo',
            'password' => 'required|string|min:4',
            'rol_id' => 'required|integer|exists:bd_roles,rol_id',
        ]);

        try {
            DB::table('bd_usuarios')->insert([
                'usu_dni' => trim($dni),
                'usu_nombres' => trim($nombres),
                'usu_apellidos' => trim($apellidos),
                'usu_correo' => trim($correo),
                'password' => bcrypt($request->input('password')),
                'rol_id' => (int) $request->input('rol_id'),
                'usu_activo' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return back()->with('success', '¡Usuario registrado correctamente!');

        } catch (\Exception $e) {
            return back()->with('error', 'Error al registrar el usuario: ' . $e->getMessage());
        }
    }

    /**
     * Actualiza un usuario existente en la base de datos.
     */
    public function usuariosUpdate(Request $request, $id)
    {
        $dni = $request->input('dni') ?? $request->input('usu_dni');
        $nombres = $request->input('nombres') ?? $request->input('usu_nombres');
        $apellidos = $request->input('apellidos') ?? $request->input('usu_apellidos');
        $correo = $request->input('correo') ?? $request->input('usu_correo');

        $request->merge([
            'usu_dni' => $dni,
            'usu_nombres' => $nombres,
            'usu_apellidos' => $apellidos,
            'usu_correo' => $correo,
        ]);

        $request->validate([
            'usu_dni' => "required|string|max:20|unique:bd_usuarios,usu_dni,{$id},usu_id",
            'usu_nombres' => 'required|string|max:100',
            'usu_apellidos' => 'required|string|max:100',
            'usu_correo' => "required|email|max:150|unique:bd_usuarios,usu_correo,{$id},usu_id",
            'password' => 'nullable|string|min:4',
            'rol_id' => 'required|integer|exists:bd_roles,rol_id',
        ]);

        try {
            $datosActualizacion = [
                'usu_dni' => trim($dni),
                'usu_nombres' => trim($nombres),
                'usu_apellidos' => trim($apellidos),
                'usu_correo' => trim($correo),
                'rol_id' => (int) $request->input('rol_id'),
                'updated_at' => now(),
            ];

            if (!auth()->check() || auth()->id() != $id) {
                $datosActualizacion['usu_activo'] = $request->has('usu_activo') ? 1 : 0;
            }

            if ($request->filled('password')) {
                $datosActualizacion['password'] = bcrypt($request->input('password'));
            }

            DB::table('bd_usuarios')
                ->where('usu_id', $id)
                ->update($datosActualizacion);

            return back()->with('success', '¡Usuario actualizado correctamente!');

        } catch (\Exception $e) {
            return back()->with('error', 'Error al actualizar el usuario: ' . $e->getMessage());
        }
    }

    /**
     * Alterna el estado de un usuario (Activar / Desactivar).
     */
    public function usuariosDestroy($id)
    {
        try {
            if (auth()->check() && auth()->id() == $id) {
                return back()->with('error', 'No puedes cambiar el estado de tu propia cuenta mientras estás en sesión.');
            }

            $usuario = DB::table('bd_usuarios')->where('usu_id', $id)->first();

            if (!$usuario) {
                return back()->with('error', 'Usuario no encontrado.');
            }

            $nuevoEstado = $usuario->usu_activo == 1 ? 0 : 1;
            $mensaje = $nuevoEstado == 1 ? '¡Usuario reactivado correctamente!' : '¡Usuario desactivado correctamente!';

            DB::table('bd_usuarios')
                ->where('usu_id', $id)
                ->update(['usu_activo' => $nuevoEstado]);

            return back()->with('success', $mensaje);

        } catch (\Exception $e) {
            return back()->with('error', 'Error al cambiar el estado del usuario: ' . $e->getMessage());
        }
    }

    /**
     * Determina la pestaña de destino en Catálogos según el tipo de catálogo.
     */
    private function resolverTabCatalogo(?string $tipo, ?string $tabSolicitado = null): string
    {
        $tabsValidos = ['ubicaciones', 'marcas', 'modelos', 'clasificadores', 'colores', 'denominaciones', 'estados'];
        if ($tabSolicitado && in_array($tabSolicitado, $tabsValidos, true)) {
            return $tabSolicitado;
        }

        return match ($tipo) {
            'ubicacion' => 'ubicaciones',
            'marca' => 'marcas',
            'modelo' => 'modelos',
            'tipo' => 'clasificadores',
            'color' => 'colores',
            'denominacion' => 'denominaciones',
            'estado' => 'estados',
            default => 'ubicaciones',
        };
    }

    /**
     * Muestra el panel de gestión de catálogos con conteo real de activos vinculados.
     */
    public function catalogosIndex(Request $request)
    {
        $tabActivo = $this->resolverTabCatalogo(null, $request->query('tab'));

        $ubicaciones = DB::table('bd_ubicaciones as u')
            ->leftJoin('bd_censo_campo as cc', 'u.ubi_id', '=', 'cc.ubi_id')
            ->select(
                'u.ubi_id',
                'u.ubi_codigo',
                'u.ubi_nombre',
                DB::raw('COUNT(DISTINCT cc.act_id) as usos'),
                DB::raw('COUNT(cc.cdc_id) as registros_censo')
            )
            ->groupBy('u.ubi_id', 'u.ubi_codigo', 'u.ubi_nombre')
            ->orderBy('u.ubi_nombre')
            ->get();

        $marcas = DB::table('mar_marcas as m')
            ->leftJoin('mod_modelos as mo', 'm.mar_id', '=', 'mo.mar_id')
            ->leftJoin('bd_activos_maestro as a', 'mo.mod_id', '=', 'a.mod_id')
            ->select(
                'm.mar_id',
                'm.mar_nombre',
                DB::raw('COUNT(DISTINCT mo.mod_id) as modelos_count'),
                DB::raw('COUNT(DISTINCT a.act_id) as usos')
            )
            ->groupBy('m.mar_id', 'm.mar_nombre')
            ->orderBy('m.mar_nombre')
            ->get();

        $modelos = DB::table('mod_modelos as mo')
            ->leftJoin('mar_marcas as m', 'mo.mar_id', '=', 'm.mar_id')
            ->leftJoin('bd_activos_maestro as a', 'mo.mod_id', '=', 'a.mod_id')
            ->select(
                'mo.mod_id',
                'mo.mod_nombre',
                'mo.mar_id',
                DB::raw("COALESCE(m.mar_nombre, 'SIN MARCA') as mar_nombre"),
                DB::raw('COUNT(a.act_id) as usos')
            )
            ->groupBy('mo.mod_id', 'mo.mod_nombre', 'mo.mar_id', 'm.mar_nombre')
            ->orderBy('mar_nombre')
            ->orderBy('mo.mod_nombre')
            ->get();

        $clasificadores = DB::table('sla_clasificadores as c')
            ->leftJoin('bd_activos_maestro as a', 'c.cla_id', '=', 'a.cla_id')
            ->select(
                'c.cla_id',
                'c.cla_descripcion',
                DB::raw('COUNT(a.act_id) as usos')
            )
            ->groupBy('c.cla_id', 'c.cla_descripcion')
            ->orderBy('c.cla_descripcion')
            ->get();

        $colores = DB::table('col_colores as c')
            ->leftJoin('bd_activos_maestro as a', 'c.col_id', '=', 'a.col_id')
            ->select(
                'c.col_id',
                'c.col_nombre',
                DB::raw('COUNT(a.act_id) as usos')
            )
            ->groupBy('c.col_id', 'c.col_nombre')
            ->orderBy('c.col_nombre')
            ->get();

        $denominaciones = DB::table('bd_activos_maestro')
            ->select(
                'act_denominacion as nombre',
                DB::raw('COUNT(*) as usos')
            )
            ->groupBy('act_denominacion')
            ->orderBy('act_denominacion')
            ->get();

        $estados = DB::table('bd_estados_fisicos as e')
            ->leftJoin('bd_censo_campo as cc', 'e.est_id', '=', 'cc.est_id')
            ->select(
                'e.est_id',
                'e.est_nombre',
                DB::raw('COUNT(DISTINCT cc.act_id) as usos')
            )
            ->groupBy('e.est_id', 'e.est_nombre')
            ->orderBy('e.est_nombre')
            ->get();

        return view('admin.catalogos', compact(
            'tabActivo',
            'ubicaciones',
            'marcas',
            'modelos',
            'clasificadores',
            'colores',
            'denominaciones',
            'estados'
        ));
    }

    /**
     * Actualiza el nombre de un elemento del catálogo existente.
     */
    public function catalogosUpdate(Request $request)
    {
        $tipo = $request->input('tipo_catalogo');
        $id = $request->input('id');
        $tab = $this->resolverTabCatalogo($tipo, $request->input('tab'));
        $nuevoNombre = $this->normalizarTexto($request->input('nombre'));

        if ($tipo === 'estado') {
            return redirect()->route('admin.catalogos', ['tab' => 'estados'])
                ->with('error', 'Los Estados Físicos son un catálogo normativo protegido porque controlan los KPIs de estado crítico y deterioro.');
        }

        if (empty($nuevoNombre)) {
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'El nombre no puede estar vacío.');
        }

        try {
            if ($tipo === 'denominacion') {
                $viejoNombre = $request->input('viejo_nombre');
                if (empty($viejoNombre)) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', 'Falta la denominación original a actualizar.');
                }
                if ($this->normalizarTexto($viejoNombre) === $nuevoNombre && $viejoNombre === $nuevoNombre) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', 'La nueva denominación es idéntica a la actual.');
                }

                DB::beginTransaction();
                $actIds = DB::table('bd_activos_maestro')
                    ->where('act_denominacion', $viejoNombre)
                    ->pluck('act_id');

                $afectados = DB::table('bd_activos_maestro')
                    ->where('act_denominacion', $viejoNombre)
                    ->update(['act_denominacion' => $nuevoNombre, 'updated_at' => now()]);

                if ($actIds->isNotEmpty()) {
                    $ahora = now();
                    $usuId = auth()->id() ?? 1;
                    $logs = $actIds->map(fn ($actId) => [
                        'act_id' => $actId,
                        'usu_id' => $usuId,
                        'aud_accion' => 'RENOMBRADO MASIVO DENOMINACION',
                        'aud_detalle' => "Denominación actualizada desde Catálogos: '{$viejoNombre}' -> '{$nuevoNombre}'.",
                        'created_at' => $ahora,
                    ])->all();

                    foreach (array_chunk($logs, 200) as $lote) {
                        DB::table('aud_bitacora_trazabilidad')->insert($lote);
                    }
                }
                DB::commit();

                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('success', "¡Denominación actualizada en {$afectados} activo(s) y registrada en bitácora!");
            }

            if ($tipo === 'marca') {
                $duplicado = DB::table('mar_marcas')
                    ->where('mar_nombre', 'ILIKE', $nuevoNombre)
                    ->where('mar_id', '!=', $id)
                    ->exists();
                if ($duplicado) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "Ya existe la marca '{$nuevoNombre}'. Si deseas unificarlas, usa el botón Fusionar.");
                }
                DB::table('mar_marcas')->where('mar_id', $id)->update(['mar_nombre' => $nuevoNombre]);
            } elseif ($tipo === 'modelo') {
                $marId = $request->filled('mar_id') ? (int) $request->input('mar_id') : null;
                if (!$marId || !DB::table('mar_marcas')->where('mar_id', $marId)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', 'Debes seleccionar una marca válida para el modelo.');
                }
                $duplicado = DB::table('mod_modelos')
                    ->where('mar_id', $marId)
                    ->where('mod_nombre', 'ILIKE', $nuevoNombre)
                    ->where('mod_id', '!=', $id)
                    ->exists();
                if ($duplicado) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "Ya existe el modelo '{$nuevoNombre}' en esa marca. Si deseas unificarlos, usa el botón Fusionar.");
                }
                DB::table('mod_modelos')->where('mod_id', $id)->update([
                    'mod_nombre' => $nuevoNombre,
                    'mar_id' => $marId,
                ]);
            } elseif ($tipo === 'color') {
                $duplicado = DB::table('col_colores')
                    ->where('col_nombre', 'ILIKE', $nuevoNombre)
                    ->where('col_id', '!=', $id)
                    ->exists();
                if ($duplicado) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "Ya existe el color '{$nuevoNombre}'. Si deseas unificarlos, usa el botón Fusionar.");
                }
                DB::table('col_colores')->where('col_id', $id)->update(['col_nombre' => $nuevoNombre]);
            } elseif ($tipo === 'tipo') {
                $duplicado = DB::table('sla_clasificadores')
                    ->where('cla_descripcion', 'ILIKE', $nuevoNombre)
                    ->where('cla_id', '!=', $id)
                    ->exists();
                if ($duplicado) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "Ya existe el clasificador '{$nuevoNombre}'. Si deseas unificarlos, usa el botón Fusionar.");
                }
                DB::table('sla_clasificadores')->where('cla_id', $id)->update(['cla_descripcion' => $nuevoNombre]);
            } elseif ($tipo === 'ubicacion') {
                $duplicado = DB::table('bd_ubicaciones')
                    ->where('ubi_nombre', 'ILIKE', $nuevoNombre)
                    ->where('ubi_id', '!=', $id)
                    ->exists();
                if ($duplicado) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "Ya existe la ubicación '{$nuevoNombre}'. Si deseas unificarlas, usa el botón Fusionar.");
                }
                DB::table('bd_ubicaciones')->where('ubi_id', $id)->update(['ubi_nombre' => $nuevoNombre]);
            } else {
                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('error', 'Tipo de catálogo no válido.');
            }

            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('success', '¡Registro actualizado exitosamente!');
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'Error al actualizar: ' . $e->getMessage());
        }
    }

    /**
     * Guarda un nuevo registro en el catálogo correspondiente.
     */
    public function catalogosStore(Request $request)
    {
        $tipo = $request->input('tipo_catalogo');
        $tab = $this->resolverTabCatalogo($tipo, $request->input('tab'));
        $nombre = $this->normalizarTexto($request->input('nombre'));

        if ($tipo === 'estado') {
            return redirect()->route('admin.catalogos', ['tab' => 'estados'])
                ->with('error', 'Los Estados Físicos son un catálogo normativo protegido y no admiten creación libre.');
        }

        if (empty($nombre)) {
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'El nombre no puede estar vacío.');
        }

        try {
            if ($tipo === 'marca') {
                if (DB::table('mar_marcas')->where('mar_nombre', 'ILIKE', $nombre)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "La marca '{$nombre}' ya existe.");
                }
                DB::table('mar_marcas')->insert(['mar_nombre' => $nombre]);
            } elseif ($tipo === 'modelo') {
                $marId = $request->filled('mar_id') ? (int) $request->input('mar_id') : null;
                if (!$marId || !DB::table('mar_marcas')->where('mar_id', $marId)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', 'Debes seleccionar una marca válida para registrar el modelo.');
                }
                if (DB::table('mod_modelos')->where('mar_id', $marId)->where('mod_nombre', 'ILIKE', $nombre)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "El modelo '{$nombre}' ya existe para esa marca.");
                }
                DB::table('mod_modelos')->insert([
                    'mod_nombre' => $nombre,
                    'mar_id' => $marId,
                ]);
            } elseif ($tipo === 'color') {
                if (DB::table('col_colores')->where('col_nombre', 'ILIKE', $nombre)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "El color '{$nombre}' ya existe.");
                }
                DB::table('col_colores')->insert(['col_nombre' => $nombre]);
            } elseif ($tipo === 'tipo') {
                if (DB::table('sla_clasificadores')->where('cla_descripcion', 'ILIKE', $nombre)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "El clasificador '{$nombre}' ya existe.");
                }
                DB::table('sla_clasificadores')->insert(['cla_descripcion' => $nombre]);
            } elseif ($tipo === 'ubicacion') {
                if (DB::table('bd_ubicaciones')->where('ubi_nombre', 'ILIKE', $nombre)->exists()) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "La ubicación '{$nombre}' ya existe.");
                }
                DB::table('bd_ubicaciones')->insert([
                    'ubi_nombre' => $nombre,
                    'ubi_codigo' => uniqid('U-'),
                ]);
            } else {
                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('error', 'Tipo de catálogo no válido.');
            }

            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('success', '¡Nuevo registro agregado al catálogo exitosamente!');
        } catch (\Exception $e) {
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'Error al guardar el registro. Detalle: ' . $e->getMessage());
        }
    }

    /**
     * Fusiona un elemento duplicado del catálogo dentro de otro elemento destino.
     */
    public function catalogosMerge(Request $request)
    {
        $tipo = $request->input('tipo_catalogo');
        $tab = $this->resolverTabCatalogo($tipo, $request->input('tab'));

        if ($tipo === 'estado') {
            return redirect()->route('admin.catalogos', ['tab' => 'estados'])
                ->with('error', 'Los Estados Físicos son un catálogo normativo protegido.');
        }

        try {
            DB::beginTransaction();

            if ($tipo === 'denominacion') {
                $origen = (string) $request->input('origen_nombre', '');
                $destino = (string) $request->input('destino_nombre', '');

                if ($origen === '' || $destino === '' || $origen === $destino) {
                    DB::rollBack();
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', 'Debes seleccionar una denominación destino distinta a la original.');
                }

                $actIds = DB::table('bd_activos_maestro')
                    ->where('act_denominacion', $origen)
                    ->pluck('act_id');

                $afectados = DB::table('bd_activos_maestro')
                    ->where('act_denominacion', $origen)
                    ->update(['act_denominacion' => $destino, 'updated_at' => now()]);

                if ($actIds->isNotEmpty()) {
                    $ahora = now();
                    $usuId = auth()->id() ?? 1;
                    $logs = $actIds->map(fn ($actId) => [
                        'act_id' => $actId,
                        'usu_id' => $usuId,
                        'aud_accion' => 'FUSION DENOMINACION',
                        'aud_detalle' => "Denominación unificada desde Catálogos: '{$origen}' -> '{$destino}'.",
                        'created_at' => $ahora,
                    ])->all();

                    foreach (array_chunk($logs, 200) as $lote) {
                        DB::table('aud_bitacora_trazabilidad')->insert($lote);
                    }
                }

                DB::commit();
                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('success', "¡Denominaciones unificadas! Se actualizaron {$afectados} activo(s) hacia '{$destino}'.");
            }

            $origenId = (int) $request->input('origen_id');
            $destinoId = (int) $request->input('destino_id');

            if (!$origenId || !$destinoId || $origenId === $destinoId) {
                DB::rollBack();
                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('error', 'Debes seleccionar un registro destino distinto al origen.');
            }

            $reasignados = 0;

            if ($tipo === 'ubicacion') {
                $destino = DB::table('bd_ubicaciones')->where('ubi_id', $destinoId)->first();
                if (!$destino) {
                    throw new \Exception('La ubicación destino no existe.');
                }
                $reasignados = DB::table('bd_censo_campo')
                    ->where('ubi_id', $origenId)
                    ->update(['ubi_id' => $destinoId]);
                DB::table('bd_ubicaciones')->where('ubi_id', $origenId)->delete();
            } elseif ($tipo === 'marca') {
                $destino = DB::table('mar_marcas')->where('mar_id', $destinoId)->first();
                if (!$destino) {
                    throw new \Exception('La marca destino no existe.');
                }

                $modelosOrigen = DB::table('mod_modelos')->where('mar_id', $origenId)->get();
                foreach ($modelosOrigen as $modOrig) {
                    $modDestino = DB::table('mod_modelos')
                        ->where('mar_id', $destinoId)
                        ->where('mod_nombre', 'ILIKE', $modOrig->mod_nombre)
                        ->first();

                    if ($modDestino) {
                        $reasignados += DB::table('bd_activos_maestro')
                            ->where('mod_id', $modOrig->mod_id)
                            ->update(['mod_id' => $modDestino->mod_id, 'updated_at' => now()]);
                        DB::table('mod_modelos')->where('mod_id', $modOrig->mod_id)->delete();
                    } else {
                        DB::table('mod_modelos')
                            ->where('mod_id', $modOrig->mod_id)
                            ->update(['mar_id' => $destinoId]);
                        $reasignados += DB::table('bd_activos_maestro')
                            ->where('mod_id', $modOrig->mod_id)
                            ->count();
                    }
                }

                DB::table('mar_marcas')->where('mar_id', $origenId)->delete();
            } elseif ($tipo === 'modelo') {
                $destino = DB::table('mod_modelos')->where('mod_id', $destinoId)->first();
                if (!$destino) {
                    throw new \Exception('El modelo destino no existe.');
                }
                $reasignados = DB::table('bd_activos_maestro')
                    ->where('mod_id', $origenId)
                    ->update(['mod_id' => $destinoId, 'updated_at' => now()]);
                DB::table('mod_modelos')->where('mod_id', $origenId)->delete();
            } elseif ($tipo === 'tipo') {
                $destino = DB::table('sla_clasificadores')->where('cla_id', $destinoId)->first();
                if (!$destino) {
                    throw new \Exception('El clasificador destino no existe.');
                }
                $reasignados = DB::table('bd_activos_maestro')
                    ->where('cla_id', $origenId)
                    ->update(['cla_id' => $destinoId, 'updated_at' => now()]);
                DB::table('sla_clasificadores')->where('cla_id', $origenId)->delete();
            } elseif ($tipo === 'color') {
                $destino = DB::table('col_colores')->where('col_id', $destinoId)->first();
                if (!$destino) {
                    throw new \Exception('El color destino no existe.');
                }
                $reasignados = DB::table('bd_activos_maestro')
                    ->where('col_id', $origenId)
                    ->update(['col_id' => $destinoId, 'updated_at' => now()]);
                DB::table('col_colores')->where('col_id', $origenId)->delete();
            } else {
                DB::rollBack();
                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('error', 'Tipo de catálogo no válido para fusión.');
            }

            DB::commit();
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('success', "¡Fusión completada con éxito! Se unificaron {$reasignados} registro(s) vinculados y se eliminó el duplicado.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'Error al fusionar: ' . $e->getMessage());
        }
    }

    /**
     * Elimina un registro del catálogo únicamente si tiene 0 activos/dependencias asociadas.
     */
    public function catalogosDestroy(Request $request)
    {
        $tipo = $request->input('tipo_catalogo');
        $id = (int) $request->input('id');
        $tab = $this->resolverTabCatalogo($tipo, $request->input('tab'));

        if ($tipo === 'estado' || $tipo === 'denominacion') {
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'Este tipo de catálogo no admite eliminación directa.');
        }

        try {
            if ($tipo === 'ubicacion') {
                $usos = DB::table('bd_censo_campo')->where('ubi_id', $id)->count();
                if ($usos > 0) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "No se puede eliminar: tiene {$usos} registro(s) de censo asociados. Usa Fusionar si deseas reasignarlos.");
                }
                DB::table('bd_ubicaciones')->where('ubi_id', $id)->delete();
            } elseif ($tipo === 'marca') {
                $modelosCount = DB::table('mod_modelos')->where('mar_id', $id)->count();
                $usos = DB::table('bd_activos_maestro as a')
                    ->join('mod_modelos as mo', 'a.mod_id', '=', 'mo.mod_id')
                    ->where('mo.mar_id', $id)
                    ->count();
                if ($usos > 0 || $modelosCount > 0) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "No se puede eliminar la marca: tiene {$modelosCount} modelo(s) y {$usos} activo(s) asociados. Usa Fusionar o limpia sus modelos primero.");
                }
                DB::table('mar_marcas')->where('mar_id', $id)->delete();
            } elseif ($tipo === 'modelo') {
                $usos = DB::table('bd_activos_maestro')->where('mod_id', $id)->count();
                if ($usos > 0) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "No se puede eliminar: tiene {$usos} activo(s) asociados. Usa Fusionar si deseas reasignarlos.");
                }
                DB::table('mod_modelos')->where('mod_id', $id)->delete();
            } elseif ($tipo === 'tipo') {
                $usos = DB::table('bd_activos_maestro')->where('cla_id', $id)->count();
                if ($usos > 0) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "No se puede eliminar: tiene {$usos} activo(s) asociados. Usa Fusionar si deseas reasignarlos.");
                }
                DB::table('sla_clasificadores')->where('cla_id', $id)->delete();
            } elseif ($tipo === 'color') {
                $usos = DB::table('bd_activos_maestro')->where('col_id', $id)->count();
                if ($usos > 0) {
                    return redirect()->route('admin.catalogos', ['tab' => $tab])
                        ->with('error', "No se puede eliminar: tiene {$usos} activo(s) asociados. Usa Fusionar si deseas reasignarlos.");
                }
                DB::table('col_colores')->where('col_id', $id)->delete();
            } else {
                return redirect()->route('admin.catalogos', ['tab' => $tab])
                    ->with('error', 'Tipo de catálogo no válido.');
            }

            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('success', '¡Registro sin uso eliminado correctamente!');
        } catch (\Exception $e) {
            return redirect()->route('admin.catalogos', ['tab' => $tab])
                ->with('error', 'Error al eliminar: ' . $e->getMessage());
        }
    }

    /**
     * Muestra la interfaz de configuración de reportes.
     */
    public function reportesConfig(Request $request)
    {
        $periodos = DB::table('bd_periodos_fiscales')->orderBy('per_anio', 'desc')->get();
        $ubicaciones = DB::table('bd_ubicaciones')->orderBy('ubi_nombre')->get();
        $estados = DB::table('bd_estados_fisicos')->orderBy('est_nombre')->get();
        $clasificadores = DB::table('sla_clasificadores')->orderBy('cla_descripcion')->get();

        return view('admin.reportes_config', compact('periodos', 'ubicaciones', 'estados', 'clasificadores'));
    }

    /**
     * Construye la consulta filtrada y las columnas permitidas para reportes.
     */
    private function prepararDatosReporte(Request $request): array
    {
        $query = DB::table('v_bd_tabla_master');

        if ($request->filled('periodo')) {
            $anio = DB::table('bd_periodos_fiscales')->where('per_id', $request->input('periodo'))->value('per_anio');
            if ($anio !== null) {
                $query->where('anio_auditoria', $anio);
            }
        }
        if ($request->filled('ubicacion')) {
            $query->where('ubicacion', $request->input('ubicacion'));
        }
        if ($request->filled('estado')) {
            $query->whereRaw('UPPER(TRIM(estado)) = ?', [$this->normalizarTexto($request->input('estado'))]);
        }
        if ($request->filled('tipo')) {
            $query->where('tipo', $request->input('tipo'));
        }
        if ($request->filled('constatado')) {
            $constatadoVal = $this->normalizarTexto($request->input('constatado'));
            if ($constatadoVal === 'FALTANTES') {
                $query->whereRaw("COALESCE(UPPER(TRIM(constatado_actual)), 'NO ENCONTRADO') IN ('NO ENCONTRADO', 'NO LOCALIZADO', 'PENDIENTE')");
            } else {
                $query->whereRaw("COALESCE(UPPER(TRIM(constatado_actual)), 'NO ENCONTRADO') = ?", [$constatadoVal]);
            }
        }
        if ($request->filled('alerta')) {
            $alertaVal = $this->normalizarTexto($request->input('alerta'));
            if (in_array($alertaVal, ['ALTA NUEVA', 'NUEVO REGISTRO'], true)) {
                $query->whereRaw("UPPER(TRIM(alerta_movimiento)) IN ('NUEVO REGISTRO', 'ALTA NUEVA')");
            } else {
                $query->whereRaw('UPPER(TRIM(alerta_movimiento)) = ?', [$alertaVal]);
            }
        }

        $columnasPermitidas = [
            'codigo_patrimonial', 'denominacion', 'marca', 'modelo', 'serie',
            'color', 'tipo', 'dimensiones', 'ubicacion', 'estado',
            'constatado_actual', 'alerta_movimiento',
        ];
        $defaultCols = [
            'codigo_patrimonial', 'denominacion', 'marca', 'serie', 'ubicacion', 'estado', 'constatado_actual',
        ];

        $columnasInput = $request->input('columnas', $defaultCols);
        $columnasSeleccionadas = array_values(array_intersect(
            is_array($columnasInput) ? $columnasInput : $defaultCols,
            $columnasPermitidas
        ));
        if (empty($columnasSeleccionadas)) {
            $columnasSeleccionadas = $defaultCols;
        }

        $registros = $query->orderBy('codigo_patrimonial', 'asc')->get();

        return [$registros, $columnasSeleccionadas];
    }

    /**
     * Procesa los filtros y muestra la vista de impresión/PDF nativa o exporta a CSV.
     */
    public function reportesGenerar(Request $request)
    {
        [$registros, $columnasSeleccionadas] = $this->prepararDatosReporte($request);
        $formato = $request->input('formato', 'pantalla');

        if ($formato === 'excel') {
            $filename = "reporte_patrimonial_" . date('Y-m-d') . ".csv";
            $headers = [
                "Content-type"        => "text/csv; charset=UTF-8",
                "Content-Disposition" => "attachment; filename=$filename",
                "Pragma"              => "no-cache",
                "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
                "Expires"             => "0",
            ];

            $callback = function () use ($registros, $columnasSeleccionadas) {
                $file = fopen('php://output', 'w');
                fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // Soporte tildes UTF-8 Excel

                $encabezados = array_map(
                    fn ($col) => ucwords(str_replace('_', ' ', $col)),
                    $columnasSeleccionadas
                );
                fputcsv($file, $encabezados, ';');

                foreach ($registros as $reg) {
                    $fila = [];
                    foreach ($columnasSeleccionadas as $col) {
                        $fila[] = $reg->{$col} ?? '-';
                    }
                    fputcsv($file, $fila, ';');
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }

        return view('admin.reportes_print', compact('registros', 'columnasSeleccionadas'));
    }

    /**
     * Descarga el reporte directamente como archivo PDF usando DomPDF.
     */
    public function generarReportePdf(Request $request)
    {
        [$registros, $columnasSeleccionadas] = $this->prepararDatosReporte($request);
        $isPdf = true;

        $pdf = Pdf::loadView('admin.reportes_print', compact('registros', 'columnasSeleccionadas', 'isPdf'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('reporte_patrimonial_' . date('Y-m-d') . '.pdf');
    }

    public function validarPatrimonioIndex(Request $request)
    {
        $resultadosValidacion = null;

        if ($request->isMethod('post')) {
            $request->validate([
                'archivo_csv' => 'required|file|mimes:csv,txt|max:10240',
            ]);
        }

        if ($request->hasFile('archivo_csv')) {
            $file = $request->file('archivo_csv');
            $totalFilas = 0;
            $actualizados = 0;
            $errores = [];

            if (($handle = fopen($file->getRealPath(), 'r')) !== false) {
                // Detectar delimitador (coma o punto y coma) de la primera línea
                $primeraLinea = fgets($handle);
                rewind($handle);
                $delimitador = (substr_count((string) $primeraLinea, ';') > substr_count((string) $primeraLinea, ',')) ? ';' : ',';

                $header = fgetcsv($handle, 0, $delimitador);
                if ($header === false || empty($header)) {
                    fclose($handle);
                    return back()->with('error', 'El archivo CSV está vacío o no tiene cabeceras válidas.');
                }

                // Normalizamos cabeceras (minúsculas y sin espacios)
                $header = array_map(function ($h) {
                    return strtolower(trim(str_replace("\xEF\xBB\xBF", "", (string) $h)));
                }, $header);

                $periodoActivo = DB::table('bd_periodos_fiscales')->where('per_cerrado', 0)->orderBy('per_anio', 'desc')->first();
                $cerActivoId = $periodoActivo
                    ? DB::table('cen_censos')->where('per_id', $periodoActivo->per_id)->value('cer_id')
                    : null;

                while (($data = fgetcsv($handle, 0, $delimitador)) !== false) {
                    // Saltar filas completamente vacías
                    if ($data === [null] || count(array_filter($data, fn ($v) => trim((string) $v) !== '')) === 0) {
                        continue;
                    }

                    if (count($data) < count($header)) {
                        $totalFilas++;
                        $errores[] = "Fila {$totalFilas}: Número insuficiente de columnas.";
                        continue;
                    }

                    $fila = array_combine($header, array_slice($data, 0, count($header)));
                    $totalFilas++;

                    $codigo = $this->normalizarTexto($fila['codigo_patrimonial'] ?? '');

                    if (empty($codigo)) {
                        $errores[] = "Fila {$totalFilas}: El código patrimonial está vacío en el CSV.";
                        continue;
                    }

                    // Buscar el activo en el padrón maestro
                    $activoBD = DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->first();

                    if (!$activoBD) {
                        $errores[] = "Fila {$totalFilas}: El código '{$codigo}' no existe en el padrón maestro.";
                    } else {
                        try {
                            DB::beginTransaction();

                            // Preparamos los datos nuevos del CSV (SIN MODIFICAR LA DENOMINACIÓN)
                            $serieCsv = trim((string) ($fila['serie'] ?? ''));
                            $nuevaSerie = $serieCsv !== '' ? $this->normalizarTexto($serieCsv) : $activoBD->act_serie;
                            $nuevaMarca = $this->normalizarTexto($fila['marca'] ?? '');
                            $nuevoModelo = $this->normalizarTexto($fila['modelo'] ?? '');
                            $nuevoColor = $this->normalizarTexto($fila['color'] ?? '');
                            $nuevaUbicacionRaw = $fila['ubicacion'] ?? '';
                            $nuevoEstado = $this->normalizarTexto($fila['estado'] ?? '');

                            // 1. Obtener la marca a través del modelo actual del activo (si existe)
                            $modeloActual = $activoBD->mod_id ? DB::table('mod_modelos')->where('mod_id', $activoBD->mod_id)->first() : null;
                            $marId = $modeloActual ? $modeloActual->mar_id : null;

                            if (!empty($nuevaMarca)) {
                                $m = DB::table('mar_marcas')->where('mar_nombre', 'ILIKE', $nuevaMarca)->first();
                                $marId = $m ? $m->mar_id : DB::table('mar_marcas')->insertGetId(['mar_nombre' => $nuevaMarca], 'mar_id');
                            }

                            $modId = $activoBD->mod_id;
                            if (!empty($nuevoModelo) || $marId !== ($modeloActual ? $modeloActual->mar_id : null)) {
                                $nombreMod = !empty($nuevoModelo) ? $nuevoModelo : ($modeloActual ? $modeloActual->mod_nombre : 'SIN MODELO');

                                $mo = DB::table('mod_modelos')
                                    ->where('mod_nombre', 'ILIKE', $nombreMod)
                                    ->when($marId !== null, fn ($q) => $q->where('mar_id', $marId), fn ($q) => $q->whereNull('mar_id'))
                                    ->first();

                                $modId = $mo ? $mo->mod_id : DB::table('mod_modelos')->insertGetId([
                                    'mod_nombre' => $nombreMod,
                                    'mar_id' => $marId,
                                ], 'mod_id');
                            }

                            $colId = $activoBD->col_id;
                            if (!empty($nuevoColor)) {
                                $c = DB::table('col_colores')->where('col_nombre', 'ILIKE', $nuevoColor)->first();
                                $colId = $c ? $c->col_id : DB::table('col_colores')->insertGetId(['col_nombre' => $nuevoColor], 'col_id');
                            }

                            // Buscamos la relación transaccional actual en censo_campo (priorizando censo activo)
                            $censoCampoQuery = DB::table('bd_censo_campo')->where('act_id', $activoBD->act_id);
                            if ($cerActivoId) {
                                $censoCampoActual = (clone $censoCampoQuery)->where('cer_id', $cerActivoId)->first()
                                    ?? $censoCampoQuery->orderBy('cdc_id', 'desc')->first();
                            } else {
                                $censoCampoActual = $censoCampoQuery->orderBy('cdc_id', 'desc')->first();
                            }

                            $ubiId = $censoCampoActual ? $censoCampoActual->ubi_id : null;
                            $ubiNombreNorm = '';
                            if (trim((string) $nuevaUbicacionRaw) !== '') {
                                [$ubiIdResuelta, $ubiNombreNorm] = $this->buscarOCrearUbicacion($nuevaUbicacionRaw);
                                $ubiId = $ubiIdResuelta;
                            } elseif ($ubiId) {
                                $ubiNombreNorm = $this->normalizarTexto(
                                    DB::table('bd_ubicaciones')->where('ubi_id', $ubiId)->value('ubi_nombre')
                                );
                            }

                            $estId = $censoCampoActual ? $censoCampoActual->est_id : null;
                            $estNombreFinal = '';
                            if (!empty($nuevoEstado)) {
                                $e = DB::table('bd_estados_fisicos')->where('est_nombre', 'ILIKE', $nuevoEstado)->first();
                                $estId = $e ? $e->est_id : DB::table('bd_estados_fisicos')->insertGetId(['est_nombre' => $nuevoEstado], 'est_id');
                                $estNombreFinal = $nuevoEstado;
                            } elseif ($estId) {
                                $estNombreFinal = $this->normalizarTexto(
                                    DB::table('bd_estados_fisicos')->where('est_id', $estId)->value('est_nombre')
                                );
                            }

                            // 2. Actualizar el padrón maestro (Respetando act_denominacion actual)
                            DB::table('bd_activos_maestro')
                                ->where('act_id', $activoBD->act_id)
                                ->update([
                                    'act_serie' => $nuevaSerie,
                                    'mod_id' => $modId,
                                    'col_id' => $colId,
                                    'updated_at' => now(),
                                ]);

                            // 3. Actualizar la relación transaccional de campo y recalcular constatación/movimiento si existe registro
                            if ($censoCampoActual) {
                                $anioComparacion = $periodoActivo ? (int) $periodoActivo->per_anio : (int) date('Y');
                                $censoPrevio = $this->buscarRegistroCensoPrevio((int) $activoBD->act_id, $anioComparacion);
                                if ($censoPrevio && (int) $censoPrevio->cdc_id === (int) $censoCampoActual->cdc_id) {
                                    $censoPrevio = null;
                                }

                                $constatado = $this->calcularConstatadoActual(
                                    $censoCampoActual->cdk_estado_limpieza,
                                    $ubiNombreNorm,
                                    $estNombreFinal
                                );

                                $updateCenso = [
                                    'ubi_id' => $ubiId,
                                    'est_id' => $estId,
                                    'cdk_estado_limpieza' => $constatado,
                                ];

                                if ($censoPrevio) {
                                    $updateCenso['cdk_etiqueta_estado'] = $this->calcularAlertaMovimiento(
                                        $activoBD,
                                        $censoPrevio,
                                        $ubiId,
                                        $ubiNombreNorm
                                    );
                                }

                                DB::table('bd_censo_campo')
                                    ->where('cdc_id', $censoCampoActual->cdc_id)
                                    ->update($updateCenso);
                            }

                            // 4. Registrar en la bitácora de trazabilidad
                            DB::table('aud_bitacora_trazabilidad')->insert([
                                'act_id' => $activoBD->act_id,
                                'usu_id' => auth()->id() ?? 1,
                                'aud_accion' => 'VALIDACION Y ACTUALIZACION CSV',
                                'aud_detalle' => "Datos actualizados mediante validación masiva CSV (Código: {$codigo})",
                                'created_at' => now(),
                            ]);

                            DB::commit();
                            $actualizados++;

                        } catch (\Exception $e) {
                            DB::rollBack();
                            $errores[] = "Fila {$totalFilas} (Código {$codigo}): Error al actualizar -> " . $e->getMessage();
                        }
                    }
                }
                fclose($handle);

                $resultadosValidacion = [
                    'total' => $totalFilas,
                    'actualizados' => $actualizados,
                    'errores' => $errores,
                ];
            }
        }

        $columnasRequeridasInfo = [
            ['columna' => 'codigo_patrimonial', 'descripcion' => 'Código patrimonial único (SBN de 12 dígitos o código interno alfanumérico como S/C20261203000A).', 'obligatorio' => 'Sí'],
            ['columna' => 'denominacion', 'descripcion' => 'Nombre oficial (Se omite su cambio automático para preservar el catálogo original).', 'obligatorio' => 'Informativo'],
            ['columna' => 'marca', 'descripcion' => 'Fabricante o marca comercial del bien (Se actualizará o registrará automáticamente).', 'obligatorio' => 'Sí'],
            ['columna' => 'modelo', 'descripcion' => 'Modelo o versión del equipo.', 'obligatorio' => 'Recomendado'],
            ['columna' => 'serie', 'descripcion' => 'Número de serie de fábrica.', 'obligatorio' => 'Condicional'],
            ['columna' => 'color', 'descripcion' => 'Color predominante del bien.', 'obligatorio' => 'Sí'],
            ['columna' => 'ubicacion', 'descripcion' => 'Ambiente físico asignado (Actualiza la ubicación en campo).', 'obligatorio' => 'Sí'],
            ['columna' => 'estado', 'descripcion' => 'Estado físico actual (Bueno, Regular, Malo).', 'obligatorio' => 'Sí'],
        ];

        return view('admin.validar_patrimonio', compact('columnasRequeridasInfo', 'resultadosValidacion'));
    }

    /**
     * Procesa la actualización o completado de datos faltantes para cumplir con Patrimonio.
     */
    public function validarPatrimonioProcesar(Request $request)
    {
        $codigo = $this->normalizarTexto($request->input('codigo_patrimonial'));

        $request->validate([
            'codigo_patrimonial' => 'required|string|max:50',
            'denominacion' => 'required|string|max:255',
            'serie' => 'nullable|string|max:100',
            'dimensiones' => 'nullable|string|max:100',
        ]);

        try {
            $activo = DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->first();
            if (!$activo) {
                return back()->with('error', "No se encontró el activo {$codigo}.");
            }

            DB::beginTransaction();

            DB::table('bd_activos_maestro')
                ->where('act_id', $activo->act_id)
                ->update([
                    'act_denominacion' => $this->normalizarTexto($request->input('denominacion')),
                    'act_serie' => $request->filled('serie') ? $this->normalizarTexto($request->input('serie')) : 'SIN SERIE',
                    'act_dimensiones' => $request->filled('dimensiones') ? $this->normalizarTexto($request->input('dimensiones')) : 'SIN DIMENSIONES',
                    'mod_id' => $request->input('mod_id'),
                    'col_id' => $request->input('col_id'),
                    'cla_id' => $request->input('cla_id'),
                    'updated_at' => now(),
                ]);

            DB::table('aud_bitacora_trazabilidad')->insert([
                'act_id' => $activo->act_id,
                'usu_id' => auth()->id() ?? 1,
                'aud_accion' => 'VALIDACION PATRIMONIO',
                'aud_detalle' => "Completado/Validación de datos obligatorios para el activo {$codigo}",
                'created_at' => now(),
            ]);

            DB::commit();
            return back()->with('success', "¡Activo {$codigo} validado y actualizado correctamente!");

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al validar el activo: ' . $e->getMessage());
        }
    }
}
