<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditEtapa extends EditController
{
    public function getModelClassName(): string
    {
        return 'Etapa';
    }
}
