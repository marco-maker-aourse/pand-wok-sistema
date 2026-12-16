<?php

namespace App\Models\Fidelidad;

use App\Models\Cliente;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de puntos: lo que suma cada venta y lo que resta cada canje. */
class MovimientoPuntos extends Model
{
    public const ACUMULA = 'ACUMULA';
    public const CANJE = 'CANJE';
    public const AJUSTE = 'AJUSTE';

    protected $table = 'restaurante.movimientos_puntos';
    protected $primaryKey = 'id_movimiento';
    public $timestamps = false;

    protected $fillable = ['id_cliente', 'tipo', 'puntos', 'saldo_resultante', 'id_venta', 'id_premio', 'id_usuario', 'id_sucursal', 'descripcion'];

    protected $casts = [
        'puntos' => 'integer',
        'saldo_resultante' => 'integer',
        'ocurrido_en' => 'datetime',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente', 'id_cliente');
    }

    public function premio(): BelongsTo
    {
        return $this->belongsTo(Premio::class, 'id_premio', 'id_premio');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'id_venta', 'id_venta');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }
}
