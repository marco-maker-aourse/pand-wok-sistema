<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Series y correlativos de comprobantes de una sucursal (única fuente de numeración). */
class SerieSucursal extends Model
{
    use \App\Models\Concerns\Auditable;

    public const AUDITORIA_ENTIDAD = 'Series de comprobantes';

    protected $table = 'configuracion.series_sucursal';

    protected $primaryKey = 'id_sucursal';

    public $incrementing = false;

    protected $fillable = ['id_sucursal', 'serie_boleta', 'ult_nro_boleta', 'serie_factura', 'ult_nro_factura', 'serie_guia', 'serie_nota_venta', 'ult_nro_nota_venta'];

    protected function casts(): array
    {
        return ['ult_nro_boleta' => 'integer', 'ult_nro_factura' => 'integer', 'ult_nro_nota_venta' => 'integer'];
    }
}
