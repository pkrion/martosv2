<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

/**
 * Define acciones automáticas que se disparan cuando una oportunidad
 * entra en una etapa determinada.
 */
class ReglaAutomatizacion extends ModelClass
{
    use ModelTrait;

    public $idregla;
    public $etapa_origen;
    public $tipo_actividad;
    public $descripcion_actividad;
    public $dias_posteriores;
    public $prioridad_actividad;
    public $dias_max_etapa;

    public static function tableName(): string
    {
        return 'crm_reglas_automatizacion';
    }

    public static function primaryColumn(): string
    {
        return 'idregla';
    }

    public function clear(): void
    {
        parent::clear();
        $this->dias_posteriores    = $this->dias_posteriores   ?? 7;
        $this->prioridad_actividad = $this->prioridad_actividad ?? 'Media';
    }
}
