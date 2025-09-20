<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

class Fuente extends ModelClass
{
    use ModelTrait;

    public $idfuente;
    public $slug;
    public $nombre;
    public $canal;
    public $orden;
    public $is_active;

    public static function tableName(): string
    {
        return 'mos_crm_fuentes';
    }

    public static function primaryColumn(): string
    {
        return 'idfuente';
    }

    public function clear(): void
    {
        parent::clear();
        $this->orden     = 1;
        $this->is_active = true;
    }
}
