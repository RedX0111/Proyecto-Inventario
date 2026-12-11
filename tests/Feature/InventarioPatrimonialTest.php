<?php

namespace Tests\Feature;

use App\Services\IngestaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class InventarioPatrimonialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * CP-01 (RF-01, RNF-02): Inicio de sesión con DNI o correo válido y rechazo de credenciales inválidas.
     */
    public function test_cp01_autenticacion_por_dni_o_correo_y_bloqueo_credenciales_invalidas(): void
    {
        // 1. Credenciales inválidas deben rechazarse con mensaje controlado
        $fallo = $this->post('/login', [
            'usu_dni' => '12345678',
            'password' => 'clave_incorrecta',
        ]);
        $fallo->assertSessionHasErrors('usu_dni');
        $this->assertGuest();

        // 2. Acceso válido mediante DNI
        $okDni = $this->post('/login', [
            'usu_dni' => '12345678',
            'password' => 'admin123',
        ]);
        $okDni->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();

        $this->post('/logout');
        $this->assertGuest();

        // 3. Acceso válido mediante correo electrónico institucional (insensible a mayúsculas)
        $okCorreo = $this->post('/login', [
            'usu_dni' => 'ADMIN@ADMIN.COM',
            'password' => 'admin123',
        ]);
        $okCorreo->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    }

    /**
     * CP-02 (RF-02): Usuario con rol Operador recibe HTTP 403 al intentar acceder a rutas administrativas.
     */
    public function test_cp02_control_de_acceso_por_roles_bloquea_operador_con_http_403(): void
    {
        $operador = \App\Models\Usuario::where('usu_dni', '87654321')->firstOrFail();

        $this->actingAs($operador)
            ->get('/dashboard/usuarios')
            ->assertStatus(403);

        $this->actingAs($operador)
            ->post('/dashboard/periodo/1/cerrar')
            ->assertStatus(403);

        // Pero sí puede consultar el padrón maestro
        $this->actingAs($operador)
            ->get('/padron')
            ->assertStatus(200);
    }

    /**
     * CP-03 (RF-03, RF-04): Ingesta ETL procesa filas válidas y marca filas con fechas mal formateadas o códigos vacíos sin abortar el lote.
     */
    public function test_cp03_ingesta_etl_sanea_fechas_invalidas_y_campos_vacios_sin_detener_lote(): void
    {
        config(['services.google_sheets.webapp_url' => 'https://script.google.com/macros/s/fake-itel/exec']);

        Http::fake([
            'script.google.com/*' => Http::response([
                'data' => [
                    [
                        'codigo' => '740899500001',
                        'denominacion' => 'computadora personal',
                        'marca' => 'HP',
                        'modelo' => 'ProDesk 400',
                        'fecha' => '15/09/2026', // Formato latino DD/MM/YYYY -> corregido a 2026-09-15
                        'estado' => 'Bueno',
                        'ubicacion' => 'Laboratorio 01',
                    ],
                    [
                        'codigo' => '740899500002',
                        'denominacion' => 'Monitor LED',
                        'fecha' => '2026-99-99', // Fecha inválida -> marcado OBSERVADO
                        'estado' => 'Bueno',
                        'ubicacion' => 'Laboratorio 01',
                    ],
                    [
                        'codigo' => '', // Código vacío -> marcado OBSERVADO
                        'denominacion' => 'Teclado USB sin código',
                        'fecha' => '2026-09-16',
                    ],
                ],
            ], 200),
        ]);

        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();
        $this->actingAs($admin)
            ->post('/sincronizar-sheets')
            ->assertRedirect();

        $this->assertEquals(3, DB::table('bd_staging_censo')->count());
        $this->assertEquals(1, DB::table('bd_staging_censo')->where('stg_estado_validacion', 'VALIDO')->count());
        $this->assertEquals(2, DB::table('bd_staging_censo')->where('stg_estado_validacion', 'OBSERVADO')->count());

        $filaValida = DB::table('bd_staging_censo')->where('codigo_patrimonial', '740899500001')->first();
        $this->assertNotNull($filaValida);
        $this->assertEquals('2026-09-15', $filaValida->fecha_censo);
        $this->assertEquals(64, strlen((string) $filaValida->stg_hash));
    }

    /**
     * CP-04 (RNF-04): Reenvío consecutivo del mismo lote genera cero duplicados gracias a SHA-256 + ON CONFLICT.
     */
    public function test_cp04_idempotencia_etl_sha256_y_on_conflict_evita_duplicados(): void
    {
        $lote = [
            [
                'codigo' => '740899500101',
                'denominacion' => 'Switch Administrable 24 Puertos',
                'marca' => 'Cisco',
                'modelo' => 'Catalyst 2960',
                'serie' => 'FOC1928X1',
                'fecha' => '2026-10-01',
                'anio_auditoria' => 2026,
                'estado' => 'BUENO',
                'ubicacion' => 'GABINETE DE TELECOMUNICACIONES',
            ],
            [
                'codigo' => '740899500102',
                'denominacion' => 'Router Institucional',
                'marca' => 'MikroTik',
                'modelo' => 'CCR1009',
                'serie' => 'MTK99812',
                'fecha' => '2026-10-01',
                'anio_auditoria' => 2026,
                'estado' => 'BUENO',
                'ubicacion' => 'GABINETE DE TELECOMUNICACIONES',
            ],
        ];

        $ingesta = app(IngestaService::class);
        $primera = $ingesta->ingestarLote($lote);
        $segunda = $ingesta->ingestarLote($lote);

        $this->assertEquals(2, $primera['insertados']);
        $this->assertEquals(0, $primera['duplicados']);

        $this->assertEquals(0, $segunda['insertados']);
        $this->assertEquals(2, $segunda['duplicados']);
        $this->assertEquals(2, DB::table('bd_staging_censo')->count());
    }

    /**
     * CP-05 (RF-05, RF-06, RF-08): Aprobación en bloque crea catálogos faltantes y consolida activos de forma atómica.
     */
    public function test_cp05_consolidacion_atomica_crea_catalogos_y_actualiza_padron_y_censo(): void
    {
        $ingesta = app(IngestaService::class);
        $ingesta->ingestarLote([
            [
                'codigo' => 'S/C20261203000A',
                'denominacion' => 'Proyector Multimedia Laser',
                'marca' => 'Epson',
                'modelo' => 'PowerLite L200W',
                'tipo' => 'Equipo Audiovisual',
                'color' => 'Blanco',
                'serie' => 'EPS-8821',
                'fecha' => '2026-10-10',
                'anio_auditoria' => 2026,
                'estado' => 'BUENO',
                'ubicacion' => 'Laboratorio de Redes 02',
            ],
        ]);

        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();
        $this->actingAs($admin)
            ->post('/aprobar-lote')
            ->assertRedirect();

        $this->assertDatabaseHas('mar_marcas', ['mar_nombre' => 'EPSON']);
        $this->assertDatabaseHas('bd_ubicaciones', ['ubi_nombre' => 'LABORATORIO DE REDES 02']);
        $this->assertDatabaseHas('bd_activos_maestro', ['act_codigo' => 'S/C20261203000A']);
        $this->assertEquals(0, DB::table('bd_staging_censo')->where('stg_estado_validacion', 'VALIDO')->count());
        $this->assertEquals(1, DB::table('bd_censo_campo')->count());
    }

    /**
     * Lote mixto en Google Sheets (histórico 2025 cerrado + nuevos datos 2026 abierto):
     * debe omitir 2025 sin alterar su histórico y consolidar 2026 sin lanzar error 403.
     */
    public function test_lote_mixto_omite_periodo_cerrado_2025_y_aprueba_periodo_abierto_2026(): void
    {
        // Crear y cerrar período histórico 2025
        $per2025 = DB::table('bd_periodos_fiscales')->insertGetId([
            'per_anio' => 2025,
            'per_cerrado' => 1,
            'per_fecha_cierre' => '2025-12-31',
        ], 'per_id');

        // Insertar en staging una fila histórica de 2025 (como si ya estuviera en tránsito) y una nueva de 2026
        DB::table('bd_staging_censo')->insert([
            [
                'codigo_patrimonial' => '740880370780',
                'denominacion' => 'MONITOR LED',
                'marca' => 'HP',
                'modelo' => 'E24MV G4',
                'fecha_censo' => '2025-08-31',
                'anio_auditoria' => 2025,
                'estado' => 'REGULAR',
                'constatado_actual' => 'CENSADO',
                'alerta_movimiento' => 'SIN VARIACIÓN',
                'ubicacion' => 'LAB 3',
                'dni_auditor' => 'SISTEMA',
                'stg_hash' => hash('sha256', 'hist-2025'),
                'stg_estado_validacion' => 'VALIDO',
            ],
            [
                'codigo_patrimonial' => '740880370780',
                'denominacion' => 'MONITOR LED',
                'marca' => 'HP',
                'modelo' => 'E24MV G4',
                'fecha_censo' => '2026-12-10',
                'anio_auditoria' => 2026,
                'estado' => 'BUENO',
                'constatado_actual' => 'CENSADO',
                'alerta_movimiento' => 'REUBICADO',
                'ubicacion' => 'LAB 1',
                'dni_auditor' => 'SISTEMA',
                'stg_hash' => hash('sha256', 'nuevo-2026'),
                'stg_estado_validacion' => 'VALIDO',
            ],
        ]);

        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();
        $resp = $this->actingAs($admin)->post('/aprobar-lote');
        $resp->assertRedirect();
        $resp->assertSessionHas('success');

        // 2025 permanece intacto (sin censo nuevo creado para per2025) y 2026 sí fue consolidado
        $this->assertEquals(0, DB::table('cen_censos')->where('per_id', $per2025)->count());
        $this->assertEquals(1, DB::table('bd_censo_campo')->count());
        $this->assertEquals(0, DB::table('bd_staging_censo')->count());
    }

    /**
     * CP-06 (RF-11, RNF-05): Búsqueda filtrada insensible a mayúsculas/minúsculas responde en < 2 segundos.
     */
    public function test_cp06_busqueda_filtrada_insensible_a_mayusculas_y_rendimiento(): void
    {
        $ingesta = app(IngestaService::class);
        $ingesta->ingestarLote([
            [
                'codigo' => '740800009911',
                'denominacion' => 'ESTACION DE TRABAJO DELL OPTIPLEX',
                'marca' => 'DELL',
                'modelo' => 'OPTIPLEX 7090',
                'serie' => 'DLL-7090-XYZ',
                'fecha' => '2026-10-12',
                'anio_auditoria' => 2026,
                'estado' => 'BUENO',
                'ubicacion' => 'LABORATORIO 03',
            ],
        ]);
        $ingesta->aprobarLote(1);

        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();

        $inicio = microtime(true);
        $resp = $this->actingAs($admin)->get('/dashboard?periodo=1&buscar=optiplex+dll-7090');
        $duracionSegundos = microtime(true) - $inicio;

        $resp->assertStatus(200);
        $resp->assertSee('740800009911');
        $this->assertLessThan(2.0, $duracionSegundos);
    }

    /**
     * CP-07 (RNF-07): Generación de etiquetas QR ISO/IEC 18004 y ficha técnica responsiva con códigos con barra (/).
     */
    public function test_cp07_generacion_etiquetas_qr_y_ficha_tecnica_responsiva_con_historial(): void
    {
        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();

        $this->actingAs($admin)->post('/admin/activos/store', [
            'codigo_patrimonial' => 'S/C20261203000A',
            'denominacion' => 'SERVIDOR RACK DELL POWEREDGE',
            'serie' => 'SRV-001',
            'est_id' => 1,
        ])->assertRedirect();

        // 1. Plancha de etiquetas QR en SVG y exportación directa en PDF
        $qrPage = $this->actingAs($admin)->get('/activos/etiquetas-qr?codigo=S/C20261203000A');
        $qrPage->assertStatus(200);
        $qrPage->assertSee('<svg', false);
        $qrPage->assertSee('S/C20261203000A');

        $qrPdf = $this->actingAs($admin)->get('/activos/etiquetas-qr?codigo=S/C20261203000A&formato=pdf');
        $qrPdf->assertStatus(200);
        $this->assertStringStartsWith('%PDF', (string) $qrPdf->getContent());

        // 2. Ficha móvil accesible por URL del código QR (incluyendo '/')
        $operador = \App\Models\Usuario::where('usu_dni', '87654321')->firstOrFail();
        $ficha = $this->actingAs($operador)->get('/activos/ficha/S/C20261203000A');
        $ficha->assertStatus(200);
        $ficha->assertSee('SERVIDOR RACK DELL POWEREDGE');
        $ficha->assertSee('CREACION MANUAL');
    }

    /**
     * CP-08 (RF-16, RF-17): Cierre de período congela los registros e impide ediciones por política HTTP 403 y trigger SQL.
     */
    public function test_cp08_cierre_de_periodo_fiscal_congela_edicion_con_403_y_trigger_sql(): void
    {
        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();

        $this->actingAs($admin)->post('/admin/activos/store', [
            'codigo_patrimonial' => '740811112222',
            'denominacion' => 'LAPTOP LENOVO THINKPAD',
            'est_id' => 1,
        ]);

        // Cerrar período fiscal 2026 (per_id = 1)
        $this->actingAs($admin)
            ->post('/dashboard/periodo/1/cerrar')
            ->assertRedirect();

        $this->assertEquals(1, DB::table('bd_periodos_fiscales')->where('per_id', 1)->value('per_cerrado'));

        // Intento de edición vía HTTP debe devolver 403 y auditar el bloqueo
        $this->actingAs($admin)->put('/dashboard/activos/740811112222', [
            'denominacion' => 'INTENTO CAMBIO ILEGAL',
            'per_id' => 1,
        ])->assertStatus(403);

        $this->assertDatabaseHas('aud_bitacora_trazabilidad', [
            'aud_accion' => 'BLOQUEO PERIODO CERRADO',
        ]);

        // Intento de modificación directa en BD sobre bd_censo_campo también es rechazado por trigger SQL
        $this->expectException(QueryException::class);
        DB::table('bd_censo_campo')->update(['cdk_estado_limpieza' => 'ALTERADO']);
    }

    /**
     * CP-09 (RF-13, RNF-03): Ejecución directa de UPDATE o DELETE sobre aud_bitacora_trazabilidad es rechazada por trigger.
     */
    public function test_cp09_bitacora_inmutable_rechaza_update_y_delete_mediante_trigger_sql(): void
    {
        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();
        $this->actingAs($admin)->post('/admin/activos/store', [
            'codigo_patrimonial' => '740833334444',
            'denominacion' => 'OSCILOSCOPIO DIGITAL',
            'est_id' => 1,
        ]);

        $audId = DB::table('aud_bitacora_trazabilidad')->value('aud_id');
        $this->assertNotNull($audId);

        // 1. Verificar rechazo de UPDATE directo
        $updateBloqueado = false;
        try {
            DB::table('aud_bitacora_trazabilidad')
                ->where('aud_id', $audId)
                ->update(['aud_detalle' => 'ADULTERADO']);
        } catch (QueryException) {
            $updateBloqueado = true;
        }
        $this->assertTrue($updateBloqueado, 'El trigger de BD debe bloquear sentencias UPDATE sobre aud_bitacora_trazabilidad.');

        // 2. Verificar rechazo de DELETE directo
        $deleteBloqueado = false;
        try {
            DB::table('aud_bitacora_trazabilidad')
                ->where('aud_id', $audId)
                ->delete();
        } catch (QueryException) {
            $deleteBloqueado = true;
        }
        $this->assertTrue($deleteBloqueado, 'El trigger de BD debe bloquear sentencias DELETE sobre aud_bitacora_trazabilidad.');
    }

    /**
     * CP-10 (RF-09, RF-10, RNF-06): Exportación íntegra a PDF (.pdf) y Excel (.xlsx) operando localmente en < 2 s.
     */
    public function test_cp10_exportacion_pdf_y_excel_xlsx_operando_sin_acceso_externo_en_lan(): void
    {
        Http::preventStrayRequests(); // Garantiza cero conexiones HTTP externas durante la prueba

        $admin = \App\Models\Usuario::where('usu_dni', '12345678')->firstOrFail();
        $this->actingAs($admin)->post('/admin/activos/store', [
            'codigo_patrimonial' => '740855556666',
            'denominacion' => 'ACCESS POINT UBIQUITI UNIFI',
            'serie' => 'UBNT-2026',
            'est_id' => 1,
        ]);

        // 1. Exportación PDF (< 2 s, sin red externa)
        $t0 = microtime(true);
        $pdfResp = $this->actingAs($admin)->post('/admin/reportes/generar', [
            'formato' => 'pdf',
            'columnas' => ['codigo_patrimonial', 'denominacion', 'serie', 'estado'],
        ]);
        $tPdf = microtime(true) - $t0;

        $pdfResp->assertStatus(200);
        $this->assertStringStartsWith('%PDF', (string) $pdfResp->getContent());
        $this->assertLessThan(2.0, $tPdf);

        // 2. Exportación Excel real .xlsx (< 2 s, contenedor OpenXML válido)
        $t1 = microtime(true);
        $xlsxResp = $this->actingAs($admin)->post('/admin/reportes/generar', [
            'formato' => 'xlsx',
            'columnas' => ['codigo_patrimonial', 'denominacion', 'serie', 'estado'],
        ]);
        $tXlsx = microtime(true) - $t1;

        $xlsxResp->assertStatus(200);
        $this->assertLessThan(2.0, $tXlsx);

        $file = $xlsxResp->baseResponse->getFile();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('740855556666', $sheetXml);
        $this->assertStringContainsString('ACCESS POINT UBIQUITI UNIFI', $sheetXml);
    }
}
