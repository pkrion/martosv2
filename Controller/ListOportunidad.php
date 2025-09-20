<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\ListController;

class ListOportunidad extends ListController
{
    public function getPageData(): array
    {
        $page = parent::getPageData();
        
        $page['showonmenu'] = false;
        return $page;
    }
    protected function createViews()
    {
        $this->createViewsOportunidad();
    }

    protected function createViewsOportunidad(string $viewName = 'ListOportunidad'): void
    {
        $this->addView($viewName, 'Oportunidad')
            ->addOrderBy(['nombre'], 'nombre')
            ->addSearchFields(["nombre", "etapa"]);
    }
}
