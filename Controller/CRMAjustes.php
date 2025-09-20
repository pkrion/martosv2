<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
use FacturaScripts\Core\Lib\ExtendedController\PanelController;

class CRMAjustes extends PanelController
{
    public function getPageData(): array
    {
        $page = parent::getPageData();
        $page['title'] = 'Ajustes CRM';
        $page['menu'] = 'admin';
        $page['icon'] = 'fas fa-layer-group'; // Asegúrate del prefijo 'fas'
        $page['showonmenu'] = true;
        return $page;
    }

    /**
     * IMPORTANTE: no definimos columnas aquí; las toman de tus XML.
     * Solo registramos las 6 ListViews.
     */
    protected function createViews()
    {
        $this->addListView('ListEtapa',          'Etapa',               'Etapas',                'fas fa-flag-checkered');
        $this->addListView('ListFuente',         'Fuente',              'Fuentes',               'fas fa-bullhorn');
        $this->addListView('ListSector',         'Sector',              'Sectores',              'fas fa-industry');
        

        // Si prefieres las pestañas arriba/izq/etc.:
        // $this->setTabsPosition('top'); // left | top | bottom | left-bottom
    }

    /**
     * Cargamos datos para cada vista de forma explícita.
     * Regla de oro: usamos SIEMPRE $view->loadData('', $where)
     * para evitar mezclar con addWhere().
     */
    protected function loadData($viewName, $view)
    {
        // Activa pestañas aunque no haya “modelo principal”
        $this->hasData = true;

        // Filtros globales opcionales
        $onlyActive = $this->request->get('only_active'); // '1', '0' o null
        $q          = trim((string) $this->request->get('q')); // búsqueda simple
        $desde      = (string) $this->request->get('desde');   // YYYY-MM-DD
        $hasta      = (string) $this->request->get('hasta');   // YYYY-MM-DD

        switch ($viewName) {
            case 'ListEtapa': {
                $where = [];
                if ($onlyActive !== null && $onlyActive !== '') {
                    $where[] = new DataBaseWhere('is_active', $onlyActive, '=');
                }
                if ($q !== '') {
                    // Búsqueda simple por nombre (si quieres OR con slug, lo hacemos con addWhere OR, pero aquí mantenemos todo AND para simplicidad)
                    $where[] = new DataBaseWhere('nombre', "%$q%", 'LIKE');
                }
                $view->loadData('', $where);
                break;
            }

            case 'ListFuente': {
                $where = [];
                if ($onlyActive !== null && $onlyActive !== '') {
                    $where[] = new DataBaseWhere('is_active', $onlyActive, '=');
                }
                if ($q !== '') {
                    $where[] = new DataBaseWhere('nombre', "%$q%", 'LIKE');
                }
                $view->loadData('', $where);
                break;
            }

            case 'ListSector': {
                $where = [];
                if ($onlyActive !== null && $onlyActive !== '') {
                    $where[] = new DataBaseWhere('is_active', $onlyActive, '=');
                }
                if ($q !== '') {
                    $where[] = new DataBaseWhere('nombre', "%$q%", 'LIKE');
                }
                $view->loadData('', $where);
                break;
            }
           
        }
    }
}
