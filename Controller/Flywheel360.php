<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Base\DataBase\DataBaseWhere;

// Core Dinamic
use FacturaScripts\Dinamic\Model\Agente;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Contacto;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\PresupuestoCliente;
use FacturaScripts\Dinamic\Model\AlbaranCliente;

// Plugin Proyectos
use FacturaScripts\Plugins\Proyectos\Model\Proyecto as ProyCore;
use FacturaScripts\Plugins\Proyectos\Model\TareaProyecto;
use FacturaScripts\Plugins\Proyectos\Model\NotaProyecto;
use FacturaScripts\Plugins\Proyectos\Model\EstadoProyecto;
use FacturaScripts\Plugins\Proyectos\Model\FaseTarea;
use FacturaScripts\Plugins\Proyectos\Model\StockProyecto;
use FacturaScripts\Plugins\Proyectos\Model\UserProyecto;

// Nuestro plugin
use FacturaScripts\Plugins\MartosOS\Model\Oportunidad;
use FacturaScripts\Plugins\MartosOS\Model\Actividad;
use FacturaScripts\Plugins\MartosOS\Model\Etapa;
use FacturaScripts\Plugins\MartosOS\Model\EtapaHistory;
use FacturaScripts\Plugins\MartosOS\Model\Fuente;
use FacturaScripts\Plugins\MartosOS\Model\Sector;
use FacturaScripts\Plugins\MartosOS\Model\NPSResponse;
use FacturaScripts\Plugins\MartosOS\Model\ReglaAutomatizacion;

class Flywheel360 extends Controller
{
    /** @var array */
    public $dataset = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['title']     = 'Flywheel 360º';
        $data['menu']      = 'CRM';
        $data['icon']      = 'fas fa-circle-notch';
        $data['showtitle'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
{
    parent::privateCore($response, $user, $permissions);

    // ---- NPS Quick Add (POST) ----
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? '');
    if ($method === 'POST' && $this->request->get('action') === 'add-nps') {
        $cod    = (string) $this->request->get('codcliente');
        $score  = (int) ($this->request->get('score') ?? -1);
        $coment = (string) ($this->request->get('comentario') ?? '');

        if ($cod !== '' && $score >= 0 && $score <= 10) {
            $n = new NPSResponse();
            $n->codcliente = $cod;
            $n->score = $score;
            $n->comentario = $coment;
            $n->fecha = date('Y-m-d H:i:s');
            if (property_exists($n, 'codagente')) {
                $n->codagente = $user->codagente ?? null;
            }
            $n->save();
        }

        // PRG para refrescar dataset/kpis/health
        $this->redirect($this->url());

        return;
    }

    $this->dataset = $this->buildDataset();
}

    

    /* ===================== Dataset 360 (sin AJAX) ===================== */
    protected function buildDataset(): array
    {
        $cod = (string)$this->request->get('id', '');

        // Catálogos globales
        $agentes = $this->mapBy((new Agente())->all([], ['nombre' => 'ASC']), 'codagente');
        $etapas  = $this->mapBy((new Etapa())->all([], ['orden' => 'ASC']), 'idetapa');
        $fuentes = $this->mapBy((new Fuente())->all([], ['idfuente' => 'ASC']), 'idfuente');
        $sectores= $this->mapBy((new Sector())->all([], ['idsector' => 'ASC']), 'idsector');
        $estadosProyecto = $this->mapBy((new EstadoProyecto())->all([], ['idestado' => 'ASC']), 'idestado');
        $fasesTarea      = $this->mapBy((new FaseTarea())->all([], ['idfase' => 'ASC']), 'idfase');
        $reglas          = array_map(fn($m)=>$m->toArray(), (new ReglaAutomatizacion())->all([], ['idregla'=>'ASC']));

        if ($cod === '') {
            $clientes = $this->getListadoClientes360();

            return [
                'meta' => [
                    'numAgentes'         => count($agentes),
                    'numEtapas'          => count($etapas),
                    'numFuentes'         => count($fuentes),
                    'numSectores'        => count($sectores),
                    'numEstadosProyecto' => count($estadosProyecto),
                    'numFasesTarea'      => count($fasesTarea),
                    'numClientesListado' => count($clientes),
                    'clienteSeleccionado'=> false,
                ],
                'catalogos' => [
                    'agentes'         => $agentes,
                    'etapas'          => $etapas,
                    'fuentes'         => $fuentes,
                    'sectores'        => $sectores,
                    'estadosProyecto' => $estadosProyecto,
                    'fasesTarea'      => $fasesTarea,
                    'reglas'          => $reglas,
                ],
                'listado' => [
                    'clientes' => $clientes,
                ],
                'detalle' => [
                    'cliente'       => null,
                    'contactos'     => [],
                    'oportunidades' => [],
                    'oportunidades_history' => [],
                    'actividades'   => [],
                    'proyectos'     => [],
                    'tareas'        => [],
                    'notas'         => [],
                    'stocks'        => [],
                    'users_proyecto'=> [],
                    'documentos'    => ['presupuestos'=>[], 'albaranes'=>[], 'facturas'=>[]],
                    'kpis'          => [],
                    'nps'           => [],
                ],
            ];
        }

        // Detalle 360 (cliente seleccionado)
        $detalle = $this->getDetalleCliente360($cod);

        return [
            'meta' => [
                'numAgentes'         => count($agentes),
                'numEtapas'          => count($etapas),
                'numFuentes'         => count($fuentes),
                'numSectores'        => count($sectores),
                'numEstadosProyecto' => count($estadosProyecto),
                'numFasesTarea'      => count($fasesTarea),
                'numClientesListado' => 0,
                'clienteSeleccionado'=> true,
            ],
            'catalogos' => [
                'agentes'         => $agentes,
                'etapas'          => $etapas,
                'fuentes'         => $fuentes,
                'sectores'        => $sectores,
                'estadosProyecto' => $estadosProyecto,
                'fasesTarea'      => $fasesTarea,
                'reglas'          => $reglas,
            ],
            'listado' => [
                'clientes' => [],
            ],
            'detalle' => $detalle,
        ];
    }

    /* ===================== Listado 360 (todos los clientes) ===================== */
    protected function getListadoClientes360(): array
    {
        // Trae todos los clientes (si son muchos, luego paginamos/filtros)
        $rows = (new Cliente())->all([], ['nombre' => 'ASC']);
        if (!$rows) return [];

        $cods = array_values(array_filter(array_unique(array_map(
            fn($c)=>(string)$c->codcliente, $rows
        ))));
        if (empty($cods)) return [];

        // Contactos por cliente
        $mapContactos = $this->groupBy(
            (new Contacto())->all([ new DataBaseWhere('codcliente', $cods, 'IN') ], ['fechaalta'=>'DESC']),
            'codcliente'
        );

        // Oportunidades por cliente (orden sin 'fecha')
        $opps = (new Oportunidad())->all(
            [ new DataBaseWhere('codcliente', $cods, 'IN') ],
            ['idoportunidad' => 'DESC']
        );
        $mapOpps = $this->groupBy($opps, 'codcliente');

        // History de etapas por oportunidad
        $oppIds = array_values(array_filter(array_map(fn($o)=> (int)$o->idoportunidad, $opps)));
        $mapOppHistory = [];
        if (!empty($oppIds)) {
            $mapOppHistory = $this->groupBy(
                (new EtapaHistory())->all(
                    [ new DataBaseWhere('idoportunidad', $oppIds, 'IN') ],
                    ['entered_at' => 'DESC']
                ),
                'idoportunidad'
            );
        }

        // Actividades por cliente (vía oportunidades -> idoportunidad IN)
        $mapActsByCliente = [];
        if (!empty($oppIds)) {
            $oppToCliente = [];
            foreach ($opps as $o) {
                $oppToCliente[(int)$o->idoportunidad] = (string)$o->codcliente;
            }

            $acts = (new Actividad())->all(
                [ new DataBaseWhere('idoportunidad', $oppIds, 'IN') ],
                ['fecha' => 'DESC', 'hora' => 'DESC']
            );

            foreach ($acts as $a) {
                $cid = $oppToCliente[(int)$a->idoportunidad] ?? null;
                if ($cid === null) { continue; }
                $mapActsByCliente[$cid] ??= [];
                $mapActsByCliente[$cid][] = $a;
            }
        }

        // Proyectos por cliente
        $proys    = (new ProyCore())->all([ new DataBaseWhere('codcliente', $cods, 'IN') ], ['idproyecto'=>'DESC']);
        $mapProys = $this->groupBy($proys, 'codcliente');

        // Subdatos de proyectos (por idproyecto)
        $proyIds = array_values(array_filter(array_map(fn($p)=>(int)$p->idproyecto, $proys)));
        $mapTareas = $mapNotas = $mapStocks = $mapUsers = [];
        if (!empty($proyIds)) {
            $mapTareas = $this->groupBy(
                (new TareaProyecto())->all(
                    [ new DataBaseWhere('idproyecto', $proyIds, 'IN') ],
                    ['idtarea' => 'DESC'] // clave correcta
                ),
                'idproyecto'
            );
            $mapNotas = $this->groupBy(
                (new NotaProyecto())->all(
                    [ new DataBaseWhere('idproyecto', $proyIds, 'IN') ],
                    ['idnota' => 'DESC']
                ),
                'idproyecto'
            );
            // Para evitar "Unknown column 'id'..." no ordenamos si no es seguro:
            $mapStocks = $this->groupBy(
                (new StockProyecto())->all([ new DataBaseWhere('idproyecto', $proyIds, 'IN') ]),
                'idproyecto'
            );
            $mapUsers = $this->groupBy(
                (new UserProyecto())->all([ new DataBaseWhere('idproyecto', $proyIds, 'IN') ]),
                'idproyecto'
            );
        }

        // Documentos por cliente
        $mapFacts = $this->groupBy(
            (new FacturaCliente())->all([ new DataBaseWhere('codcliente', $cods, 'IN') ], ['fecha'=>'DESC']),
            'codcliente'
        );
        $mapAlbs = $this->groupBy(
            (new AlbaranCliente())->all([ new DataBaseWhere('codcliente', $cods, 'IN') ], ['fecha'=>'DESC']),
            'codcliente'
        );
        $mapPres = $this->groupBy(
            (new PresupuestoCliente())->all([ new DataBaseWhere('codcliente', $cods, 'IN') ], ['fecha'=>'DESC']),
            'codcliente'
        );

        // NPS por cliente
        $mapNps = $this->groupBy(
            (new NPSResponse())->all([ new DataBaseWhere('codcliente', $cods, 'IN') ], ['fecha'=>'DESC']),
            'codcliente'
        );

        // Montaje
        $out = [];
        foreach ($rows as $c) {
            $cod = (string)$c->codcliente;

            $kpis = $this->computeKpisSafe($cod);

            $proyectos = array_map(fn($m)=>$m->toArray(), $mapProys[$cod] ?? []);
            $tareas = $notas = $stocks = $usersProy = [];
            if (!empty($proyectos)) {
                foreach ($proyectos as $p) {
                    $pid = (int)($p['idproyecto'] ?? 0);
                    if ($pid > 0) {
                        foreach ($mapTareas[$pid] ?? [] as $t) $tareas[] = $t->toArray();
                        foreach ($mapNotas[$pid]  ?? [] as $n) $notas[]  = $n->toArray();
                        foreach ($mapStocks[$pid] ?? [] as $s) $stocks[] = $s->toArray();
                        foreach ($mapUsers[$pid]  ?? [] as $u) $usersProy[] = $u->toArray();
                    }
                }
            }

            $oportunidades = [];
            foreach ($mapOpps[$cod] ?? [] as $o) {
                $arr = $o->toArray();
                $hid = (int)$o->idoportunidad;
                $arr['history'] = array_map(fn($h)=>$h->toArray(), $mapOppHistory[$hid] ?? []);
                $oportunidades[] = $arr;
            }

            $actividades = array_map(fn($m)=>$m->toArray(), $mapActsByCliente[$cod] ?? []);
            $contactos   = array_map(fn($m)=>$m->toArray(), $mapContactos[$cod] ?? []);
            $documentos  = [
                'facturas'    => array_map(fn($m)=>$m->toArray(), $mapFacts[$cod] ?? []),
                'albaranes'   => array_map(fn($m)=>$m->toArray(), $mapAlbs[$cod] ?? []),
                'presupuestos'=> array_map(fn($m)=>$m->toArray(), $mapPres[$cod] ?? []),
            ];
            $nps = array_map(fn($m)=>$m->toArray(), $mapNps[$cod] ?? []);

            /* === enrich: NPS + último toque + health === */
            $cliArr = $c->toArray();

            // última respuesta NPS (si hay en cache) o helper
            $lastNps = null;
            if (!empty($nps)) {
                $first = $nps[0];
                $lastNps = isset($first['score'])
                    ? (int)$first['score']
                    : (isset($first['puntuacion']) ? (int)$first['puntuacion'] : null);
            } else {
                $lastNps = $this->latestNpsScoreFor($cod);
            }
            if ($lastNps !== null) {
                $cliArr['last_nps_score'] = $lastNps;
            }

            // fecha de última interacción (actividad / cambio de etapa / factura)
            $cliArr['fecha_ultima_interaccion'] = $this->lastTouchDateFor($cod);

            // health 0..100 con tus KPIs + proyectos
            $cliArr['health_score_actual'] = $this->computeHealthFor($cod, $kpis, $proyectos, $lastNps);

            /* === salida === */
            $out[] = [
                'cliente'       => $cliArr,           // <- usa el enriquecido
                'contactos'     => $contactos,
                'oportunidades' => $oportunidades,
                'actividades'   => $actividades,
                'proyectos'     => $proyectos,
                'tareas'        => $tareas,
                'notas'         => $notas,
                'stocks'        => $stocks,
                'users_proyecto'=> $usersProy,
                'documentos'    => $documentos,
                'kpis'          => $kpis,
                'nps'           => $nps,
            ];
        }

        return $out;
    }

    /* ===================== Detalle 360 (cliente seleccionado) ===================== */
    protected function getDetalleCliente360(string $codcliente): array
    {
        $cli = new Cliente();
        if (!$cli->loadFromCode($codcliente)) {
            return [
                'cliente' => null, 'contactos'=>[], 'oportunidades'=>[], 'oportunidades_history'=>[],
                'actividades'=>[], 'proyectos'=>[], 'tareas'=>[], 'notas'=>[], 'stocks'=>[], 'users_proyecto'=>[],
                'documentos'=>['presupuestos'=>[], 'albaranes'=>[], 'facturas'=>[]], 'kpis'=>[], 'nps'=>[]
            ];
        }

        $contactos = array_map(fn($m)=>$m->toArray(),
            (new Contacto())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['fechaalta'=>'DESC'])
        );

        // Oportunidades + history (orden sin 'fecha')
        $opps = (new Oportunidad())->all(
            [ new DataBaseWhere('codcliente', $codcliente) ],
            ['idoportunidad' => 'DESC']
        );
        $oportunidades = array_map(fn($m)=>$m->toArray(), $opps);

        $oppIds = array_values(array_filter(array_map(fn($o)=>(int)$o->idoportunidad, $opps)));
        $oppHistory = !empty($oppIds)
            ? array_map(fn($m)=>$m->toArray(),
                (new EtapaHistory())->all(
                    [ new DataBaseWhere('idoportunidad', $oppIds, 'IN') ],
                    ['entered_at' => 'DESC']
                )
              )
            : [];

        // Actividades (vía oportunidades)
        $actividades = [];
        if (!empty($oppIds)) {
            $actividades = array_map(fn($m)=>$m->toArray(),
                (new Actividad())->all(
                    [ new DataBaseWhere('idoportunidad', $oppIds, 'IN') ],
                    ['fecha' => 'DESC', 'hora' => 'DESC']
                )
            );
        }

        // Proyectos + subdatos
        $proyectos = (new ProyCore())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['idproyecto'=>'DESC']);
        $proyectosArr = array_map(fn($m)=>$m->toArray(), $proyectos);

        $pids = array_values(array_filter(array_map(fn($p)=>(int)$p->idproyecto, $proyectos)));
        $tareas = $notas = $stocks = $usersProy = [];
        if (!empty($pids)) {
            $tareas = array_map(fn($m)=>$m->toArray(),
                (new TareaProyecto())->all(
                    [ new DataBaseWhere('idproyecto', $pids, 'IN') ],
                    ['idtarea' => 'DESC']
                )
            );
            $notas = array_map(fn($m)=>$m->toArray(),
                (new NotaProyecto())->all(
                    [ new DataBaseWhere('idproyecto', $pids, 'IN') ],
                    ['idnota' => 'DESC']
                )
            );
            // Sin orden para evitar columnas desconocidas
            $stocks = array_map(fn($m)=>$m->toArray(),
                (new StockProyecto())->all([ new DataBaseWhere('idproyecto', $pids, 'IN') ])
            );
            $usersProy = array_map(fn($m)=>$m->toArray(),
                (new UserProyecto())->all([ new DataBaseWhere('idproyecto', $pids, 'IN') ])
            );
        }

        // Documentos
        $pres = array_map(fn($m)=>$m->toArray(),
            (new PresupuestoCliente())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['fecha'=>'DESC'])
        );
        $albs = array_map(fn($m)=>$m->toArray(),
            (new AlbaranCliente())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['fecha'=>'DESC'])
        );
        $facs = array_map(fn($m)=>$m->toArray(),
            (new FacturaCliente())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['fecha'=>'DESC'])
        );

        $kpis = $this->computeKpisSafe($codcliente);

        $nps = array_map(fn($m)=>$m->toArray(),
            (new NPSResponse())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['fecha'=>'DESC'])
        );

        $cliArr = $cli->toArray();

            // NPS (coge la última respuesta o usa el helper)
            $lastNps = null;
            $npsRows = (new NPSResponse())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['fecha'=>'DESC']);
            if (!empty($npsRows)) {
                $first = $npsRows[0];
                $lastNps = isset($first->score) ? (int)$first->score
                        : (isset($first->puntuacion) ? (int)$first->puntuacion : null);
            } else {
                $lastNps = $this->latestNpsScoreFor($codcliente);
            }
            if ($lastNps !== null) {
                $cliArr['last_nps_score'] = $lastNps;
            }

            // Último toque + health
            $cliArr['fecha_ultima_interaccion'] = $this->lastTouchDateFor($codcliente);
            $cliArr['health_score_actual'] = $this->computeHealthFor($codcliente, $kpis, $proyectosArr, $lastNps);

            // ✅ usa $cliArr en el return
            return [
                'cliente'       => $cliArr,
                'contactos'     => $contactos,
                'oportunidades' => $oportunidades,
                'oportunidades_history' => $oppHistory,
                'actividades'   => $actividades,
                'proyectos'     => $proyectosArr,
                'tareas'        => $tareas,
                'notas'         => $notas,
                'stocks'        => $stocks,
                'users_proyecto'=> $usersProy,
                'documentos'    => ['presupuestos'=>$pres, 'albaranes'=>$albs, 'facturas'=>$facs],
                'kpis'          => $kpis,
                'nps'           => $nps,
            ];

    }

    /* ===================== Helpers ===================== */
    protected function computeKpisSafe(string $codcliente): array
    {
        // Facturación 12m
        $desde = date('Y-m-d', strtotime('-12 months'));
        $facturas = (new FacturaCliente())->all([
            new DataBaseWhere('codcliente', $codcliente),
            new DataBaseWhere('fecha', $desde, '>=')
        ]);
        $facturacion12m = 0.0;
        foreach ($facturas as $f) $facturacion12m += (float)($f->total ?? 0);

        // Oportunidades (abiertas por etapa)
        $won = $lost = [];
        foreach ((new Etapa())->all([]) as $e) {
            if ($e->is_won)  $won[]  = (int)$e->idetapa;
            if ($e->is_lost) $lost[] = (int)$e->idetapa;
        }
        $opps = (new Oportunidad())->all([ new DataBaseWhere('codcliente', $codcliente) ]);
        $totalOpps = count($opps);
        $openOpps  = 0;
        $oppIds    = [];
        foreach ($opps as $o) {
            $id = (int)($o->idetapa ?? 0);
            if (!in_array($id, $won, true) && !in_array($id, $lost, true)) $openOpps++;
            $oppIds[] = (int)$o->idoportunidad;
        }

        // Actividades pendientes (vía oportunidades)
        $actPend = 0;
        if (!empty($oppIds)) {
            $actPend = (new Actividad())->count([
                new DataBaseWhere('idoportunidad', $oppIds, 'IN'),
                new DataBaseWhere('completada', 0)
            ]);
        }

        return [
            'facturacion12m'        => round($facturacion12m, 2),
            'oportunidadesTotales'  => (int)$totalOpps,
            'oportunidadesAbiertas' => (int)$openOpps,
            'actividadesPendientes' => (int)$actPend,
        ];
    }

    /** Agrupa modelos por campo clave y devuelve arrays de modelos por clave. */
    protected function groupBy(array $models, string $field): array
    {
        $out = [];
        foreach ($models as $m) {
            $k = (string)($m->$field ?? '');
            $out[$k] ??= [];
            $out[$k][] = $m;
        }
        return $out;
    }

    /** Crea un map clave => array (toArray) a partir de modelos, usando una columna existente. */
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

    protected function latestNpsScoreFor(string $codcliente, int $windowDays = 180): ?int
{
    $since = date('Y-m-d', strtotime('-' . $windowDays . ' days'));
    $rows = (new NPSResponse())->all([
        new DataBaseWhere('codcliente', $codcliente),
        new DataBaseWhere('fecha', $since, '>=')
    ], ['fecha' => 'DESC']);
    if (empty($rows)) return null;

    $r = $rows[0];
    // según tu modelo puede ser 'score' o 'puntuacion'
    return isset($r->score) ? (int)$r->score : (isset($r->puntuacion) ? (int)$r->puntuacion : null);
}

protected function lastTouchDateFor(string $codcliente): ?string
{
    $last = null;

    // Última actividad (por cualquier oportunidad del cliente)
    $oppIds = array_map(fn($o) => (int)$o->idoportunidad,
        (new Oportunidad())->all([ new DataBaseWhere('codcliente', $codcliente) ], ['idoportunidad' => 'DESC'])
    );
    if (!empty($oppIds)) {
        $acts = (new Actividad())->all(
            [ new DataBaseWhere('idoportunidad', $oppIds, 'IN') ],
            ['fecha' => 'DESC', 'hora' => 'DESC']
        );
        if (!empty($acts)) $last = max($last ?? '1970-01-01', (string)$acts[0]->fecha);
        // Cambio de etapa como toque
        $hist = (new EtapaHistory())->all(
            [ new DataBaseWhere('idoportunidad', $oppIds, 'IN') ],
            ['entered_at' => 'DESC']
        );
        if (!empty($hist)) $last = max($last ?? '1970-01-01', (string)$hist[0]->entered_at);
    }

    // Última factura
    $facs = (new FacturaCliente())->all(
        [ new DataBaseWhere('codcliente', $codcliente) ],
        ['fecha' => 'DESC']
    );
    if (!empty($facs)) $last = max($last ?? '1970-01-01', (string)$facs[0]->fecha);

    return $last;
}

protected function computeHealthFor(string $codcliente, array $kpis, array $proyectos, ?int $lastNps): int
{
    // nps_norm
    $npsNorm = max(0, min(100, ($lastNps ?? 0) * 10));

    // recency_score
    $lastTouch = $this->lastTouchDateFor($codcliente);
    $days = $lastTouch ? (int)floor((time() - strtotime($lastTouch)) / 86400) : 9999;
    $recency = 20; // >90
    if ($days <= 14) $recency = 100;
    elseif ($days <= 30) $recency = 80;
    elseif ($days <= 60) $recency = 60;
    elseif ($days <= 90) $recency = 40;

    // relationship_score
    $rel = 50;
    if (($kpis['facturacion12m'] ?? 0) > 0) $rel += 25;
    $hayProyActivos = array_reduce($proyectos, function($acc, $p) {
        // si tienes un estado "cerrado" marca aquí; por defecto consideramos cualquiera como activo
        return $acc || true;
    }, false);
    $openOpps = (int)($kpis['oportunidadesAbiertas'] ?? 0);
    if ($hayProyActivos || $openOpps > 0) $rel += 25;

    $health = (0.45 * $npsNorm) + (0.35 * $recency) + (0.20 * $rel);
    return (int)max(0, min(100, round($health)));
}

}
