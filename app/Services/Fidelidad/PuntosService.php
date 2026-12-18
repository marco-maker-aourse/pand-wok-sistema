<?php

namespace App\Services\Fidelidad;

use App\Models\Cliente;
use App\Models\Fidelidad\MovimientoPuntos;
use App\Models\Fidelidad\Premio;
use App\Models\Venta;
use App\Services\Restaurante\CobrarPedidoService;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Programa de puntos: cada sol pagado por un cliente identificado (DNI/RUC)
 * suma un punto; los puntos se canjean en caja por los premios publicados.
 * El saldo vive en catalogos.clientes.puntos y el historial en movimientos_puntos.
 */
class PuntosService
{
    /** Soles que hay que pagar para ganar un punto. */
    public const SOLES_POR_PUNTO = 1;

    /** Puntos que gana una compra: se redondea hacia abajo (S/ 45.90 = 45 puntos). */
    public static function puntosPorMonto(float $total): int
    {
        return max(0, (int) floor(round($total, 2) / self::SOLES_POR_PUNTO));
    }

    /**
     * Suma los puntos de una venta recién registrada. Se llama dentro de la
     * transacción de la venta: si la venta se revierte, los puntos también.
     * Devuelve los puntos sumados (0 si el cliente no está identificado).
     */
    public function acumularPorVenta(Venta $venta): int
    {
        $puntos = self::puntosPorMonto((float) $venta->total_venta);
        if ($puntos === 0 || ! $venta->id_cliente) {
            return 0;
        }

        $cliente = Cliente::query()->with('tipoDocumento:id_tipo_documento,codigo_sunat')->lockForUpdate()->find($venta->id_cliente);
        if (! $cliente || ! CobrarPedidoService::clienteIdentificado($cliente)) {
            return 0;
        }
        if (MovimientoPuntos::query()->where('id_venta', $venta->id_venta)->where('tipo', MovimientoPuntos::ACUMULA)->exists()) {
            return 0;
        }

        $saldo = (int) $cliente->puntos + $puntos;
        // Actualización directa: el saldo de puntos no se registra como cambio de ficha en la auditoría.
        Cliente::query()->whereKey($cliente->id_cliente)->update(['puntos' => $saldo]);
        MovimientoPuntos::create([
            'id_cliente' => $cliente->id_cliente,
            'tipo' => MovimientoPuntos::ACUMULA,
            'puntos' => $puntos,
            'saldo_resultante' => $saldo,
            'id_venta' => $venta->id_venta,
            'id_usuario' => $venta->id_usuario,
            'id_sucursal' => $venta->id_sucursal,
            'descripcion' => "Compra {$venta->serie}-{$venta->correlativo} por S/ ".number_format((float) $venta->total_venta, 2),
        ]);

        return $puntos;
    }

    /** Canje en caja: descuenta los puntos y, si el premio tiene stock, una unidad. */
    public function canjear(int $idCliente, int $idPremio, int $idUsuario, int $idSucursal): MovimientoPuntos
    {
        return DB::transaction(function () use ($idCliente, $idPremio, $idUsuario, $idSucursal): MovimientoPuntos {
            $cliente = Cliente::query()->lockForUpdate()->find($idCliente);
            $premio = Premio::query()->lockForUpdate()->find($idPremio);
            if (! $cliente) {
                throw new DomainException('El cliente no existe.');
            }
            if (! $premio || ! $premio->disponible()) {
                throw new DomainException('El premio ya no está disponible.');
            }
            if ((int) $cliente->puntos < $premio->puntos) {
                $faltan = $premio->puntos - (int) $cliente->puntos;
                throw new DomainException("Le faltan {$faltan} puntos para este premio.");
            }

            $saldo = (int) $cliente->puntos - $premio->puntos;
            Cliente::query()->whereKey($cliente->id_cliente)->update(['puntos' => $saldo]);
            if ($premio->stock !== null) {
                Premio::query()->whereKey($premio->id_premio)->decrement('stock');
            }

            return MovimientoPuntos::create([
                'id_cliente' => $cliente->id_cliente,
                'tipo' => MovimientoPuntos::CANJE,
                'puntos' => -$premio->puntos,
                'saldo_resultante' => $saldo,
                'id_premio' => $premio->id_premio,
                'id_usuario' => $idUsuario,
                'id_sucursal' => $idSucursal,
                'descripcion' => "Canje: {$premio->nombre}",
            ]);
        }, 3);
    }

    /**
     * Ajuste manual (corrección o cortesía): suma o resta puntos con un motivo que
     * queda en el historial. El saldo nunca queda negativo.
     */
    public function ajustar(int $idCliente, int $puntos, string $motivo, int $idUsuario, int $idSucursal): MovimientoPuntos
    {
        if ($puntos === 0) {
            throw new DomainException('Indica cuántos puntos sumar o restar.');
        }

        return DB::transaction(function () use ($idCliente, $puntos, $motivo, $idUsuario, $idSucursal): MovimientoPuntos {
            $cliente = Cliente::query()->lockForUpdate()->find($idCliente);
            if (! $cliente) {
                throw new DomainException('El cliente no existe.');
            }
            $saldo = (int) $cliente->puntos + $puntos;
            if ($saldo < 0) {
                throw new DomainException("El cliente solo tiene {$cliente->puntos} puntos; no se le pueden restar ".abs($puntos).'.');
            }

            Cliente::query()->whereKey($cliente->id_cliente)->update(['puntos' => $saldo]);

            return MovimientoPuntos::create([
                'id_cliente' => $cliente->id_cliente,
                'tipo' => MovimientoPuntos::AJUSTE,
                'puntos' => $puntos,
                'saldo_resultante' => $saldo,
                'id_usuario' => $idUsuario,
                'id_sucursal' => $idSucursal,
                'descripcion' => 'Ajuste: '.trim($motivo),
            ]);
        }, 3);
    }

    /**
     * Nombre de la consulta pública, al estilo de Yape: el primer nombre
     * completo y las demás palabras (máximo dos) solo con su inicial.
     * "MARCO ANTONIO DE LA CRUZ" → "Marco A* D*".
     */
    public static function nombreParcial(?string $nombre, ?string $documento = null): string
    {
        if (trim((string) $nombre) === '') {
            return 'Cliente';
        }
        if (\App\Services\Mensajes\PlantillaWhatsapp::esEmpresa($documento)) {
            $palabras = array_slice(preg_split('/\s+/u', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 3);
            $primera = \App\Support\NombrePersona::titulo(array_shift($palabras));

            return implode(' ', [$primera, ...array_map(fn (string $p): string => mb_strtoupper(mb_substr($p, 0, 1)).'*', $palabras)]);
        }

        $partes = \App\Support\NombrePersona::partes($nombre);
        $primero = \App\Support\NombrePersona::titulo($partes['nombres'][0] ?? $partes['apellidos'][0]);
        $iniciales = array_map(fn (string $apellido): string => mb_substr($apellido, 0, 1).'*', $partes['apellidos']);

        return implode(' ', [$primero, ...$iniciales]);
    }
}
