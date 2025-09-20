<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Base\DataBase\DataBaseWhere;

// Proyectos
use FacturaScripts\Plugins\Proyectos\Model\Proyecto as ProyCore;
use FacturaScripts\Plugins\Proyectos\Model\TareaProyecto;

// CRM MartosOS
use FacturaScripts\Plugins\MartosOS\Model\Actividad;
use FacturaScripts\Plugins\MartosOS\Model\Oportunidad as Opp;

class CalendarioCRM extends Controller
{
    /** @var array */
    public $dataset = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['title']     = 'Calendario CRM';
        $data['menu']      = 'CRM';
        $data['icon']      = 'fas fa-calendar-alt';
        $data['showtitle'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);
    
        if (strtoupper($this->request->getMethod()) === 'POST') {
            $action = (string) $this->request->get('action');
    
            if ($action === 'new-actividad' || $action === 'new-tarea') {
                $out = ($action === 'new-actividad')
                    ? $this->createQuickActividad()
                    : $this->createQuickTarea();
    
                // devolver JSON sin plantilla
                $this->setTemplate(false);
                $response->headers->set('Content-Type', 'application/json; charset=utf-8');
                $response->setContent(json_encode($out));
                return;
            }
        }
    
        $this->dataset = $this->buildDataset();
    }
    


   /** Crea actividad y devuelve evento compatible con FullCalendar */
protected function createQuickActividad(): array
{
    try {
        $idoportunidad = (int) $this->request->get('idoportunidad');
        $fecha = (string) $this->request->get('fecha');
        $hora  = (string) $this->request->get('hora', '09:00:00');
        $tipo  = (string) $this->request->get('tipo', 'Actividad');
        $prio  = (string) $this->request->get('prioridad', 'Media');
        $desc  = (string) $this->request->get('descripcion', '');

        if (empty($idoportunidad) || empty($fecha)) {
            return ['ok' => false, 'error' => 'Faltan datos (oportunidad/fecha).'];
        }

        $act = new Actividad();
        $act->idoportunidad = $idoportunidad;
        $act->tipo = $tipo;
        $act->prioridad = $prio;
        $act->fecha = $fecha;
        $act->hora  = $hora;
        $act->descripcion = $desc;
        $act->completada = 0;

        if (!$act->save()) {
            return ['ok' => false, 'error' => 'No se pudo guardar la actividad.'];
        }

        $start = $fecha . 'T' . $hora;
        $end   = $this->addMinutes($start, 60);

        // Colores por prioridad
        $palette = [
            'Alta'  => ['bg' => '#fee2e2', 'fg' => '#b91c1c'],
            'Media' => ['bg' => '#fff7ed', 'fg' => '#9a3412'],
            'Baja'  => ['bg' => '#dcfce7', 'fg' => '#166534'],
        ];
        $col = $palette[$prio] ?? ['bg' => '#e5e7eb', 'fg' => '#111827'];

        return [
            'ok' => true,
            'event' => [
                'id'    => 'act-' . ($act->idactividad ?? ($idoportunidad . '-' . $start)),
                'title' => $tipo . ($desc ? (': ' . $this->short($desc, 40)) : ''),
                'start' => $start,
                'end'   => $end,
                'allDay'=> false,
                'classNames'      => ['evt-actividad'],
                'backgroundColor' => $col['bg'],
                'borderColor'     => $col['bg'],
                'textColor'       => $col['fg'],
                'extendedProps' => [
                    'type'          => 'actividad',
                    'idoportunidad' => $idoportunidad,
                    'estado'        => 'pending',
                    'prioridad'     => $prio,
                ],
            ]
        ];
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}


    /** Crea tarea de proyecto y devuelve evento compatible */
protected function createQuickTarea(): array
{
    try {
        $idproy = (int) $this->request->get('idproyecto');
        $nombre = trim((string) ($this->request->get('nombre', $this->request->get('titulo', 'Tarea'))));
        $idfase = (int) $this->request->get('idfase', 1);

        $ini = $this->dateOrNull($this->request->get('fechainicio'));
        $fin = $this->dateOrNull($this->request->get('fechafin'));

        if (empty($idproy)) {
            return ['ok' => false, 'error' => 'Falta idproyecto.'];
        }

        $fecha = $ini ?: ($fin ?: date('Y-m-d'));

        $t = new \FacturaScripts\Plugins\Proyectos\Model\TareaProyecto();
        $t->clear();
        $t->idproyecto  = $idproy;
        $t->idfase      = $idfase;
        $t->nombre      = ($nombre !== '') ? $nombre : 'Tarea';
        $t->fecha       = $fecha;
        $t->fechainicio = $ini ?: $fecha;
        $t->fechafin    = $fin ?: $t->fechainicio;
        if (!isset($t->cantidad) || $t->cantidad === null) $t->cantidad = 0;

        if (!$t->save()) {
            $det = method_exists($t, 'getErrors') ? implode(' | ', (array)$t->getErrors()) : '';
            return ['ok' => false, 'error' => 'No se pudo guardar la tarea. ' . $det];
        }

        $start = $t->fechainicio . 'T00:00:00';
        $end   = $t->fechafin    . 'T23:59:59';

        // Colores fijos para tareas
        $bg = '#e7f1ff'; $fg = '#1d4ed8';

        return [
            'ok' => true,
            'event' => [
                'id'    => 'tarea-' . $t->idtarea,
                'title' => 'Tarea: ' . $t->nombre,
                'start' => $start,
                'end'   => $end,
                'allDay'=> true,
                'classNames'      => ['evt-tarea'],
                'backgroundColor' => $bg,
                'borderColor'     => $bg,
                'textColor'       => $fg,
                'extendedProps' => [
                    'type'       => 'tarea',
                    'idproyecto' => $t->idproyecto,
                    'idtarea'    => $t->idtarea,
                ],
            ]
        ];
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

    

protected function buildDataset(): array
{
    // === TAREAS DE PROYECTO ===
    $tareas = (new TareaProyecto())->all([], ['idtarea' => 'DESC']);
    $eventsTareas = [];
    foreach ($tareas as $t) {
        $idproy   = (int)($t->idproyecto ?? 0);
        $idtarea  = (int)($t->idtarea ?? 0);
        $titulo   = (string)($t->titulo ?? $t->nombre ?? 'Tarea');
        $ini      = $this->dateOrNull($t->fechainicio ?? null);
        $fin      = $this->dateOrNull($t->fechafin ?? null);
        if (!$ini && !$fin) continue;

        // Colores fijos para tareas
        $bg = '#e7f1ff'; $fg = '#1d4ed8';

        $eventsTareas[] = [
            'id'    => 'tarea-' . $idtarea,
            'title' => 'Tarea: ' . $titulo,
            'start' => ($ini ?: $fin) . 'T00:00:00',
            'end'   => ($fin ?: $ini) . 'T23:59:59',
            'allDay'=> true,
            'classNames'      => ['evt-tarea'],
            'backgroundColor' => $bg,
            'borderColor'     => $bg,
            'textColor'       => $fg,
            'extendedProps' => [
                'type'       => 'tarea',
                'idproyecto' => $idproy,
                'idtarea'    => $idtarea,
            ],
        ];
    }

    // === ACTIVIDADES DE OPORTUNIDADES ===
    $acts = (new Actividad())->all([], ['fecha' => 'DESC', 'hora' => 'DESC']);
    $eventsActs = [];
    foreach ($acts as $a) {
        $ido   = (int)($a->idoportunidad ?? 0);
        $tipo  = (string)($a->tipo ?? 'Actividad');
        $desc  = (string)($a->descripcion ?? '');
        $fecha = $this->dateOrNull($a->fecha ?? null);
        $hora  = $this->timeOrDefault($a->hora ?? null, '09:00:00');
        if (!$fecha) continue;

        $prio = (string)($a->prioridad ?? 'Media');
        // Paleta por prioridad
        $palette = [
            'Alta'  => ['bg' => '#fee2e2', 'fg' => '#b91c1c'],
            'Media' => ['bg' => '#fff7ed', 'fg' => '#9a3412'],
            'Baja'  => ['bg' => '#dcfce7', 'fg' => '#166534'],
        ];
        $col = $palette[$prio] ?? ['bg' => '#e5e7eb', 'fg' => '#111827'];

        $start = $fecha . 'T' . $hora;
        $end   = $this->addMinutes($start, 60);

        $eventsActs[] = [
            'id'    => 'act-' . ($a->id ?? ($ido . '-' . $start)),
            'title' => $tipo . ($desc ? (': ' . $this->short($desc, 40)) : ''),
            'start' => $start,
            'end'   => $end,
            'allDay'=> false,
            'classNames'      => ['evt-actividad'],
            'backgroundColor' => $col['bg'],
            'borderColor'     => $col['bg'],
            'textColor'       => $col['fg'],
            'extendedProps' => [
                'type'          => 'actividad',
                'idoportunidad' => $ido,
                'estado'        => (int)($a->completada ?? 0) ? 'done' : 'pending',
                'prioridad'     => $prio,
            ],
        ];
    }

    // Mezcla de eventos
    $events = array_merge($eventsTareas, $eventsActs);

    // === LOOKUPS embebidos para el autocomplete (SIN AJAX) ===
    // 1) Oportunidades (abiertas; si quieres todas, quita el where)
    $lookupOpps = [];
    try {
        $oppModel = new Opp();
        $whereOpp = [ new DataBaseWhere('resultado', 'Abierta') ];
        $opps = $oppModel->all($whereOpp, ['idoportunidad' => 'DESC'], 0, 1000);
        foreach ($opps as $o) {
            $lookupOpps[] = [
                'id'      => (int)$o->idoportunidad,
                'label'   => (string)($o->nombre ?: ('Opp #' . $o->idoportunidad)),
                'cliente' => (string)($o->codcliente ?: ''),
                'prob'    => (int)($o->probabilidad ?? 0),
                'valor'   => (float)($o->valor_estimado ?? 0),
            ];
        }
    } catch (\Throwable $e) {
        // silencioso
    }
    if (empty($lookupOpps)) {
        // Fallback: ids vistos en actividades
        $idsOpp = [];
        foreach ($acts as $a) {
            $id = (int)($a->idoportunidad ?? 0);
            if ($id > 0) $idsOpp[$id] = true;
        }
        foreach (array_keys($idsOpp) as $id) {
            $name = null;
            try {
                $o = new Opp();
                if (method_exists($o, 'get') && $o->get('idoportunidad', $id)) {
                    $name = (string)($o->nombre ?: null);
                }
            } catch (\Throwable $e) {}
            $lookupOpps[] = [
                'id'      => $id,
                'label'   => $name ?: ('Opp #' . $id),
                'cliente' => '',
                'prob'    => 0,
                'valor'   => 0.0,
            ];
        }
    }

    // 2) Proyectos
    $lookupProys = [];
    try {
        $proyModel = new ProyCore();
        $proysAll  = $proyModel->all([], ['idproyecto' => 'DESC'], 0, 1000);
        foreach ($proysAll as $p) {
            $lookupProys[] = [
                'id'    => (int)$p->idproyecto,
                'label' => (string)($p->nombre ?: ('Proyecto #' . $p->idproyecto)),
            ];
        }
    } catch (\Throwable $e) {
        // silencioso
    }
    if (empty($lookupProys)) {
        // Fallback: ids vistos en tareas
        $idsProy = [];
        foreach ($tareas as $t) {
            $id = (int)($t->idproyecto ?? 0);
            if ($id > 0) $idsProy[$id] = true;
        }
        foreach (array_keys($idsProy) as $id) {
            $name = null;
            try {
                $p = new ProyCore();
                if (method_exists($p, 'get') && $p->get('idproyecto', $id)) {
                    $name = (string)($p->nombre ?: null);
                }
            } catch (\Throwable $e) {}
            $lookupProys[] = [
                'id'    => $id,
                'label' => $name ?: ('Proyecto #' . $id),
            ];
        }
    }

    return [
        'meta' => [
            'numEventos'  => count($events),
            'initialDate' => date('Y-m-d'),
        ],
        'events'  => $events,
        'lookups' => [
            'opps'  => array_values($lookupOpps),
            'proys' => array_values($lookupProys),
        ],
    ];
}


    /** Utils */
    protected function dateOrNull($v): ?string
    {
        if (empty($v)) return null;
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d');
        $ts = strtotime((string)$v);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    protected function timeOrDefault($v, string $def = '09:00:00'): string
    {
        if (empty($v)) return $def;
        $s = (string)$v;
        if (preg_match('/^\d{1,2}:\d{2}/', $s, $m)) {
            return strlen($m[0]) === 5 ? $m[0].':00' : $m[0];
        }
        return $def;
    }

    protected function addMinutes(string $isoStart, int $minutes): string
    {
        $ts = strtotime($isoStart);
        if (!$ts) return $isoStart;
        return date('Y-m-d\TH:i:s', $ts + ($minutes * 60));
    }

    protected function short(string $txt, int $n): string
    {
        $t = trim($txt);
        return (mb_strlen($t) > $n) ? (mb_substr($t, 0, $n) . '…') : $t;
    }
}
