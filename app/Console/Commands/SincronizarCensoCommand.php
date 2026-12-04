<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

class SincronizarCensoCommand extends Command
{
    protected $signature = 'censo:sync';
    protected $description = 'Jala la data de Google Sheets y la inyecta en bd_staging_censo (PostgreSQL)';

    public function handle()
    {
        $url = env('GOOGLE_SHEETS_WEBAPP_URL');

        if (!$url) {
            $this->error("❌ Configura GOOGLE_SHEETS_WEBAPP_URL en tu .env");
            return 1;
        }

        $this->info("📡 Extrayendo datos de Google Sheets...");

        try {
            $response = Http::withoutVerifying()->timeout(120)->get($url);

            if (!$response->successful()) {
                $this->error("❌ Error HTTP ({$response->status()}) conectando al Apps Script.");
                return 1;
            }

            $json = $response->json();
            if (!is_array($json)) {
                $this->error("❌ Respuesta JSON inválida desde Google Sheets.");
                return 1;
            }

            if (isset($json['status']) && $json['status'] === 'error') {
                $this->error("❌ Error en Apps Script: " . ($json['message'] ?? 'Error desconocido'));
                return 1;
            }

            $items = (isset($json['data']) && is_array($json['data'])) ? $json['data'] : $json;

            if (empty($items)) {
                $this->warn("⚠️ La hoja está vacía. No hay datos que migrar.");
                return 0;
            }

            $total = count($items);
            $this->info("📦 Se leyeron {$total} registros. Ingiriendo en bd_staging_censo...");

            $bar = $this->output->createProgressBar($total);
            $bar->start();

            DB::beginTransaction();

            foreach ($items as $item) {
                if (!is_array($item) || empty($item['codigo'])) {
                    $bar->advance();
                    continue;
                }

                $orden = (isset($item['orden']) && trim((string) $item['orden']) !== '')
                    ? (int) $item['orden']
                    : null;

                $constatadoRaw = $item['constatado'] ?? $item['constatado_actual'] ?? 'NO ENCONTRADO';
                $constatado = trim((string) $constatadoRaw) !== ''
                    ? strtoupper(trim((string) $constatadoRaw))
                    : 'NO ENCONTRADO';

                $alertaRaw = $item['alerta_movimiento'] ?? 'SIN VARIACIÓN';
                $alerta = trim((string) $alertaRaw) !== ''
                    ? strtoupper(trim((string) $alertaRaw))
                    : 'SIN VARIACIÓN';

                DB::table('bd_staging_censo')->insert([
                    'stg_orden' => $orden,
                    'codigo_patrimonial' => strtoupper(trim((string) $item['codigo'])),
                    'denominacion' => !empty($item['denominacion']) ? trim((string) $item['denominacion']) : 'SIN DENOMINACION',
                    'marca' => $item['marca'] ?? '',
                    'modelo' => $item['modelo'] ?? '',
                    'tipo' => $item['tipo'] ?? ($item['categoria'] ?? ''),
                    'color' => $item['color'] ?? '',
                    'serie' => $item['serie'] ?? '',
                    'dimensiones' => !empty($item['dimensiones']) ? $item['dimensiones'] : 'SIN DIMENSIONES',
                    'fecha_censo' => !empty($item['fecha']) ? $item['fecha'] : now()->toDateString(),
                    'anio_auditoria' => !empty($item['anio_auditoria']) ? (int) $item['anio_auditoria'] : (int) date('Y'),
                    'estado' => !empty($item['estado']) ? $item['estado'] : 'BUENO',
                    'constatado_actual' => $constatado,
                    'alerta_movimiento' => $alerta,
                    'ubicacion' => !empty($item['ubicacion']) ? $item['ubicacion'] : 'GENERAL',
                    'observaciones' => $item['observaciones'] ?? '',
                    'dni_auditor' => $item['dni_auditor'] ?? ($item['dni_operador'] ?? 'SISTEMA'),
                    'creado_en' => now(),
                ]);

                $bar->advance();
            }

            DB::commit();
            $bar->finish();
            $this->newLine(2);
            $this->info("✅ ¡Sincronización completada! Los datos se cargaron en bd_staging_censo.");

            return 0;

        } catch (\Throwable $th) {
            DB::rollBack();
            $this->newLine();
            $this->error("❌ Error Fatal durante la ingesta: " . $th->getMessage());
            return 1;
        }
    }
}