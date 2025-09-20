<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

class Actividad extends ModelClass
{
    use ModelTrait;

    public const TIPOS = ['Llamada', 'Correo', 'Reunión', 'Tarea'];

    public $idactividad;
    public $idoportunidad;
    public $tipo;
    public $fecha;
    public $hora;
    public $descripcion;
    public $prioridad;
    public $completada;
    public $codagente;

    // métricas opcionales
    public $tiempo_respuesta_score;
    public $participacion_reunion_score;

    public static function tableName(): string
    {
        return 'crm_actividades';
    }

    public static function primaryColumn(): string
    {
        return 'idactividad';
    }

    /**
     * Descripción corta que se muestra en listados genéricos
     */
    public function primaryDescriptionColumn(): string
    {
        return 'descripcion';
    }

    public function clear(): void
{
    parent::clear();
    $this->fecha      = date('Y-m-d');
    $this->hora       = date('H:i');
    $this->tipo       = self::TIPOS[0];
    $this->prioridad  = 'Media';
    $this->completada = false;

    // PRE-CARGA opcional (no rompe nada)
    // 1) si viene de una oportunidad → copia su agente
    if ($this->idoportunidad) {
        $opp = (new \FacturaScripts\Plugins\MartosOS\Model\Oportunidad())
               ->loadFromCode($this->idoportunidad);
        if ($opp) {
            $this->codagente = $opp->codagente;
        }
    }

    // 2) si sigue vacío y el usuario conectado tiene agente → lo asignamos
    if (empty($this->codagente) && isset($_SESSION['codagente'])) {
        $this->codagente = $_SESSION['codagente'];
    }
}
}
