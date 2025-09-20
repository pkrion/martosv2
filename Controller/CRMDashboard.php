<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Base\Controller;

class CRMDashboard extends Controller
{
    public $dataset = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['title'] = 'Dashboard CRM';
        $data['menu']  = 'CRM';
        $data['icon']  = 'fas fa-chart-line';
            return $data;

    }

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);

        // 1) Parámetros (mes actual / horizonte forecast)
        $hoy = new \DateTimeImmutable('today');
        $desde = $hoy->modify('first day of this month')->format('Y-m-d');
        $hasta = $hoy->modify('+90 days')->format('Y-m-d');

        // 2) Dataset (rellenado básico; cambia por tus consultas reales)
        $this->dataset = [
            'meta' => [
                'today'  => $hoy->format('Y-m-d'),
                'desde'  => $desde,
                'hasta'  => $hasta,
            ],
            'kpis' => $this->kpisBasicos($desde, $hasta),
            'agendaHoy' => $this->agendaHoy($hoy->format('Y-m-d')),
            'cierres'   => $this->proximosCierres($hoy->format('Y-m-d'), $hasta),
            'forecast'  => $this->forecast90($hoy),
            'objetivos' => $this->objetivosPorAgenteStub($hoy),
            'atalhos'   => [
                'opps'  => $this->url('CRMoportunidades'),
                'fly'   => $this->url('Flywheel360'),
                'proj'  => $this->url('ProyectosCRM'),
                'cal'   => $this->url('CalendarioCRM'),
            ],
        ];
    }

    /** ----------------- Helpers de datos (stubs seguros) ----------------- */

    protected function kpisBasicos(string $desde, string $hasta): array
    {
        // TODO: sustituir por consultas reales.
        return [
            'total_abierto' => 0.0,        // € oportunidades abiertas
            'ponderado'     => 0.0,        // € ponderado (valor * prob)
            'win_rate'      => 0.0,        // % del mes/año en curso
            'nps_prom'      => 0.0,        // promedio últimas encuestas
            'health_prom'   => 0,          // promedio health clientes
            'open_count'    => 0,          // # abiertas
            'won_count'     => 0,          // # ganadas (periodo)
            'lost_count'    => 0,          // # perdidas (periodo)
        ];
    }

    protected function agendaHoy(string $hoy): array
    {
        // TODO: sustituir por actividades reales de hoy.
        // Estructura:
        // [ ['hora'=>'09:00','tipo'=>'Llamada','agente'=>'AG1','cliente'=>'Acme','opp_id'=>123], ... ]
        return [];
    }

    protected function proximosCierres(string $desde, string $hasta): array
    {
        // TODO: sustituir por oportunidades abiertas con fecha_cierre en rango.
        // Estructura:
        // [ ['fecha'=>'2025-08-12','nombre'=>'Opp X','valor'=>1234.56,'prob'=>30,'opp_id'=>123], ... ]
        return [];
    }

    protected function forecast90(\DateTimeImmutable $hoy): array
    {
        // Tres meses: actual + 2 (con totales/ponderados)
        $m0 = $hoy->format('Y-m');
        $m1 = $hoy->modify('+1 month')->format('Y-m');
        $m2 = $hoy->modify('+2 months')->format('Y-m');

        // TODO: rellenar con sumatorios reales por mes
        return [
            ['mes' => $m0, 'total' => 0.0, 'pond' => 0.0],
            ['mes' => $m1, 'total' => 0.0, 'pond' => 0.0],
            ['mes' => $m2, 'total' => 0.0, 'pond' => 0.0],
        ];
    }

    protected function objetivosPorAgenteStub(\DateTimeImmutable $hoy): array
    {
        // Stub para metas del mes (puedes leer de una tabla de objetivos).
        // Estructura por agente: cod, nombre, target, real (ponderado), progreso (calc en front)
        return [
            // ['cod'=>'AG1','nombre'=>'Agente 1','target'=>50000,'real'=>12000],
            // ['cod'=>'AG2','nombre'=>'Agente 2','target'=>40000,'real'=>8000],
        ];
    }

   
}
