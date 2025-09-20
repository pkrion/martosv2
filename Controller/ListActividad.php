<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\ListController;

class ListActividad extends ListController
{
    public function getPageData(): array
    {
        $page = parent::getPageData();
        
        $page['showonmenu'] = false;
        return $page;
    }
    protected function createViews()
    {
        $this->createViewsActividad();
    }

    /**
     * Pestaña principal (sólo una en este caso)
     */
    protected function createViewsActividad(string $viewName = 'ListActividad'): void
    {
        $this->addView($viewName, 'Actividad')
    ->addSearchFields(['descripcion', 'tipo'])
    ->addOrderBy(['fecha'], 'date', 2)      // ↓ recién añadido
    ->addOrderBy(['prioridad'], 'priority')

            // filtros para el usuario:
            // 1) Completada
            ->addFilterCheckbox(
                $viewName,
                'completada',
                'done',
                'completada' // etiqueta traducible
            )

            // 2) Tipo de actividad
            ->addFilterSelect(
                $viewName,
                'tipo',
                'type',
                [
                    ['value' => 'Llamada',  'title' => 'llamada'],
                    ['value' => 'Correo',   'title' => 'correo'],
                    ['value' => 'Reunión',  'title' => 'reunion'],
                    ['value' => 'Tarea',    'title' => 'tarea'],
                ],
                false, // permitir valor nulo (todos)
                true   // traducir títulos
            );
    }
}
