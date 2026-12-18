<?php

namespace App\Support;

/**
 * Separa el nombre de una persona como lo entrega RENIEC: primero los dos
 * apellidos y luego los nombres ("DE LA CRUZ TAIPE MARCO ANTONIO"), o con coma
 * ("CASTILLO TERRONES, JOSE PEDRO"). Los apellidos compuestos con partículas
 * (de, la, del, san…) se tratan como un solo apellido.
 */
class NombrePersona
{
    private const PARTICULAS = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'SAN', 'SANTA', 'DA', 'DI', 'MC', 'VON', 'VAN'];

    /** @return array{apellidos: list<string>, nombres: list<string>} */
    public static function partes(?string $nombre): array
    {
        $texto = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $nombre)));
        if ($texto === '') {
            return ['apellidos' => [], 'nombres' => []];
        }

        if (str_contains($texto, ',')) {
            [$apellidos, $nombres] = array_map('trim', explode(',', $texto, 2));

            return ['apellidos' => self::agrupar($apellidos), 'nombres' => self::palabras($nombres)];
        }

        $grupos = self::agrupar($texto);

        return match (true) {
            count($grupos) >= 3 => ['apellidos' => array_slice($grupos, 0, 2), 'nombres' => array_slice($grupos, 2)],
            count($grupos) === 2 => ['apellidos' => [$grupos[0]], 'nombres' => [$grupos[1]]],
            default => ['apellidos' => [], 'nombres' => $grupos],
        };
    }

    /** Solo el primer nombre, en tipo título: "Marco". Null si no hay nombre. */
    public static function primerNombre(?string $nombre): ?string
    {
        $primero = self::partes($nombre)['nombres'][0] ?? null;

        return $primero === null ? null : self::titulo($primero);
    }

    /** Tipo título; las siglas con punto (S.A.C., E.I.R.L.) quedan en mayúsculas. */
    public static function titulo(string $texto): string
    {
        $palabras = preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(fn (string $p): string => str_contains($p, '.') ? mb_strtoupper($p) : mb_convert_case(mb_strtolower($p), MB_CASE_TITLE), $palabras));
    }

    /** @return list<string> */
    private static function palabras(string $texto): array
    {
        return preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** "DE LA CRUZ TAIPE" → ["DE LA CRUZ", "TAIPE"]. @return list<string> */
    private static function agrupar(string $texto): array
    {
        $grupos = [];
        $pendiente = [];
        foreach (self::palabras($texto) as $palabra) {
            $pendiente[] = $palabra;
            if (! in_array($palabra, self::PARTICULAS, true)) {
                $grupos[] = implode(' ', $pendiente);
                $pendiente = [];
            }
        }
        if ($pendiente !== []) {
            $grupos[] = implode(' ', $pendiente);
        }

        return $grupos;
    }
}
