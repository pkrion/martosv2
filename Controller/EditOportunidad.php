<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditOportunidad extends EditController
{
    public function getModelClassName(): string
    {
        return 'Oportunidad';
    }
}
