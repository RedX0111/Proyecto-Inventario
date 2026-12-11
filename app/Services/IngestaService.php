<?php

namespace App\Services;

use App\Support\SqlCompat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class IngestaService
{
    public function __construct(
        protected PeriodoService $periodoService,
        protected AuditoriaService $auditoriaService
    ) {}

    public function normalizarTexto(?string $valor): string
    {
        $limpio = preg_replace('/\s+/u', ' ', trim((string) $valor));

        return mb_strtoupper($limpio ?? '', 'UTF-8');
    }

    public function esUbicacionValida(?string $ubicacion): bool
    {
        $ubiNorm = $this->normalizarTexto($ubicacion);

        $invalidas = [
            '', '-', 'N/A', 'NA', 'NINGUNA', 'NINGUNO',
            'SIN UBICACION', 'SIN UBICACIÓN', 'NO ENCONTRADO',
            'NO LOCALIZADO', 'PENDIENTE', 'FALTANTE',
            'DESCONOCIDA', 'DESCONOCIDO',
        ];

        return !in_array($ubiNorm, $invalidas, true);
    }

    public function calcularConstatadoActual(?string $constatadoRaw, ?string $ubicacionRaw, ?string $estadoRaw): string
    {
        $constatadoNorm = $this->normalizarTexto($constatadoRaw);
        $estadoNorm = $this->normalizarTexto($estadoRaw);

        $valoresNoConstatados = [
            'NO ENCONTRADO', 'NO LOCALIZADO', 'PENDIENTE',
            'FALTANTE', 'NO CENSADO', 'SIN CONSTATAR', 'NO',
        ];

        if (in_array($constatadoNorm, $valoresNoConstatados, true)) {
            return 'NO ENCONTRADO';
        }

        if (!$this->esUbicacionValida($ubicacionRaw)) {
            return 'NO ENCONTRADO';
        }

        $estadosInvalidos = [
            '', '-', 'N/A', 'NA', 'SIN ESTADO',
            'NO ENCONTRADO', 'NO LOCALIZADO', 'PENDIENTE', 'FALTANTE',
        ];

        if (in_array($estadoNorm, $estadosInvalidos, true)) {
            return 'NO ENCONTRADO';
        }

        return 'CENSADO';
    }

    /**
     * Detecta si una fila corresponde a la cabecera de la hoja de cálculo y no a un activo real.
     */
    public function esFilaEncabezado(string $codigoNorm, string $denominacionNorm = ''): bool
    {
        $sinTildes = strtr($codigoNorm, ['Ó' => 'O', 'Í' => 'I', 'Á' => 'A', 'É' => 'E', 'Ú' => 'U']);
        $encabezadosCodigo = ['CODIGO', 'CODIGO PATRIMONIAL', 'COD PATRIMONIAL', 'COD. PATRIMONIAL', 'CODIGO_PATRIMONIAL'];

        if (in_array($sinTildes, $encabezadosCodigo, true)) {
            return true;
        }

        $denSinTildes = strtr($denominacionNorm, ['Ó' => 'O', 'Í' => 'I', 'Á' => 'A', 'É' => 'E', 'Ú' => 'U']);

        return $denSinTildes === 'DENOMINACION' && !preg_match('/\d/', $sinTildes);
    }

    /**
     * Valida y normaliza una fecha proveniente de hojas de cálculo (YYYY-MM-DD, DD/MM/YYYY, DD-MM-YYYY).
     *
     * @return array{fecha: ?string, error: ?string}
     */
    public function normalizarFecha(?string $fechaRaw): array
    {
        $valor = trim((string) $fechaRaw);
        if ($valor === '') {
            return ['fecha' => now()->toDateString(), 'error' => null];
        }

        // Formato ISO YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $valor, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return ['fecha' => sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]), 'error' => null];
            }
            return ['fecha' => null, 'error' => "Fecha inválida '{$valor}'"];
        }

        // Formato latino DD/MM/YYYY o DD-MM-YYYY
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $valor, $m)) {
            if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return ['fecha' => sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]), 'error' => null];
            }
            return ['fecha' => null, 'error' => "Fecha inválida '{$valor}'"];
        }

        try {
            $parsed = Carbon::parse($valor);
            if ($parsed->year >= 1990 && $parsed->year <= 2100) {
                return ['fecha' => $parsed->toDateString(), 'error' => null];
            }
        } catch (\Throwable) {
            // Cae al retorno de error controlado
        }

        return ['fecha' => null, 'error' => "Formato de fecha no reconocido '{$valor}'"];
    }

    /**
     * Calcula la huella criptográfica SHA-256 determinista de un registro de ingesta (RNF-04, CP-04).
     */
    public function calcularHashFila(array $datosNormalizados): string
    {
        $payload = implode('|', [
            $datosNormalizados['codigo_patrimonial'] ?? '',
            $datosNormalizados['denominacion'] ?? '',
            $datosNormalizados['marca'] ?? '',
            $datosNormalizados['modelo'] ?? '',
            $datosNormalizados['tipo'] ?? '',
            $datosNormalizados['color'] ?? '',
            $datosNormalizados['serie'] ?? '',
            $datosNormalizados['dimensiones'] ?? '',
            $datosNormalizados['fecha_censo'] ?? '',
            (string) ($datosNormalizados['anio_auditoria'] ?? ''),
            $datosNormalizados['estado'] ?? '',
            $datosNormalizados['ubicacion'] ?? '',
            $datosNormalizados['dni_auditor'] ?? '',
        ]);

        return hash('sha256', $payload);
    }

    /**
     * Descarga el JSON desde el endpoint de Google Apps Script e ingesta de forma idempotente.
     *
     * @return array{insertados: int, duplicados: int, observados: int, omitidos_cerrados: int, total: int}
     */
    public function sincronizarDesdeEndpoint(string $url, int $timeout = 60): array
    {
        $response = Http::withoutVerifying()->timeout($timeout)->get($url);

        if (!$response->successful()) {
            throw new \RuntimeException("No se pudo establecer conexión con Google Sheets (HTTP {$response->status()}).");
        }

        $json = $response->json();
        if (!is_array($json)) {
            throw new \RuntimeException('La respuesta de Google Sheets no tiene un formato JSON válido.');
        }

        if (($json['status'] ?? null) === 'error') {
            throw new \RuntimeException('Error en Apps Script: ' . ($json['message'] ?? 'Error desconocido'));
        }

        $items = (isset($json['data']) && is_array($json['data'])) ? $json['data'] : $json;

        return $this->ingestarLote($items);
    }

    /**
     * Procesa e inserta un lote en bd_staging_censo con validación de formatos (RF-04, CP-03),
     * omisión segura de años fiscales ya cerrados (RF-17) e idempotencia SHA-256 + ON CONFLICT (RNF-04, CP-04).
     *
     * @return array{insertados: int, duplicados: int, observados: int, omitidos_cerrados: int, total: int}
     */
    public function ingestarLote(array $items): array
    {
        $insertados = 0;
        $duplicados = 0;
        $observados = 0;
        $omitidosCerrados = 0;
        $total = 0;

        $aniosCerrados = DB::table('bd_periodos_fiscales')
            ->where('per_cerrado', 1)
            ->pluck('per_anio')
            ->mapWithKeys(fn ($anio) => [(int) $anio => true])
            ->all();

        DB::transaction(function () use ($items, $aniosCerrados, &$insertados, &$duplicados, &$observados, &$omitidosCerrados, &$total) {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                // Omitir filas completamente en blanco
                $valoresNoVacios = array_filter($item, fn ($v) => trim((string) $v) !== '');
                if (empty($valoresNoVacios)) {
                    continue;
                }

                $total++;

                $codigoRaw = $item['codigo'] ?? $item['codigo_patrimonial'] ?? '';
                $codigo = $this->normalizarTexto((string) $codigoRaw);

                // Omitir filas de encabezado repetidas en la hoja (ej. "CODIGO PATRIMONIAL", "DENOMINACION")
                if ($this->esFilaEncabezado($codigo, $this->normalizarTexto($item['denominacion'] ?? ''))) {
                    $total--;
                    continue;
                }

                $denominacionRaw = $this->normalizarTexto($item['denominacion'] ?? '');
                $denominacion = $denominacionRaw ?: 'SIN DENOMINACION';

                $fechaResultado = $this->normalizarFecha(isset($item['fecha']) ? (string) $item['fecha'] : ($item['fecha_censo'] ?? null));
                $fechaCenso = $fechaResultado['fecha'];

                $anioAuditoria = !empty($item['anio_auditoria'])
                    ? (int) $item['anio_auditoria']
                    : ($fechaCenso ? (int) substr($fechaCenso, 0, 4) : (int) date('Y'));

                // Si la fila pertenece a un período fiscal histórico ya cerrado (ej. 2025), omitir sin tocar el histórico
                if (isset($aniosCerrados[$anioAuditoria])) {
                    $omitidosCerrados++;
                    continue;
                }

                $orden = (isset($item['orden']) && trim((string) $item['orden']) !== '')
                    ? (int) $item['orden']
                    : null;

                $marca = $this->normalizarTexto($item['marca'] ?? '');
                $modelo = $this->normalizarTexto($item['modelo'] ?? '');
                $tipo = $this->normalizarTexto($item['tipo'] ?? ($item['categoria'] ?? ''));
                $color = $this->normalizarTexto($item['color'] ?? '');
                $serie = $this->normalizarTexto($item['serie'] ?? '');
                $dimensiones = $this->normalizarTexto($item['dimensiones'] ?? '') ?: 'SIN DIMENSIONES';
                $estado = $this->normalizarTexto($item['estado'] ?? '') ?: 'SIN ESTADO';

                $ubicacionRaw = $item['ubicacion'] ?? '';
                $ubicacion = $this->esUbicacionValida($ubicacionRaw)
                    ? $this->normalizarTexto($ubicacionRaw)
                    : 'SIN UBICACIÓN';

                $dniAuditor = $this->normalizarTexto($item['dni_auditor'] ?? ($item['dni_operador'] ?? '')) ?: 'SISTEMA';

                $constatado = $this->calcularConstatadoActual(
                    $item['constatado'] ?? $item['constatado_actual'] ?? null,
                    (string) $ubicacionRaw,
                    $item['estado'] ?? null
                );

                $alerta = $this->normalizarTexto($item['alerta_movimiento'] ?? '') ?: 'SIN VARIACIÓN';
                if (!in_array($alerta, ['NUEVO REGISTRO', 'REUBICADO', 'SIN VARIACIÓN'], true)) {
                    $alerta = $alerta === 'ALTA NUEVA' ? 'NUEVO REGISTRO' : 'SIN VARIACIÓN';
                }

                // Es crítica una fila sin código o con fecha corrupta (RF-04, CP-03)
                $esCritico = ($codigo === '') || ($fechaResultado['error'] !== null);
                $estadoValidacion = $esCritico ? 'OBSERVADO' : 'VALIDO';

                $normalizado = [
                    'stg_orden' => $orden,
                    'codigo_patrimonial' => $codigo !== '' ? $codigo : null,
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
                    'stg_estado_validacion' => $estadoValidacion,
                ];

                $stgHash = $this->calcularHashFila($normalizado);
                $ahora = now()->toDateTimeString();

                $afectadas = DB::affectingStatement(
                    "INSERT INTO bd_staging_censo (
                        stg_orden, codigo_patrimonial, denominacion, marca, modelo, tipo, color,
                        serie, dimensiones, fecha_censo, anio_auditoria, estado,
                        constatado_actual, alerta_movimiento, ubicacion,
                        dni_auditor, stg_hash, stg_estado_validacion, creado_en
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT (stg_hash) DO NOTHING",
                    [
                        $normalizado['stg_orden'],
                        $normalizado['codigo_patrimonial'],
                        $normalizado['denominacion'],
                        $normalizado['marca'],
                        $normalizado['modelo'],
                        $normalizado['tipo'],
                        $normalizado['color'],
                        $normalizado['serie'],
                        $normalizado['dimensiones'],
                        $normalizado['fecha_censo'],
                        $normalizado['anio_auditoria'],
                        $normalizado['estado'],
                        $normalizado['constatado_actual'],
                        $normalizado['alerta_movimiento'],
                        $normalizado['ubicacion'],
                        $normalizado['dni_auditor'],
                        $stgHash,
                        $normalizado['stg_estado_validacion'],
                        $ahora,
                    ]
                );

                if ($afectadas > 0) {
                    $insertados++;
                    if ($estadoValidacion === 'OBSERVADO') {
                        $observados++;
                    }
                } else {
                    $duplicados++;
                }
            }
        });

        return [
            'insertados' => $insertados,
            'duplicados' => $duplicados,
            'observados' => $observados,
            'omitidos_cerrados' => $omitidosCerrados,
            'total' => $total,
        ];
    }

    /**
     * Busca o crea una ubicación ignorando mayúsculas/minúsculas y espacios extra.
     *
     * @return array{0: int|null, 1: string}
     */
    public function buscarOCrearUbicacion(?string $ubicacionRaw): array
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

    public function buscarRegistroCensoPrevio(int $actId, int $anioActual): ?object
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

    public function calcularAlertaMovimiento(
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

    /**
     * Consolida en bloque los registros válidos de bd_staging_censo hacia bd_activos_maestro y bd_censo_campo
     * dentro de una transacción ACID, omitiendo sin tocar cualquier fila de períodos ya cerrados (RF-05..RF-08, RF-17).
     *
     * @return array{aprobados: int, omitidos_cerrados: int, observados_pendientes: int}
     */
    public function aprobarLote(?int $usuId = null): array
    {
        $op = SqlCompat::ilikeOp();
        set_time_limit(180);

        return DB::transaction(function () use ($op, $usuId) {
            $registros = DB::table('bd_staging_censo')
                ->where('stg_estado_validacion', 'VALIDO')
                ->orderBy('stg_id', 'asc')
                ->get();

            $observadosCount = DB::table('bd_staging_censo')
                ->where('stg_estado_validacion', 'OBSERVADO')
                ->count();

            if ($registros->isEmpty()) {
                throw new \RuntimeException(
                    $observadosCount > 0
                        ? "No hay registros válidos para aprobar ({$observadosCount} fila(s) presentan errores de formato en staging)."
                        : 'No hay datos en el lote para aprobar.'
                );
            }

            $aniosCerrados = DB::table('bd_periodos_fiscales')
                ->where('per_cerrado', 1)
                ->pluck('per_anio')
                ->mapWithKeys(fn ($anio) => [(int) $anio => true])
                ->all();

            // Cachés en memoria con claves normalizadas para acelerar lotes grandes (1000+ filas)
            $cacheCensos = [];
            $cacheMarcas = DB::table('mar_marcas')->get()
                ->mapWithKeys(fn ($r) => [$this->normalizarTexto($r->mar_nombre) => (int) $r->mar_id])->all();
            $cacheColores = DB::table('col_colores')->get()
                ->mapWithKeys(fn ($r) => [$this->normalizarTexto($r->col_nombre) => (int) $r->col_id])->all();
            $cacheClasificadores = DB::table('sla_clasificadores')->get()
                ->mapWithKeys(fn ($r) => [$this->normalizarTexto($r->cla_descripcion) => (int) $r->cla_id])->all();
            $cacheEstados = DB::table('bd_estados_fisicos')->get()
                ->mapWithKeys(fn ($r) => [$this->normalizarTexto($r->est_nombre) => (int) $r->est_id])->all();
            $cacheModelos = [];
            $cacheUbicaciones = [];

            $aprobados = 0;
            $omitidosCerrados = 0;
            $logsBitacora = [];
            $ahora = now();
            $usuarioAudit = $usuId ?? \Illuminate\Support\Facades\Auth::id() ?? DB::table('bd_usuarios')->orderBy('usu_id')->value('usu_id');

            foreach ($registros as $reg) {
                $codigo = $this->normalizarTexto($reg->codigo_patrimonial);
                if ($codigo === '' || $this->esFilaEncabezado($codigo, $this->normalizarTexto($reg->denominacion))) {
                    continue;
                }

                $anio = !empty($reg->anio_auditoria)
                    ? (int) $reg->anio_auditoria
                    : (int) date('Y', strtotime($reg->fecha_censo ?? now()));

                // Si el registro corresponde a un período ya cerrado (ej. 2025), proteger el histórico sin abortar los registros del período abierto (ej. 2026)
                if (isset($aniosCerrados[$anio])) {
                    $omitidosCerrados++;
                    continue;
                }

                if (!isset($cacheCensos[$anio])) {
                    $periodo = DB::table('bd_periodos_fiscales')->where('per_anio', $anio)->first();

                    $perId = $periodo ? $periodo->per_id : DB::table('bd_periodos_fiscales')->insertGetId([
                        'per_anio' => $anio,
                        'per_cerrado' => 0,
                    ], 'per_id');

                    $censo = DB::table('cen_censos')->where('per_id', $perId)->first();

                    $cerId = $censo ? $censo->cer_id : DB::table('cen_censos')->insertGetId([
                        'per_id' => $perId,
                        'cer_fecha' => $reg->fecha_censo ?? now()->toDateString(),
                        'cer_observaciones' => "Censo importado de {$anio}",
                    ], 'cer_id');

                    $cacheCensos[$anio] = $cerId;
                }

                $cerId = $cacheCensos[$anio];

                $marNombre = $this->normalizarTexto($reg->marca) ?: 'SIN MARCA';
                if (!isset($cacheMarcas[$marNombre])) {
                    $marca = DB::table('mar_marcas')->where('mar_nombre', $op, $marNombre)->first();
                    $cacheMarcas[$marNombre] = $marca
                        ? (int) $marca->mar_id
                        : (int) DB::table('mar_marcas')->insertGetId(['mar_nombre' => $marNombre], 'mar_id');
                }
                $marId = $cacheMarcas[$marNombre];

                $modNombre = $this->normalizarTexto($reg->modelo) ?: 'SIN MODELO';
                $modKey = "{$marId}|{$modNombre}";
                if (!isset($cacheModelos[$modKey])) {
                    $modelo = DB::table('mod_modelos')->where('mod_nombre', $op, $modNombre)->where('mar_id', $marId)->first();
                    $cacheModelos[$modKey] = $modelo
                        ? (int) $modelo->mod_id
                        : (int) DB::table('mod_modelos')->insertGetId(['mod_nombre' => $modNombre, 'mar_id' => $marId], 'mod_id');
                }
                $modId = $cacheModelos[$modKey];

                $colNombre = $this->normalizarTexto($reg->color) ?: 'SIN COLOR';
                if (!isset($cacheColores[$colNombre])) {
                    $color = DB::table('col_colores')->where('col_nombre', $op, $colNombre)->first();
                    $cacheColores[$colNombre] = $color
                        ? (int) $color->col_id
                        : (int) DB::table('col_colores')->insertGetId(['col_nombre' => $colNombre], 'col_id');
                }
                $colId = $cacheColores[$colNombre];

                $claNombre = $this->normalizarTexto($reg->tipo) ?: 'SIN TIPO';
                if (!isset($cacheClasificadores[$claNombre])) {
                    $clasificador = DB::table('sla_clasificadores')->where('cla_descripcion', $op, $claNombre)->first();
                    $cacheClasificadores[$claNombre] = $clasificador
                        ? (int) $clasificador->cla_id
                        : (int) DB::table('sla_clasificadores')->insertGetId(['cla_descripcion' => $claNombre], 'cla_id');
                }
                $claId = $cacheClasificadores[$claNombre];

                $ubiRawKey = $this->normalizarTexto($reg->ubicacion);
                if (!array_key_exists($ubiRawKey, $cacheUbicaciones)) {
                    $cacheUbicaciones[$ubiRawKey] = $this->buscarOCrearUbicacion($reg->ubicacion);
                }
                [$ubiId, $ubiNombreNorm] = $cacheUbicaciones[$ubiRawKey];

                $estNombre = $this->normalizarTexto($reg->estado) ?: 'SIN ESTADO';
                if (!isset($cacheEstados[$estNombre])) {
                    $estado = DB::table('bd_estados_fisicos')->where('est_nombre', $op, $estNombre)->first();
                    $cacheEstados[$estNombre] = $estado
                        ? (int) $estado->est_id
                        : (int) DB::table('bd_estados_fisicos')->insertGetId(['est_nombre' => $estNombre], 'est_id');
                }
                $estId = $cacheEstados[$estNombre];

                $activoPrevio = DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->first();
                $censoPrevio = $activoPrevio
                    ? $this->buscarRegistroCensoPrevio((int) $activoPrevio->act_id, $anio)
                    : null;

                $constatadoActual = $this->calcularConstatadoActual(
                    $reg->constatado_actual,
                    $reg->ubicacion,
                    $reg->estado
                );
                $alertaMovimiento = $this->calcularAlertaMovimiento(
                    $activoPrevio,
                    $censoPrevio,
                    $ubiId,
                    $ubiNombreNorm
                );

                $datosMaestro = [
                    'act_denominacion' => $this->normalizarTexto($reg->denominacion) ?: 'SIN DENOMINACION',
                    'act_serie' => $this->normalizarTexto($reg->serie) ?: 'SIN SERIE',
                    'act_dimensiones' => $this->normalizarTexto($reg->dimensiones) ?: 'SIN DIMENSIONES',
                    'mod_id' => $modId,
                    'col_id' => $colId,
                    'cla_id' => $claId,
                    'updated_at' => $ahora,
                ];
                if ($reg->stg_orden !== null) {
                    $datosMaestro['act_orden'] = $reg->stg_orden;
                }
                if (!$activoPrevio) {
                    $datosMaestro['created_at'] = $ahora;
                }

                DB::table('bd_activos_maestro')->updateOrInsert(
                    ['act_codigo' => $codigo],
                    $datosMaestro
                );

                $actId = $activoPrevio
                    ? (int) $activoPrevio->act_id
                    : (int) DB::table('bd_activos_maestro')->where('act_codigo', $codigo)->value('act_id');

                DB::table('bd_censo_campo')->updateOrInsert(
                    ['cer_id' => $cerId, 'act_id' => $actId],
                    [
                        'est_id' => $estId,
                        'ubi_id' => $ubiId,
                        'cdk_estado_limpieza' => $constatadoActual,
                        'cdk_etiqueta_estado' => $alertaMovimiento,
                    ]
                );

                if ($usuarioAudit) {
                    $logsBitacora[] = [
                        'act_id' => $actId,
                        'usu_id' => (int) $usuarioAudit,
                        'aud_accion' => 'CONSOLIDACION ETL',
                        'aud_detalle' => "Activo {$codigo} consolidado en período {$anio} (Ubicación: " . ($ubiNombreNorm ?: 'SIN UBICACIÓN') . ", Estado: {$estNombre}).",
                        'created_at' => $ahora,
                    ];
                }

                $aprobados++;
            }

            if (!empty($logsBitacora)) {
                foreach (array_chunk($logsBitacora, 250) as $chunk) {
                    DB::table('aud_bitacora_trazabilidad')->insert($chunk);
                }
            }

            // Limpiar registros válidos ya procesados (y los omitidos de períodos cerrados) de staging
            DB::table('bd_staging_censo')
                ->where('stg_estado_validacion', 'VALIDO')
                ->delete();

            if ($aprobados === 0 && $omitidosCerrados > 0) {
                throw new \RuntimeException(
                    "Política de cierre fiscal: Los {$omitidosCerrados} registro(s) en tránsito pertenecen a un período cerrado (solo lectura) y fueron omitidos sin modificar el histórico."
                );
            }

            return [
                'aprobados' => $aprobados,
                'omitidos_cerrados' => $omitidosCerrados,
                'observados_pendientes' => $observadosCount,
            ];
        });
    }
}
