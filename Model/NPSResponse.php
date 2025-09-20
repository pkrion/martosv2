<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

/**
 * Registro de respuestas NPS (Net Promoter Score) enviadas por los clientes.
 */
class NPSResponse extends ModelClass
{
    use ModelTrait;

    public $idnps;
    public $codcliente;
    public $score;
    public $comentario;
    public $fecha;
    public $codagente;

    public static function tableName(): string
    {
        return 'mos_crm_nps_response';
    }

    public static function primaryColumn(): string
    {
        return 'idnps';
    }

    public function clear(): void
    {
        parent::clear();
        $this->fecha = date('Y-m-d H:i:s');
    }
}
