<?php

namespace App\Models;

use App\Services\QrCodeService;
use App\Support\SqlCompat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ActivoMaestro extends Model
{
    protected $table = 'bd_activos_maestro';
    protected $primaryKey = 'act_id';
    protected $guarded = [];

    public function modelo()
    {
        return $this->belongsTo(Modelo::class, 'mod_id', 'mod_id');
    }

    public function color()
    {
        return $this->belongsTo(Color::class, 'col_id', 'col_id');
    }

    public function clasificador()
    {
        return $this->belongsTo(Clasificador::class, 'cla_id', 'cla_id');
    }

    public function censoCampo()
    {
        return $this->hasOne(CensoCampo::class, 'act_id', 'act_id');
    }

    public function censosHistoricos()
    {
        return $this->hasMany(CensoCampo::class, 'act_id', 'act_id');
    }

    public function bitacoras()
    {
        return $this->hasMany(BitacoraTrazabilidad::class, 'act_id', 'act_id');
    }

    public function esProvisional(): bool
    {
        return (int) $this->act_es_temporal === 1;
    }

    public function urlFichaQr(): string
    {
        return route('activos.ficha', ['codigo' => $this->act_codigo]);
    }

    public function generarCodigoQR(int $sizePx = 160): string
    {
        return app(QrCodeService::class)->generarSvg($this->urlFichaQr(), $sizePx);
    }

    public function scopeBuscar(Builder $query, ?string $termino): Builder
    {
        $texto = trim((string) $termino);
        if ($texto === '') {
            return $query;
        }

        $op = SqlCompat::ilikeOp();

        return $query->where(function (Builder $q) use ($texto, $op) {
            $q->where('act_codigo', $op, "%{$texto}%")
                ->orWhere('act_denominacion', $op, "%{$texto}%")
                ->orWhere('act_serie', $op, "%{$texto}%");
        });
    }
}
