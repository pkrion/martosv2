<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Base\DataBase\DataBaseWhere;

// Core
use FacturaScripts\Dinamic\Model\Cliente;

// Plugin Proyectos
use FacturaScripts\Plugins\Proyectos\Model\Proyecto as ProyCore;
use FacturaScripts\Plugins\Proyectos\Model\EstadoProyecto;
use FacturaScripts\Plugins\Proyectos\Model\TareaProyecto;
use FacturaScripts\Plugins\Proyectos\Model\NotaProyecto;
use FacturaScripts\Plugins\Proyectos\Model\StockProyecto;
use FacturaScripts\Plugins\Proyectos\Model\UserProyecto;

class ProyectosCRM extends Controller
{
    /** @var array */
    public $dataset = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['title']     = 'Proyectos CRM';
        $data['menu']      = 'CRM';
        $data['icon']      = 'fas fa-project-diagram';
        $data['showtitle'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);
        $this->dataset = $this->buildDataset();
    }

    protected function buildDataset(): array
    {
        $id = (int)$this->request->get('id', 0);

        // Catálogos mínimos
        $estados = $this->mapBy((new EstadoProyecto())->all([], ['idestado' => 'ASC']), 'idestado');

        if ($id <= 0) {
            // LISTADO
            $proys = (new ProyCore())->all([], ['idproyecto' => 'DESC']);

            // map clientes (nombre) para mostrar en la tabla
            $codsCli = array_values(array_unique(array_filter(array_map(
                fn($p) => (string)$p->codcliente, $proys
            ))));
            $mapClientes = [];
            if (!empty($codsCli)) {
                $mapClientes = $this->mapBy(
                    (new Cliente())->all([ new DataBaseWhere('codcliente', $codsCli, 'IN') ], ['nombre' => 'ASC']),
                    'codcliente'
                );
            }

            return [
                'meta' => [
                    'proyectoSeleccionado' => false,
                    'numProyectos'         => count($proys),
                ],
                'catalogos' => [
                    'estados'   => $estados,
                    'clientes'  => $mapClientes,
                ],
                'listado' => [
                    'proyectos' => array_map(fn($m)=>$m->toArray(), $proys),
                ],
                'detalle' => [
                    'proyecto' => null,
                    'tareas' => [], 'notas'=>[], 'stocks'=>[], 'users'=>[],
                ],
            ];
        }

        // DETALLE
        $proy = new ProyCore();
        if (!$proy->loadFromCode($id)) {
            return [
                'meta' => ['proyectoSeleccionado' => false, 'numProyectos' => 0],
                'catalogos' => ['estados' => $estados, 'clientes' => []],
                'listado' => ['proyectos' => []],
                'detalle' => ['proyecto'=>null, 'tareas'=>[], 'notas'=>[], 'stocks'=>[], 'users'=>[]],
            ];
        }

        // (Opcional) Cargamos algo de detalle ya, aunque las pestañas son placeholders
        $tareas = (new TareaProyecto())->all([ new DataBaseWhere('idproyecto', $id) ], ['idtarea' => 'DESC']);
        $notas  = (new NotaProyecto())->all([ new DataBaseWhere('idproyecto', $id) ], ['idnota'  => 'DESC']);
        $stocks = (new StockProyecto())->all([ new DataBaseWhere('idproyecto', $id) ]);
        $users  = (new UserProyecto())->all([ new DataBaseWhere('idproyecto', $id) ]);

        // Cliente del proyecto para cabecera
        $cliMap = [];
        if (!empty($proy->codcliente)) {
            $c = new Cliente();
            if ($c->loadFromCode($proy->codcliente)) {
                $cliMap[$proy->codcliente] = $c->toArray();
            }
        }

        return [
            'meta' => [
                'proyectoSeleccionado' => true,
                'numProyectos'         => 0,
            ],
            'catalogos' => [
                'estados'  => $estados,
                'clientes' => $cliMap,
            ],
            'listado' => [
                'proyectos' => [],
            ],
            'detalle' => [
                'proyecto' => $proy->toArray(),
                'tareas'   => array_map(fn($m)=>$m->toArray(), $tareas),
                'notas'    => array_map(fn($m)=>$m->toArray(), $notas),
                'stocks'   => array_map(fn($m)=>$m->toArray(), $stocks),
                'users'    => array_map(fn($m)=>$m->toArray(), $users),
            ],
        ];
    }

    /** Util: map clave => toArray() usando campo dado */
    protected function mapBy(array $models, string $field): array
    {
        $out = [];
        foreach ($models as $m) {
            $k = (string)($m->$field ?? '');
            if ($k === '') continue;
            $out[$k] = $m->toArray();
        }
        return $out;
    }
}
