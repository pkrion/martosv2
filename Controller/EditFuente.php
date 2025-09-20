<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditFuente extends EditController
{
    public function getModelClassName(): string
    {
        return 'Fuente';
    }
}
