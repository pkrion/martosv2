<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditSector extends EditController
{
    public function getModelClassName(): string
    {
        return 'Sector';
    }
}
