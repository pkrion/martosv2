<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

class Sector extends ModelClass
{
    use ModelTrait;

    public $idsector;
    public $slug;
    public $nombre;
    public $orden;
    public $is_active;

    public static function tableName(): string
    {
        return 'mos_crm_sectores';
    }

    public static function primaryColumn(): string
    {
        return 'idsector';
    }

    public function clear(): void
    {
        parent::clear();
        $this->orden     = 1;
        $this->is_active = true;
    }
}
