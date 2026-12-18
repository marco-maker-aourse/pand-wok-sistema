<?php

namespace Tests\Feature;

use App\Services\Fidelidad\PuntosService;
use Tests\TestCase;

/** Reglas del programa de puntos que no dependen de la base de datos. */
class PuntosFidelidadTest extends TestCase
{
    public function test_un_sol_es_un_punto_redondeando_hacia_abajo(): void
    {
        $this->assertSame(45, PuntosService::puntosPorMonto(45.90));
        $this->assertSame(100, PuntosService::puntosPorMonto(100.00));
        $this->assertSame(0, PuntosService::puntosPorMonto(0.99));
        $this->assertSame(0, PuntosService::puntosPorMonto(-5));
        // Evita perder un punto por errores de coma flotante (0.1 + 0.2...).
        $this->assertSame(3, PuntosService::puntosPorMonto(0.1 + 0.2 + 2.7));
    }

    public function test_la_consulta_publica_solo_muestra_iniciales(): void
    {
        // Al estilo de Yape: primer nombre completo, el resto solo con inicial.
        $this->assertSame('Marco D* T*', PuntosService::nombreParcial('DE LA CRUZ TAIPE MARCO ANTONIO', '41234567'));
        $this->assertSame('Jose C* T*', PuntosService::nombreParcial('CASTILLO TERRONES, JOSE PEDRO', '41234567'));
        $this->assertSame('Ñahuincopa', PuntosService::nombreParcial('  ÑAHUINCOPA '));
        $this->assertSame('Inversiones P* W*', PuntosService::nombreParcial('INVERSIONES PAND WOK S.A.C.', '20601234567'));
        $this->assertSame('Cliente', PuntosService::nombreParcial(''));
        $this->assertSame('Cliente', PuntosService::nombreParcial(null));
    }
}
