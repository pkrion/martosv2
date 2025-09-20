<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

class EtapaHistory extends ModelClass
{
    use ModelTrait;

    public $idhistory;
    public $idoportunidad;
    public $idetapa;
    public $entered_at;
    public $left_at;
    public $codagente;

    public static function tableName(): string
    {
        return 'mos_crm_etapa_history';
    }

    public static function primaryColumn(): string
    {
        return 'idhistory';
    }

    public function clear(): void
    {
        parent::clear();
        $this->entered_at = date('Y-m-d H:i:s');
    }
}
