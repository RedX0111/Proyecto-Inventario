<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Middleware\CheckRol;
use Illuminate\Support\Facades\Route;

// 1. Rutas Públicas (Autenticación)
Route::get('/', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// 2. Rutas Protegidas (Requieren sesión autenticada)
Route::middleware(['auth'])->group(function () {

    // Rutas exclusivas para ADMINISTRADOR
    Route::middleware([CheckRol::class . ':ADMINISTRADOR'])->group(function () {
        Route::get('/dashboard', [AdminController::class, 'index'])->name('admin.dashboard');
        Route::post('/sincronizar-sheets', [AdminController::class, 'jalarDataDeSheets'])->name('admin.sincronizar');
        Route::post('/aprobar-lote', [AdminController::class, 'aprobarLote'])->name('admin.aprobarLote');
        Route::delete('/staging/observados', [AdminController::class, 'descartarObservadosStaging'])->name('admin.staging.descartar');

        // Gestión de períodos fiscales (apertura y cierre con congelamiento)
        Route::post('/dashboard/periodos', [AdminController::class, 'crearPeriodo'])->name('admin.crearPeriodo');
        Route::post('/dashboard/periodo/{id}/cerrar', [AdminController::class, 'cerrarPeriodo'])->name('admin.cerrarPeriodo');

        // Gestión de activos patrimoniales
        Route::post('/admin/activos/store', [AdminController::class, 'activosStore'])->name('activos.store');
        Route::put('/dashboard/activos/{codigo}', [AdminController::class, 'activosUpdate'])
            ->where('codigo', '.*')
            ->name('admin.activos.update');

        // Gestión de catálogos normalizados
        Route::get('/admin/catalogos', [AdminController::class, 'catalogosIndex'])->name('admin.catalogos');
        Route::post('/admin/catalogos/store', [AdminController::class, 'catalogosStore'])->name('admin.catalogos.store');
        Route::put('/admin/catalogos/update', [AdminController::class, 'catalogosUpdate'])->name('admin.catalogos.update');
        Route::post('/admin/catalogos/merge', [AdminController::class, 'catalogosMerge'])->name('admin.catalogos.merge');
        Route::delete('/admin/catalogos/destroy', [AdminController::class, 'catalogosDestroy'])->name('admin.catalogos.destroy');

        // Reportes institucionales (PDF, Excel .xlsx, CSV)
        Route::get('/admin/reportes/configurar', [AdminController::class, 'reportesConfig'])->name('admin.reportes.config');
        Route::post('/admin/reportes/generar', [AdminController::class, 'reportesGenerar'])->name('admin.reportes.generar');
        Route::get('/admin/reportes/descargar-pdf', [AdminController::class, 'generarReportePdf'])->name('admin.reportes.pdf');

        // Validación masiva CSV e individual de Patrimonio
        Route::get('/admin/validar-patrimonio', [AdminController::class, 'validarPatrimonioIndex'])->name('admin.validarPatrimonio');
        Route::post('/admin/validar-patrimonio/procesar', [AdminController::class, 'validarPatrimonioIndex'])->name('admin.validarPatrimonio.procesar');
        Route::post('/admin/validar-patrimonio/individual', [AdminController::class, 'validarPatrimonioProcesar'])->name('admin.validarPatrimonio.individual');

        // Bitácora general de auditoría inmutable
        Route::get('/admin/bitacora', [AdminController::class, 'bitacoraIndex'])->name('admin.bitacora');

        // CRUD de Usuarios y Roles
        Route::get('/dashboard/usuarios', [AdminController::class, 'usuariosIndex'])->name('admin.usuarios.index');
        Route::post('/dashboard/usuarios', [AdminController::class, 'usuariosStore'])->name('admin.usuarios.store');
        Route::put('/dashboard/usuarios/{id}', [AdminController::class, 'usuariosUpdate'])->name('admin.usuarios.update');
        Route::delete('/dashboard/usuarios/{id}', [AdminController::class, 'usuariosDestroy'])->name('admin.usuarios.destroy');
    });

    // Rutas para OPERADOR, AUDITOR_LIMPIEZA y ADMINISTRADOR
    Route::middleware([CheckRol::class . ':AUDITOR_LIMPIEZA,OPERADOR,ADMINISTRADOR'])->group(function () {
        Route::get('/limpieza', [AuditoriaController::class, 'bandejaLimpieza'])->name('auditoria.limpieza');
        Route::post('/limpieza/conciliar', [AuditoriaController::class, 'conciliarCenso'])->name('auditoria.conciliar');
        Route::get('/activos/etiquetas-qr', [AuditoriaController::class, 'etiquetasQr'])->name('activos.etiquetasQr');
        Route::get('/activos/ficha/{codigo}', [AuditoriaController::class, 'fichaActivo'])
            ->where('codigo', '.*')
            ->name('activos.ficha');
    });

    // Padrón Maestro (Consulta general filtrada + escáner QR)
    Route::get('/padron', [AuditoriaController::class, 'padronMaestro'])->name('auditoria.padron');
});
