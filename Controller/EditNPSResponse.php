<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;

class EditNPSResponse extends EditController
{
    public function getModelClassName(): string
    {
        return 'NPSResponse';
    }
}
