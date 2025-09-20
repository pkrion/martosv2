<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditReglaAutomatizacion extends EditController
{
    public function getModelClassName(): string
    {
        return 'ReglaAutomatizacion';
    }
}
