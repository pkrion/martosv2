<?php

namespace FacturaScripts\Plugins\MartosOS\Extension\Model;

use Closure;

class Cliente
{
    public function clear(): Closure
    {
        return function () {
            // Se llama al método clear() del modelo original antes de ejecutar esto.

            // Propiedades extendidas para Flywheel 360
            $this->stack_tecnologico = '';
            $this->competidores = '';
            $this->presupuesto_marketing = 0.0;
            $this->fuente_lead = '';
            $this->ha_referido = false;
            $this->health_score_actual = 0;
            $this->last_nps_score = null;
            $this->estado = 'activo'; // activo, prospecto, inactivo
            $this->fecha_ultima_interaccion = null;
            $this->valor_total = 0.0;
            $this->oportunidades_abiertas = 0;
            $this->oportunidades_totales = 0;
            $this->fecha_alta = null;
            $this->idsector = null;
            $this->referidos_por_cliente = 0;
        };
    }
}