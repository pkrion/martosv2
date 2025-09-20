<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditEtapaHistory extends EditController
{
    public function getModelClassName(): string
    {
        return 'EtapaHistory';
    }
}
