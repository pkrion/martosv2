<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Lib\ExtendedController\EditController;
use FacturaScripts\Plugins\MartosOS\Model\Oportunidad;

class EditActividad extends EditController
{
    public function getModelClassName(): string
    {
        return 'Actividad';
    }

    /**
     * Copia el agente de la oportunidad (si falta) ANTES de que la vista
     * cargue los valores del modelo. Así el widget autocomplete lo mostrará
     * sin invocar métodos protegidos.
     */
    protected function loadData($viewName, $view)
    {
        // --- PREPARA el modelo antes de que el padre lo pinte ---
        if ($viewName === $this->getMainViewName()) {

            /** @var \FacturaScripts\Plugins\MartosOS\Model\Actividad $actividad */
            $actividad = $this->getModel();

            if (empty($actividad->codagente) && $actividad->idoportunidad) {
                $opp = (new Oportunidad())->loadFromCode($actividad->idoportunidad);
                if ($opp) {
                    $actividad->codagente = $opp->codagente ?? '';
                }
            }
        }

        // Ahora sí pintamos la vista; el widget leerá codagente del modelo
        parent::loadData($viewName, $view);
    }
}
