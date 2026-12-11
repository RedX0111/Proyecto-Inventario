<?php

namespace App\Http\Controllers;

use App\Services\AuditoriaService;
use App\Services\PeriodoService;
use App\Services\QrCodeService;
use App\Support\SqlCompat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuditoriaController extends Controller
{
    public function __construct(
        protected PeriodoService $periodoService,
        protected AuditoriaService $auditoriaService,
        protected QrCodeService $qrCodeService
    ) {}

    /**
     * Muestra la bandeja de registros PENDIENTES en bd_censo_campo.
     */
    public function bandejaLimpieza()
    {
        $op = SqlCompat::ilikeOp();

        $pendientes = DB::table('bd_censo_campo as cc')
            ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
            ->join('bd_activos_maestro as a', 'cc.act_id', '=', 'a.act_id')
            ->leftJoin('bd_ubicaciones as u', 'cc.ubi_id', '=', 'u.ubi_id')
            ->leftJoin('bd_estados_fisicos as e', 'cc.est_id', '=', 'e.est_id')
            ->select(
                'cc.cdc_id as cen_id',
                'ce.cer_fecha as cen_fecha',
                'a.act_codigo',
                'a.act_denominacion',
                DB::raw("COALESCE(e.est_nombre, 'SIN ESTADO') as estado_hallado"),
                DB::raw("COALESCE(u.ubi_nombre, 'SIN UBICACIÓN') as ubicacion_hallada"),
                DB::raw("'CAMPO / SHEETS' as operador"),
                'ce.cer_observaciones as cen_observaciones'
            )
            ->where('cc.cdk_estado_limpieza', $op, 'PENDIENTE')
            ->orderBy('ce.cer_fecha', 'desc')
            ->orderBy('cc.cdc_id', 'desc')
            ->paginate(15);

        return view('auditoria.limpieza', compact('pendientes'));
    }

    /**
     * Procesa la decisión del Auditor (Aprobar o Rechazar), respetando períodos cerrados.
     */
    public function conciliarCenso(Request $request)
    {
        $request->validate([
            'cen_id' => 'required|integer',
            'accion' => 'required|in:APROBADO_SIN_CAMBIOS,RECHAZADO',
            'observacion' => 'nullable|string|max:500',
        ]);

        $nuevoEstado = $request->accion === 'APROBADO_SIN_CAMBIOS' ? 'CENSADO' : 'RECHAZADO';
        $idAuditor = Auth::id();

        $censoOriginal = DB::table('bd_censo_campo as cc')
            ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
            ->where('cc.cdc_id', $request->cen_id)
            ->select('cc.*', 'ce.per_id')
            ->first();

        if (!$censoOriginal) {
            return back()->with('error', 'El registro de censo seleccionado no existe.');
        }

        // Bloquear modificaciones si el período fiscal ya fue cerrado (RF-17, CP-08)
        $this->periodoService->asegurarPeriodoAbierto(
            (int) $censoOriginal->per_id,
            (int) $censoOriginal->act_id,
            'CONCILIACION DE CENSO'
        );

        // Regla de control interno: segregación de funciones frente a creación manual
        $registroCreador = DB::table('aud_bitacora_trazabilidad')
            ->where('act_id', $censoOriginal->act_id)
            ->where('aud_accion', 'CREACION MANUAL')
            ->orderBy('created_at', 'desc')
            ->first();

        if ($registroCreador && (int) $registroCreador->usu_id === (int) $idAuditor) {
            return back()->with('error', 'Violación de control interno: No puedes auditar ni aprobar un registro que tú mismo has ingresado.');
        }

        DB::beginTransaction();
        try {
            DB::table('bd_censo_campo')
                ->where('cdc_id', $request->cen_id)
                ->update(['cdk_estado_limpieza' => $nuevoEstado]);

            $detalle = "Conciliación ({$request->accion}) -> Estado: {$nuevoEstado}";
            if ($request->filled('observacion')) {
                $detalle .= ' | Obs: ' . trim((string) $request->input('observacion'));
            }

            $this->auditoriaService->registrar(
                (int) $censoOriginal->act_id,
                'CONCILIACION AUDITORIA',
                $detalle,
                $idAuditor ? (int) $idAuditor : null
            );

            DB::commit();
            return back()->with('success', 'Registro conciliado exitosamente.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al conciliar: ' . $e->getMessage());
        }
    }

    /**
     * Muestra el Padrón Institucional con filtros insensibles a mayúsculas/minúsculas y acceso a QR.
     */
    public function padronMaestro(Request $request)
    {
        $op = SqlCompat::ilikeOp();
        $periodos = DB::table('bd_periodos_fiscales')->orderBy('per_anio', 'desc')->get();
        $ubicaciones = DB::table('bd_ubicaciones')->orderBy('ubi_nombre')->get();
        $estados = DB::table('bd_estados_fisicos')->orderBy('est_nombre')->get();

        $query = DB::table('v_bd_tabla_master')
            ->where('codigo_patrimonial', 'NOT LIKE', 'ANULADO-%');

        if ($request->filled('anio')) {
            $query->where('anio_auditoria', (int) $request->input('anio'));
        }

        if ($request->filled('ubicacion')) {
            $query->where('ubicacion', $request->input('ubicacion'));
        }

        if ($request->filled('estado')) {
            $query->whereRaw('UPPER(TRIM(estado)) = ?', [mb_strtoupper(trim((string) $request->input('estado')), 'UTF-8')]);
        }

        if ($request->filled('buscar')) {
            $busqueda = trim((string) $request->input('buscar'));
            $query->where(function ($q) use ($busqueda, $op) {
                $q->where('codigo_patrimonial', $op, "%{$busqueda}%")
                    ->orWhere('denominacion', $op, "%{$busqueda}%")
                    ->orWhere('serie', $op, "%{$busqueda}%")
                    ->orWhere('marca', $op, "%{$busqueda}%")
                    ->orWhere('ubicacion', $op, "%{$busqueda}%");
            });
        }

        $activos = $query->orderBy('codigo_patrimonial', 'asc')
            ->paginate(20)
            ->appends($request->query());

        return view('auditoria.padron', compact('activos', 'periodos', 'ubicaciones', 'estados'));
    }

    /**
     * Ficha técnica responsiva e historial anual + bitácora del activo al escanear su etiqueta QR (CP-07, RF-13, RF-16).
     */
    public function fichaActivo(Request $request, string $codigo)
    {
        $codigoLimpio = mb_strtoupper(trim(rawurldecode($codigo)), 'UTF-8');

        $activo = DB::table('bd_activos_maestro as a')
            ->leftJoin('mod_modelos as mo', 'a.mod_id', '=', 'mo.mod_id')
            ->leftJoin('mar_marcas as ma', 'mo.mar_id', '=', 'ma.mar_id')
            ->leftJoin('col_colores as c', 'a.col_id', '=', 'c.col_id')
            ->leftJoin('sla_clasificadores as cl', 'a.cla_id', '=', 'cl.cla_id')
            ->whereRaw('UPPER(TRIM(a.act_codigo)) = ?', [$codigoLimpio])
            ->select(
                'a.*',
                'mo.mod_nombre as modelo',
                'ma.mar_nombre as marca',
                'c.col_nombre as color',
                'cl.cla_descripcion as tipo'
            )
            ->first();

        if (!$activo) {
            abort(404, "No se encontró el activo con código '{$codigoLimpio}' en el padrón maestro.");
        }

        $historialCensos = DB::table('bd_censo_campo as cc')
            ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
            ->join('bd_periodos_fiscales as p', 'ce.per_id', '=', 'p.per_id')
            ->leftJoin('bd_ubicaciones as u', 'cc.ubi_id', '=', 'u.ubi_id')
            ->leftJoin('bd_estados_fisicos as e', 'cc.est_id', '=', 'e.est_id')
            ->where('cc.act_id', $activo->act_id)
            ->orderBy('p.per_anio', 'desc')
            ->orderBy('ce.cer_fecha', 'desc')
            ->select(
                'p.per_anio',
                'p.per_cerrado',
                'ce.cer_fecha',
                'u.ubi_nombre as ubicacion',
                'e.est_nombre as estado',
                'cc.cdk_estado_limpieza as constatado',
                'cc.cdk_etiqueta_estado as alerta_movimiento'
            )
            ->get();

        $ultimoCenso = $historialCensos->first();
        $bitacora = $this->auditoriaService->historialPorActivo((int) $activo->act_id, 30);

        $urlFicha = route('activos.ficha', ['codigo' => $activo->act_codigo]);
        $qrSvg = $this->qrCodeService->generarSvg($urlFicha, 176);

        return view('auditoria.ficha_activo', compact(
            'activo',
            'ultimoCenso',
            'historialCensos',
            'bitacora',
            'urlFicha',
            'qrSvg'
        ));
    }

    /**
     * Genera la hoja de etiquetas QR (individual o por lote filtrado) lista para imprimir o descargar en PDF (CP-07, 4.7.2).
     */
    public function etiquetasQr(Request $request)
    {
        $op = SqlCompat::ilikeOp();
        $query = DB::table('v_bd_tabla_master')
            ->where('codigo_patrimonial', 'NOT LIKE', 'ANULADO-%');

        if ($request->filled('codigo')) {
            $cod = mb_strtoupper(trim((string) $request->input('codigo')), 'UTF-8');
            $query->whereRaw('UPPER(TRIM(codigo_patrimonial)) = ?', [$cod]);
        } else {
            if ($request->filled('periodo')) {
                $anio = DB::table('bd_periodos_fiscales')->where('per_id', (int) $request->input('periodo'))->value('per_anio');
                if ($anio) {
                    $query->where('anio_auditoria', $anio);
                }
            }
            if ($request->filled('ubicacion')) {
                $query->where('ubicacion', $request->input('ubicacion'));
            }
            if ($request->filled('buscar')) {
                $b = trim((string) $request->input('buscar'));
                $query->where(function ($q) use ($b, $op) {
                    $q->where('codigo_patrimonial', $op, "%{$b}%")
                        ->orWhere('denominacion', $op, "%{$b}%")
                        ->orWhere('serie', $op, "%{$b}%");
                });
            }
        }

        $limite = min(max((int) $request->input('limite', 60), 1), 200);
        $filas = $query->orderBy('codigo_patrimonial', 'asc')->limit($limite)->get();

        // Evitar etiquetas repetidas de un mismo activo cuando figura en múltiples períodos
        $unicos = $filas->unique('codigo_patrimonial')->values();

        // Si un activo aún no tiene fila en censo_campo pero se pidió por código directo
        if ($unicos->isEmpty() && $request->filled('codigo')) {
            $cod = mb_strtoupper(trim((string) $request->input('codigo')), 'UTF-8');
            $directo = DB::table('bd_activos_maestro')
                ->whereRaw('UPPER(TRIM(act_codigo)) = ?', [$cod])
                ->select(
                    'act_codigo as codigo_patrimonial',
                    'act_denominacion as denominacion',
                    'act_serie as serie',
                    DB::raw("'SIN UBICACIÓN' as ubicacion")
                )
                ->first();
            if ($directo) {
                $unicos = collect([$directo]);
            }
        }

        $isPdf = $request->query('formato') === 'pdf';

        $etiquetas = $unicos->map(function ($item) use ($isPdf) {
            $url = route('activos.ficha', ['codigo' => $item->codigo_patrimonial]);
            return (object) [
                'codigo' => $item->codigo_patrimonial,
                'denominacion' => $item->denominacion,
                'serie' => $item->serie ?? 'SIN SERIE',
                'ubicacion' => $item->ubicacion ?? 'SIN UBICACIÓN',
                'url' => $url,
                'qr_svg' => $this->qrCodeService->generarSvg($url, 112, 1),
                'qr_pdf_html' => $isPdf ? $this->qrCodeService->generarTablaHtmlPdf($url, 3) : null,
            ];
        });

        if ($isPdf) {
            $pdf = Pdf::loadView('admin.etiquetas_qr', compact('etiquetas', 'isPdf'))
                ->setPaper('a4', 'portrait');

            return $pdf->download('etiquetas_qr_itel_' . date('Y-m-d') . '.pdf');
        }

        return view('admin.etiquetas_qr', compact('etiquetas', 'isPdf'));
    }
}
