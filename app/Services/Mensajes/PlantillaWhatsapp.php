<?php

namespace App\Services\Mensajes;

use App\Support\NombrePersona;

/**
 * Mensajes de WhatsApp editables en Datos Generales. Cada plantilla admite
 * variables entre llaves; las que no se conocen quedan tal cual.
 */
class PlantillaWhatsapp
{
    public const COMPROBANTE = 'comprobante';
    public const PUNTOS = 'puntos';

    /** Variables disponibles por plantilla, con su explicación para la pantalla. */
    public const VARIABLES = [
        self::COMPROBANTE => [
            'cliente' => 'Primer nombre del cliente',
            'empresa' => 'Nombre comercial',
            'tipo' => 'boleta o factura',
            'numero' => 'Serie y número',
            'total' => 'Importe, p. ej. 45.90',
            'enlace' => 'Enlace al PDF',
            'dias' => 'Días de vigencia del enlace',
            'puntos' => 'Saldo de puntos del cliente',
        ],
        self::PUNTOS => [
            'cliente' => 'Primer nombre del cliente',
            'empresa' => 'Nombre comercial',
            'puntos' => 'Saldo de puntos del cliente',
            'enlace' => 'Enlace a la página de puntos',
        ],
    ];

    public const POR_DEFECTO = [
        self::COMPROBANTE => "¡Hola {cliente}! 👋\nMuchas gracias por tu visita a {empresa} 🥢\n\nTe compartimos tu {tipo} {numero} por S/ {total} 🧾\n{enlace}\n\nEl enlace estará disponible durante {dias} días.\n¡Te esperamos pronto! 😊",
        self::PUNTOS => "¡Hola {cliente}! 👋\nEn {empresa} cada sol de tus compras suma un punto ⭐\nHoy tienes {puntos} puntos acumulados 🎉\n\nMira las promos que puedes canjear y consulta tu saldo aquí:\n{enlace}\n\n¡Gracias por elegirnos! 🥢",
    ];

    /** Longitud máxima de una plantilla (WhatsApp acepta textos largos, pero se busca un mensaje breve). */
    public const MAXIMO = 1000;

    public static function plantilla(string $tipo, ?string $personalizada): string
    {
        return filled($personalizada) ? (string) $personalizada : self::POR_DEFECTO[$tipo];
    }

    /** @param array<string, string|int|float|null> $valores */
    public static function armar(string $plantilla, array $valores): string
    {
        // Sin nombre de cliente, "Hola {cliente}," queda "Hola,".
        if (blank($valores['cliente'] ?? null)) {
            $plantilla = preg_replace('/\s*\{cliente\}/u', '', $plantilla);
        }

        $reemplazos = [];
        foreach ($valores as $clave => $valor) {
            $reemplazos['{'.$clave.'}'] = (string) $valor;
        }

        return trim(strtr($plantilla, $reemplazos));
    }

    /**
     * Nombre para el saludo: solo el primer nombre de la persona ("Marco"), o la
     * razón social de una empresa (RUC 20), en mayúsculas y minúsculas.
     */
    public static function nombreCliente(?string $nombre, ?string $documento): ?string
    {
        $nombre = trim((string) $nombre);
        if ($nombre === '' || preg_match('/^0+$/', (string) $documento)) {
            return null;
        }
        if (self::esEmpresa($documento)) {
            return NombrePersona::titulo($nombre);
        }

        return NombrePersona::primerNombre($nombre);
    }

    public static function esEmpresa(?string $documento): bool
    {
        return strlen((string) $documento) === 11 && str_starts_with((string) $documento, '20');
    }
}
