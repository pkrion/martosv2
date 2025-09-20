<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;

class Etapa extends ModelClass
{
    use ModelTrait;

    public $idetapa;
    public $slug;
    public $nombre;
    public $orden;
    public $color;
    public $probabilidad_default;
    public $is_won;
    public $is_lost;
    public $is_active;

    public static function tableName(): string
    {
        return 'mos_crm_etapas';
    }

    public static function primaryColumn(): string
    {
        return 'idetapa';
    }

    public function clear(): void
    {
        parent::clear();
        $this->orden                = 1;
        $this->color                = '#cccccc';
        $this->probabilidad_default = 0;
        $this->is_won               = false;
        $this->is_lost              = false;
        $this->is_active            = true;
    }
}
