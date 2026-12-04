<?php

namespace App\Console\Commands;

use App\Services\IngestaService;
use Illuminate\Console\Command;

class SincronizarCensoCommand extends Command
{
    protected $signature = 'censo:sync';
    protected $description = 'Sincroniza de forma idempotente (SHA-256 + ON CONFLICT) desde Google Sheets hacia bd_staging_censo';

    public function handle(IngestaService $ingestaService): int
    {
        $url = config('services.google_sheets.webapp_url') ?: env('GOOGLE_SHEETS_WEBAPP_URL');

        if (!$url) {
            $this->error('Configura GOOGLE_SHEETS_WEBAPP_URL en tu archivo .env');
            return self::FAILURE;
        }

        $this->info('Extrayendo datos de Google Sheets...');

        try {
            $resultado = $ingestaService->sincronizarDesdeEndpoint($url, 120);

            if ($resultado['total'] === 0) {
                $this->warn('La hoja está vacía. No hay datos que migrar.');
                return self::SUCCESS;
            }

            $this->info(
                "Sincronización completada: {$resultado['insertados']} nuevos en staging "
                . "({$resultado['observados']} observados), {$resultado['duplicados']} duplicados omitidos por SHA-256."
            );

            return self::SUCCESS;
        } catch (\Throwable $th) {
            $this->error('Error durante la ingesta: ' . $th->getMessage());
            return self::FAILURE;
        }
    }
}
