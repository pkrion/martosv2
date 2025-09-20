<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\Base\DataBase\DataBaseWhere;
// Modelos nativos desde Dinamic (correcto en FS)
use FacturaScripts\Dinamic\Model\Agente;
use FacturaScripts\Dinamic\Model\Cliente;
use FacturaScripts\Dinamic\Model\Contacto;

use FacturaScripts\Plugins\MartosOS\Model\Oportunidad;
use FacturaScripts\Plugins\MartosOS\Model\Actividad;
use FacturaScripts\Plugins\MartosOS\Model\Etapa;
use FacturaScripts\Plugins\MartosOS\Model\EtapaHistory;
use FacturaScripts\Plugins\MartosOS\Model\Fuente;
use FacturaScripts\Plugins\MartosOS\Model\Sector;

class CRMoportunidades extends Controller
{
    /** @var array */
    public $dataset = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['title'] = 'CRM · Oportunidades';
        $data['menu']  = 'CRM';
        $data['icon']  = 'fas fa-columns';
        $data['showtitle'] = false;
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);

        // ¿AJAX? => ejecuta y corta la respuesta
        $action = trim($this->request->request->get('action', $this->request->query->get('action', '')));
        if (!empty($action) && $this->execPreviousAction($action)) {
            return;
        }

        // No AJAX: precarga dataset para la vista (Twig lo leerá como fsc.dataset)
        $this->dataset = $this->buildDataset();
        // NO setTemplateVars necesario.
    }

    protected function execPreviousAction($action): bool
    {
        // Acciones que modifican datos => requieren token
        $needsToken = ['move','save-opp','new-opp','delete-opp','new-act'];

        if (in_array($action, $needsToken, true)) {
            // Acepta tanto en POST como en GET (por si acaso)
            $tok = $this->request->request->get('multireqtoken', $this->request->query->get('multireqtoken'));
            if (empty($tok) || !$this->validateFormToken($tok)) {
                return $this->jsonError('Token inválido.');
            }
        }

        switch ($action) {
            case 'dataset':        return $this->jsonOk($this->buildDatasetMeta());
            case 'opp-details':    return $this->actionOppDetails();
            case 'move':           return $this->actionMove();
            case 'save-opp':       return $this->actionSaveOpp();
            case 'new-opp':        return $this->actionNewOpp();
            case 'delete-opp':     return $this->actionDeleteOpp();
            case 'new-act':        return $this->actionNewAct();
            case 'update-act':     return $this->actionUpdateAct();
             // NEW
        case 'create-client-from-opp': return $this->actionCreateClientFromOpp();
        case 'create-presupuesto':     return $this->actionCreatePresupuesto();
        case 'create-proyecto':        return $this->actionCreateProyecto();

        }
        return false;
    }

    /* ===================== Dataset ===================== */

    protected function buildDataset(): array
    {
        // Agentes
        $agModel = new Agente();
        $agentes = [];
        foreach ($agModel->all([], ['nombre' => 'ASC']) as $ag) {
            $agentes[$ag->codagente] = $ag->toArray();
        }

        // Etapas
        $etModel = new Etapa();
        $etapas = [];
        foreach ($etModel->all([], ['orden' => 'ASC']) as $e) {
            $etapas[] = $e->toArray();
        }

        // Fuentes
        $fuModel = new Fuente();
        $fuentes = [];
        foreach ($fuModel->all([], ['orden' => 'ASC']) as $f) {
            $fuentes[] = $f->toArray();
        }

        // Sectores
        $seModel = new Sector();
        $sectores = [];
        foreach ($seModel->all([], ['orden' => 'ASC']) as $s) {
            $sectores[] = $s->toArray();
        }

        // Clientes
        $clModel = new Cliente();
        $clientes = [];
        foreach ($clModel->all([], ['nombre' => 'ASC']) as $c) {
            $clientes[] = $c->toArray();
        }

        // Contactos (todos; el front agrupa por cliente)
        $ctModel = new Contacto();
        $contactos = [];
        foreach ($ctModel->all([], ['fechaalta' => 'DESC']) as $ct) {
            $contactos[] = $ct->toArray();
        }

        // Oportunidades (solo abiertas por defecto; ajusta si quieres)
        $opModel = new Oportunidad();
        $oportunidades = [];
        foreach ($opModel->all([], ['ultima_actividad' => 'DESC']) as $op) {
            $row = $op->toArray();
            // Compatibilidad: añade nombre etapa textual si existe
            $row['etapa'] = $this->etapaName((int)($row['idetapa'] ?? 0), $etapas);
            $oportunidades[] = $row;
        }

        // Actividades (recientes primero)
        $acModel = new Actividad();
        $actividades = [];
        foreach ($acModel->all([], ['fecha' => 'DESC', 'hora' => 'DESC']) as $ac) {
            $actividades[] = $ac->toArray();
        }

        return [
            'agentes'       => $agentes,
            'etapas'        => $etapas,
            'fuentes'       => $fuentes,
            'sectores'      => $sectores,
            'clientes'      => $clientes,
            'contactos'     => $contactos,
            'oportunidades' => $oportunidades,
            'actividades'   => $actividades,
            'meta'          => $this->buildDatasetMetaCounts($agentes, $etapas, $fuentes, $sectores, $clientes, $contactos, $oportunidades, $actividades),
        ];
    }

    protected function buildDatasetMeta(): array
    {
        // Versión “ligera” si solo quieres refrescar contadores/fechas
        $meta = $this->dataset['meta'] ?? [];
        $meta['generated_at'] = date('c');
        return ['meta' => $meta];
    }

    protected function buildDatasetMetaCounts($ag, $et, $fu, $se, $cl, $ct, $op, $ac): array
    {
        return [
            'counts' => [
                'agentes'       => count($ag),
                'etapas'        => count($et),
                'fuentes'       => count($fu),
                'sectores'      => count($se),
                'clientes'      => count($cl),
                'contactos'     => count($ct),
                'oportunidades' => count($op),
                'actividades'   => count($ac),
            ],
            'generated_at' => date('c'),
        ];
    }

    protected function etapaName(int $idetapa, array $etapas): string
    {
        foreach ($etapas as $e) {
            if ((int)$e['idetapa'] === $idetapa) {
                return (string)$e['nombre'];
            }
        }
        return '';
    }

    /* ===================== Acciones ===================== */

    protected function actionOppDetails(): bool
    {
        $id = (int)$this->request->get('id');
        if ($id <= 0) {
            return $this->jsonError('ID inválido.');
        }
        $op = new Oportunidad();
        if (false === $op->loadFromCode($id)) {
            return $this->jsonError('Oportunidad no encontrada.');
        }

        $acts = (new Actividad())->all([new DataBaseWhere('idoportunidad', $id)], ['fecha' => 'DESC', 'hora' => 'DESC']);
        $actsArr = array_map(fn($a) => $a->toArray(), $acts);

        return $this->jsonOk([
            'oportunidad' => $op->toArray(),
            'actividades' => $actsArr,
        ]);
    }
    protected function actionUpdateAct(): bool
{
    $id = (int)$this->request->get('idactividad');
    if ($id <= 0) return $this->jsonError('Actividad inválida.');

    $ac = new Actividad();
    if (!$ac->loadFromCode($id)) return $this->jsonError('Actividad no encontrada.');

    // toggle / set
    $v = $this->request->get('completada', null);
    if ($v !== null) {
        $ac->completada = filter_var($v, FILTER_VALIDATE_BOOLEAN);
    } else {
        $ac->completada = !$ac->completada;
    }
    if (false === $ac->save()) return $this->jsonError('No se pudo actualizar la actividad.');

    return $this->jsonOk(['actividad' => $ac->toArray()]);
}


protected function actionMove(): bool
{
    $id = (int)$this->request->get('id');
    $toStage = (int)$this->request->get('idetapa');
    if ($id <= 0 || $toStage <= 0) {
        return $this->jsonError('Parámetros inválidos.');
    }

    $op = new Oportunidad();
    if (!$op->loadFromCode($id)) {
        return $this->jsonError('Oportunidad no encontrada.');
    }
    $fromStage = (int)($op->idetapa ?? 0);
    if ($fromStage === $toStage) {
        return $this->jsonOk(['unchanged' => true]);
    }

    // ✅ usar la conexión del Controller
    $db = $this->dataBase;
    $db->beginTransaction();

    try {
        $op->idetapa = $toStage;
        $op->fecha_cambio_etapa = date('Y-m-d H:i:s');
        if (false === $op->save()) {
            throw new \Exception('No se pudo guardar la oportunidad.');
        }

        $hist = new EtapaHistory();
        $hist->idoportunidad = $op->idoportunidad;
        $hist->idetapa = $toStage;
        $hist->entered_at = date('Y-m-d H:i:s');
        if (false === $hist->save()) {
            throw new \Exception('No se pudo guardar el histórico de etapa.');
        }

        $db->commit();
        return $this->jsonOk([
            'idoportunidad'      => $op->idoportunidad,
            'idetapa'            => $op->idetapa,
            'fecha_cambio_etapa' => $op->fecha_cambio_etapa,
        ]);
    } catch (\Throwable $e) {
        $db->rollback();
        return $this->jsonError($e->getMessage());
    }
}



    protected function actionSaveOpp(): bool
    {
        $id = (int)$this->request->get('id');
        if ($id <= 0) return $this->jsonError('ID inválido.');

        $op = new Oportunidad();
        if (!$op->loadFromCode($id)) return $this->jsonError('Oportunidad no encontrada.');

        // Campos editables
        $fields = [
            'nombre','valor_estimado','probabilidad','fecha_cierre_prevista',
            'codagente','codcliente','idetapa','idfuente','idsector',
            'objetivos_negocio','puntos_dolor',
            'contacto_id','contacto_nombre','contacto_email','contacto_telefono','contacto_cargo','contacto_empresa',
            'web_consentimiento','web_newsletter_optin','resultado',
        ];
        foreach ($fields as $f) {
            if (null !== $this->request->get($f)) {
                $val = $this->request->get($f);
                if (in_array($f, ['codcliente','contacto_id','idetapa','idfuente','idsector'], true) && $val === '') $val = null;
                if ($f === 'fecha_cierre_prevista' && ($val === '' || $val === '0000-00-00')) $val = null;
                if (in_array($f, ['web_consentimiento','web_newsletter_optin'], true)) $val = (bool)$val ? 1 : 0;
                $op->$f = $val;
            }
        }

        // === Lógica contacto intra-cliente ===
        if (!empty($op->codcliente)) {
            $contactoIdReq = $this->request->get('contacto_id', null);
            if ($contactoIdReq !== '' && $contactoIdReq !== null) {
                $ct = new Contacto();
                if ($ct->loadFromCode((int)$contactoIdReq) && $ct->codcliente === $op->codcliente) {
                    $this->hydrateOppContactFromContacto($op, $ct);
                } else {
                    // Fallback: por teléfono o crea
                    $tel = preg_replace('/\D+/', '', (string)$this->request->get('contacto_telefono', $op->contacto_telefono));
                    if ($tel !== '') {
                        $found = $this->findContactByPhone($op->codcliente, $tel);
                        if (!$found) {
                            // prueba por email si hay
                            $mailRaw = (string)$this->request->get('contacto_email', $op->contacto_email);
                            $mail    = filter_var($mailRaw, FILTER_VALIDATE_EMAIL) ? $mailRaw : '';
                            if ($mail) $found = $this->findContactByEmail($op->codcliente, $mail);
                        }

                        if ($found) {
                            $this->hydrateOppContactFromContacto($op, $found);
                        } else {
                            $data = [
                                'nombre'   => (string)$this->request->get('contacto_nombre', $op->contacto_nombre),
                                'email'    => (string)$this->request->get('contacto_email', $op->contacto_email),
                                'telefono' => $tel,
                                'cargo'    => (string)$this->request->get('contacto_cargo', $op->contacto_cargo),
                                'empresa'  => (string)$this->request->get('contacto_empresa', $op->contacto_empresa),
                            ];
                            $new = $this->createContactForClient($op->codcliente, $data);
                            if ($new) $this->hydrateOppContactFromContacto($op, $new);
                            else $op->contacto_id = null;
                        }
                    } else {
                        $op->contacto_id = null;
                    }
                }
            } else {
                // Sin id de contacto => intentar por teléfono o crear si hay teléfono
                $tel = preg_replace('/\D+/', '', (string)$this->request->get('contacto_telefono', $op->contacto_telefono));
                if ($tel !== '') {
                    $found = $this->findContactByPhone($op->codcliente, $tel);
                    if (!$found) {
                        // prueba por email si hay
                        $mailRaw = (string)$this->request->get('contacto_email', $op->contacto_email);
                        $mail    = filter_var($mailRaw, FILTER_VALIDATE_EMAIL) ? $mailRaw : '';
                        if ($mail) $found = $this->findContactByEmail($op->codcliente, $mail);
                    }

                    if ($found) {
                        $this->hydrateOppContactFromContacto($op, $found);
                    } else {
                        $data = [
                            'nombre'   => (string)$this->request->get('contacto_nombre', $op->contacto_nombre),
                            'email'    => (string)$this->request->get('contacto_email', $op->contacto_email),
                            'telefono' => $tel,
                            'cargo'    => (string)$this->request->get('contacto_cargo', $op->contacto_cargo),
                            'empresa'  => (string)$this->request->get('contacto_empresa', $op->contacto_empresa),
                        ];
                        $newCt = $this->createContactForClient($op->codcliente, $data);
                        if ($newCt) $this->hydrateOppContactFromContacto($op, $newCt);
                        else {
                            // no cortar: deja la opp sin contacto real
                            $op->contacto_id = null;
                        }
                    }
                } else {
                    // sin teléfono ni id: limpiar
                    $op->contacto_id = null;
                    $op->contacto_nombre = $op->contacto_email = $op->contacto_telefono = $op->contacto_cargo = $op->contacto_empresa = null;
                }
            }
        }

        if (false === $op->save()) {
            $errs = method_exists($op, 'getModelErrors') ? $op->getModelErrors() : ($op->errors ?? []);
            return $this->jsonError('No se pudo guardar la oportunidad.', ['model_errors' => $errs]);
        }
        return $this->jsonOk(['oportunidad' => $op->toArray()]);
    }



protected function actionNewOpp(): bool
{
    $nullIfEmpty = function ($v) { $v = is_string($v) ? trim($v) : $v; return ($v === '' || $v === null) ? null : $v; };
    $normalizeDateTime = function (?string $v): ?string {
        $v = trim((string)$v);
        if ($v === '') return null;
        try { return (new \DateTime($v))->format('Y-m-d H:i:s'); }
        catch (\Throwable $e) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? ($v . ' 00:00:00') : null; }
    };

    $op = new Oportunidad();
    $op->clear();

    // Mínimos / básicos (como ya tenías)
    $op->nombre = (string)$this->request->get('nombre', '');
    if ($op->nombre === '') {
        $op->nombre = (string)$this->request->get('contacto_empresa', '')
            ?: ((string)$this->request->get('contacto_nombre', '') ?: 'Nueva oportunidad');
    }
    $idetapaReq = $this->request->get('idetapa', $this->request->get('stage_id', null));
    if ($idetapaReq !== '' && $idetapaReq !== null) $op->idetapa = (int)$idetapaReq;

    $op->codagente  = $nullIfEmpty($this->request->get('codagente', null));
    $op->codcliente = $nullIfEmpty($this->request->get('codcliente', null));

    $op->valor_estimado = (float)($this->request->get('valor_estimado', 0) ?: 0);
    $op->probabilidad   = (int)  ($this->request->get('probabilidad',   0) ?: 0);

    $rawCierre = (string)$this->request->get('fecha_cierre_prevista', '');
    $op->fecha_cierre_prevista = ($rawCierre === '' || $rawCierre === '0000-00-00') ? null : $rawCierre;

    $rawUlt = (string)$this->request->get('ultima_actividad', '');
    if ($rawUlt === '' && $rawCierre !== '') $rawUlt = $rawCierre;
    $op->ultima_actividad   = $normalizeDateTime($rawUlt) ?? date('Y-m-d H:i:s');
    $op->fecha_cambio_etapa = date('Y-m-d H:i:s');

    // Contacto referencial (materia prima)
    $op->contacto_id       = $nullIfEmpty($this->request->get('contacto_id', null));
    $op->contacto_nombre   = $nullIfEmpty($this->request->get('contacto_nombre', null));
    $op->contacto_email    = $nullIfEmpty($this->request->get('contacto_email', null));
    $op->contacto_telefono = $nullIfEmpty($this->request->get('contacto_telefono', null));
    $op->contacto_cargo    = $nullIfEmpty($this->request->get('contacto_cargo', null));
    $op->contacto_empresa  = $nullIfEmpty($this->request->get('contacto_empresa', null));

    // NEW: flags web
    $op->web_consentimiento   = (bool)$this->request->get('web_consentimiento', false) ? 1 : 0;
    $op->web_newsletter_optin = (bool)$this->request->get('web_newsletter_optin', false) ? 1 : 0;

    // Si ya viene cliente y NO contacto => intentar resolver contacto por teléfono
    if (!empty($op->codcliente) && empty($op->contacto_id)) {
        $tel = preg_replace('/\D+/', '', (string)$op->contacto_telefono);
        if ($tel !== '') {
            $found = $this->findContactByPhone($op->codcliente, $tel);
            if ($found) {
                $this->hydrateOppContactFromContacto($op, $found);
            } else {
                $data = [
                    'nombre'   => (string)$op->contacto_nombre,
                    'email'    => (string)$op->contacto_email,
                    'telefono' => $tel,
                    'cargo'    => (string)$op->contacto_cargo,
                    'empresa'  => (string)$op->contacto_empresa,
                ];
                $newCt = $this->createContactForClient($op->codcliente, $data);
                if ($newCt) $this->hydrateOppContactFromContacto($op, $newCt);
            }
        } else {
            $op->contacto_id = null; // sin contacto
        }
    }

    if (false === $op->save()) {
        $errs = method_exists($op, 'getModelErrors') ? $op->getModelErrors() : ($op->errors ?? []);
        error_log('[CRMoportunidades:new-opp] save=false ' . json_encode(['errors' => $errs], JSON_UNESCAPED_UNICODE));
        return $this->jsonError('No se pudo crear la oportunidad.');
    }

    // Histórico de etapa inicial
    if (!empty($op->idetapa) && class_exists(\FacturaScripts\Plugins\MartosOS\Model\EtapaHistory::class)) {
        try {
            $hist = new \FacturaScripts\Plugins\MartosOS\Model\EtapaHistory();
            $hist->idoportunidad = $op->idoportunidad;
            $hist->idetapa       = $op->idetapa;
            $hist->entered_at    = date('Y-m-d H:i:s');
            $hist->save();
        } catch (\Throwable $e) {
            error_log('[CRMoportunidades:new-opp] etapa-history save warning: ' . $e->getMessage());
        }
    }

    return $this->jsonOk(['oportunidad' => $op->toArray()]);
}

    protected function actionDeleteOpp(): bool
    {
        $id = (int)$this->request->get('id');
        if ($id <= 0) {
            return $this->jsonError('ID inválido.');
        }
        $op = new Oportunidad();
        if (!$op->loadFromCode($id)) {
            return $this->jsonError('Oportunidad no encontrada.');
        }
        if (false === $op->delete()) {
            return $this->jsonError('No se pudo eliminar la oportunidad.');
        }
        return $this->jsonOk(['deleted' => $id]);
    }

    protected function actionNewAct(): bool
    {
        $idOpp = (int)$this->request->get('idoportunidad');
        if ($idOpp <= 0) {
            return $this->jsonError('Oportunidad inválida.');
        }

        $op = new Oportunidad();
        if (!$op->loadFromCode($idOpp)) {
            return $this->jsonError('Oportunidad no encontrada.');
        }

        $ac = new Actividad();
        $ac->idoportunidad = $idOpp;
        $ac->tipo = (string)$this->request->get('tipo', 'Llamada');
        $ac->fecha = (string)$this->request->get('fecha', date('Y-m-d') . ' 00:00:00');
        $ac->hora = (string)$this->request->get('hora', '00:00:00');
        $ac->descripcion = (string)$this->request->get('descripcion', '');
        $ac->prioridad = (string)$this->request->get('prioridad', 'Media');
        $ac->completada = (bool)$this->request->get('completada', false);
        $ac->codagente = $this->request->get('codagente', null);
        $ac->estado = (string)$this->request->get('estado', 'Pendiente');
        $ac->iniciador = (string)$this->request->get('iniciador', 'Agencia');

        if (false === $ac->save()) {
            return $this->jsonError('No se pudo crear la actividad.');
        }

        // Actualiza última actividad de la opp
        $op->ultima_actividad = date('Y-m-d H:i:s');
        $op->save();

        return $this->jsonOk(['actividad' => $ac->toArray()]);
    }

    /* ===================== Helpers JSON ===================== */

    protected function jsonOk($data = []): bool
    {
        // Evita render de Twig en respuesta AJAX
        $this->setTemplate(false);

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(['ok' => true] + (is_array($data) ? $data : []));
        return true;
    }

    protected function jsonError(string $message, $extra = []): bool
    {
        // Evita render de Twig en respuesta AJAX
        $this->setTemplate(false);

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            // Opcional: header('HTTP/1.1 400 Bad Request');
        }
        echo json_encode(['ok' => false, 'error' => $message] + (is_array($extra) ? $extra : []));
        return true;
    }

    // NEW: busca contacto por teléfono dentro de un cliente
protected function findContactByPhone(string $codcliente, string $telefono): ?Contacto
{
    $telefono = preg_replace('/\D+/', '', (string)$telefono);
    if ($telefono === '') return null;

    $ct = new Contacto();
    foreach ($ct->all([
        new DataBaseWhere('codcliente', $codcliente),
    ], ['fechaalta' => 'DESC']) as $c) {
        $cand = preg_replace('/\D+/', '', (string)($c->telefono1 ?: $c->telefono ?: ''));
        if ($cand !== '' && $cand === $telefono) {
            return $c;
        }
    }
    return null;
}

// NEW: crea un contacto para un cliente con los datos dados
/**
 * Crea un contacto para un cliente de forma robusta.
 * - Valida email (si no es válido, no lo asigna).
 * - Normaliza teléfono a dígitos y limita longitud.
 * - Rellena siempre `descripcion` con un valor humano.
 * - Reintenta el save() sin email si el validador lo tumba.
 */
protected function createContactForClient(string $codcliente, array $data): ?Contacto
{
    $ct = new Contacto();
    $ct->clear(); // por si el modelo lo soporta

    $nombre   = trim((string)($data['nombre'] ?? ''));
    $empresa  = trim((string)($data['empresa'] ?? ''));
    $cargo    = (string)($data['cargo'] ?? '');
    $emailRaw = trim((string)($data['email'] ?? ''));
    $telRaw   = (string)($data['telefono'] ?? '');

    // ✅ valida email y normaliza teléfono
    $email    = filter_var($emailRaw, FILTER_VALIDATE_EMAIL) ? $emailRaw : '';
    $telefono = substr(preg_replace('/\D+/', '', $telRaw), 0, 20); // solo dígitos, máx 20

    $ct->codcliente = $codcliente;
    $ct->nombre     = ($nombre !== '') ? $nombre : 'Contacto';
    $ct->email      = $email ?: null;                       // solo si es válido
    $ct->telefono1  = ($telefono !== '') ? $telefono : null;
    $ct->cargo      = $cargo;
    $ct->empresa    = $empresa;
    // 🔑 siempre una descripción útil
    $ct->descripcion = $nombre !== '' ? $nombre : ($empresa !== '' ? $empresa : 'Contacto');

    if (false === $ct->save()) {
        // Reintento suave: elimina email por si fuera el causante (formato/duplicado)
        if (!empty($ct->email)) {
            $ct->email = null;
            if (false === $ct->save()) {
                return null;
            }
        } else {
            return null;
        }
    }

    return $ct;
}


// NEW: copia datos de contacto real a los campos contacto_* de la oportunidad
protected function hydrateOppContactFromContacto(Oportunidad $op, Contacto $ct): void
{
    $op->contacto_id       = $ct->idcontacto;
    $op->contacto_nombre   = trim(($ct->nombre ?? '') . ' ' . ($ct->apellidos ?? ''));
    $op->contacto_email    = (string)($ct->email ?? '');
    $op->contacto_telefono = (string)($ct->telefono1 ?? $ct->telefono ?? '');
    $op->contacto_cargo    = (string)($ct->cargo ?? '');
    $op->contacto_empresa  = (string)($ct->empresa ?? '');
}


// NEW
    protected function actionCreateClientFromOpp(): bool
    {
        $id = (int)$this->request->get('id');
        if ($id <= 0) return $this->jsonError('ID inválido.');

        $op = new Oportunidad();
        if (!$op->loadFromCode($id)) return $this->jsonError('Oportunidad no encontrada.');
        if (!empty($op->codcliente)) return $this->jsonError('La oportunidad ya está asociada a un cliente.');

        // Materia prima desde la opp
        $nombreEmpresa  = (string)($op->contacto_empresa ?? '');
        $nombreContacto = (string)($op->contacto_nombre  ?? '');
        $emailRaw       = (string)($op->contacto_email   ?? '');
        $telRaw         = (string)($op->contacto_telefono ?? '');

        // Sanea
        $email    = filter_var($emailRaw, FILTER_VALIDATE_EMAIL) ? $emailRaw : '';
        $telefono = substr(preg_replace('/\D+/', '', $telRaw), 0, 20);

        if ($nombreEmpresa === '' && $nombreContacto === '' && $telefono === '' && $email === '') {
            return $this->jsonError('Faltan datos de contacto para crear el cliente.');
        }

        $db = $this->dataBase;
        $db->beginTransaction();

        try {
            // 1) Crear Cliente
            $cli = new Cliente();
            $cli->clear();
            $cli->nombre     = $nombreEmpresa ?: ($nombreContacto ?: 'Cliente sin nombre');
            $cli->email      = $email ?: null;
            $cli->telefono1  = $telefono ?: null;

            // Primer intento
            if (false === $cli->save()) {
                // Diagnóstico
                $errs = method_exists($cli, 'getModelErrors') ? $cli->getModelErrors() : ($cli->errors ?? []);
                $dbErr = method_exists($db, 'lastError') ? $db->lastError() : null;

                // 2º intento “autocuración” para validaciones típicas
                $retry = false;
                // Si el cifnif es requerido o está vacío, pon un valor neutro
                if ((isset($errs['cifnif']) && $errs['cifnif']) || empty($cli->cifnif)) {
                    $cli->cifnif = $cli->cifnif ?: '00000000Z'; // NIF genérico válido
                    $retry = true;
                }
                // Si pide país, fuerza ES (ajústalo si tu FS usa ISO-2/ISO-3)
                if ((isset($errs['codpais']) && $errs['codpais']) || empty($cli->codpais)) {
                    // ⚠️ Según tu instalación, puede ser 'ES' o 'ESP'
                    $cli->codpais = $cli->codpais ?: 'ES';
                    $retry = true;
                }

                if ($retry && $cli->save()) {
                    // ok tras el 2º intento
                } else {
                    $db->rollback();
                    return $this->jsonError('No se pudo crear el cliente.', [
                        'model_errors' => $errs,
                        'db_error'     => $dbErr,
                        // útil para ver qué datos llevaba el cliente al fallar:
                        'cliente_payload' => method_exists($cli, 'toArray') ? $cli->toArray() : [],
                    ]);
                }
            }

            // 2) Crear Contacto (opcional)
                        // 2) Usar el contacto principal que se crea automáticamente con el cliente
            $ct = null;
            $primaryId = 0;

            // según versiones/campos de FS puede ser idcontactofact o idcontacto
            if (isset($cli->idcontactofact) && (int)$cli->idcontactofact > 0) {
                $primaryId = (int)$cli->idcontactofact;
            } elseif (isset($cli->idcontacto) && (int)$cli->idcontacto > 0) {
                $primaryId = (int)$cli->idcontacto;
            }

            if ($primaryId > 0) {
                $ctModel = new Contacto();
                if ($ctModel->loadFromCode($primaryId)) {
                    // Actualiza SOLO si llega dato (no pises con vacío)
                    if ($nombreContacto !== '') $ctModel->nombre = $nombreContacto;
                    if ($email          !== '') $ctModel->email  = $email;
                    if ($telefono       !== '') $ctModel->telefono1 = $telefono;

                    $cargo = (string)($op->contacto_cargo ?? '');
                    $empresa = $nombreEmpresa;
                    if ($cargo   !== '') $ctModel->cargo   = $cargo;
                    if ($empresa !== '') $ctModel->empresa = $empresa;

                    if (empty($ctModel->descripcion)) {
                        $ctModel->descripcion = $ctModel->nombre ?: $cli->nombre ?: 'Contacto';
                    }

                    // Guardamos, pero si falla no bloqueamos el flujo
                    $ctModel->save();
                    $ct = $ctModel;
                }
            }
            // Si por cualquier motivo no hubiese contacto principal, no creamos otro.
            // Simplemente seguimos con $ct = null y usaremos los datos referenciales.


            // 3) Vincular la opp al cliente y copiar datos de contacto (si hay)
            $op->codcliente = $cli->codcliente;
            if ($ct) {
                $this->hydrateOppContactFromContacto($op, $ct);
            } else {
                $op->contacto_id       = null;
                $op->contacto_nombre   = $nombreContacto ?: null;
                $op->contacto_email    = $email ?: null;
                $op->contacto_telefono = $telefono ?: null;
                $op->contacto_cargo    = (string)($op->contacto_cargo ?? null);
                $op->contacto_empresa  = $nombreEmpresa ?: null;
            }

            if (false === $op->save()) {
                $errs = method_exists($op, 'getModelErrors') ? $op->getModelErrors() : ($op->errors ?? []);
                $db->rollback();
                return $this->jsonError('No se pudo actualizar la oportunidad.', ['model_errors' => $errs]);
            }

            $db->commit();

            return $this->jsonOk([
                'cliente' => [
                    'codcliente' => (string)$cli->codcliente,
                    'nombre'     => (string)$cli->nombre,
                    'email'      => (string)($cli->email ?? ''),
                    'telefono1'  => (string)($cli->telefono1 ?? ''),
                ],
                'contacto' => $ct ? [
                    'idcontacto' => (int)$ct->idcontacto,
                    'nombre'     => (string)$ct->nombre,
                    'email'      => (string)($ct->email ?? ''),
                    'telefono1'  => (string)($ct->telefono1 ?? ''),
                ] : null,
                'oportunidad' => $op->toArray(),
            ]);
        } catch (\Throwable $e) {
            $db->rollback();
            return $this->jsonError('Error inesperado: ' . $e->getMessage());
        }
    }


// NEW
protected function actionCreatePresupuesto(): bool
{
    // 1. Obtener y validar el ID de la oportunidad
    $id = (int)$this->request->get('id');
    if ($id <= 0) {
        return $this->jsonError('ID de oportunidad inválido.');
    }

    $op = new Oportunidad();
    if (false === $op->loadFromCode($id)) {
        return $this->jsonError('Oportunidad no encontrada.');
    }

    // 2. Validar prerrequisitos (la oportunidad debe tener un cliente asociado)
    if (empty($op->codcliente)) {
        return $this->jsonError('La oportunidad debe estar asociada a un cliente para crear un presupuesto.');
    }

    // 3. Iniciar una transacción para asegurar la integridad de los datos
    $this->dataBase->beginTransaction();

    try {
        // 4. Crear el encabezado del presupuesto
        // Usamos el namespace completo para evitar conflictos
        $presupuesto = new \FacturaScripts\Core\Model\PresupuestoCliente();
        $presupuesto->codcliente = $op->codcliente;
        $presupuesto->codagente = $op->codagente;
        
        // Cargamos el cliente para obtener su nombre
        $cliente = new Cliente();
        if ($cliente->loadFromCode($op->codcliente)) {
            $presupuesto->nombrecliente = $cliente->nombre;
        }

        // Usamos las notas de la oportunidad para las observaciones
        $presupuesto->observaciones = "Presupuesto generado desde la oportunidad: " . $op->nombre . "\n\n";
        $presupuesto->observaciones .= "Objetivos: " . ($op->objetivos_negocio ?: 'N/A') . "\n";
        $presupuesto->observaciones .= "Puntos de dolor: " . ($op->puntos_dolor ?: 'N/A');

        if (false === $presupuesto->save()) {
            throw new \Exception('Error al guardar el encabezado del presupuesto.');
        }

        // 5. Crear una línea en el presupuesto con el valor de la oportunidad
        $linea = $presupuesto->getNewLine(); // Método helper del modelo
        $linea->referencia = 'OPP-' . $op->idoportunidad;
        $linea->descripcion = $op->nombre;
        $linea->cantidad = 1;
        $linea->pvpunitario = $op->valor_estimado;

        if (false === $linea->save()) {
            throw new \Exception('El presupuesto se creó, pero falló la creación de la línea de detalle.');
        }
        
        // Si todo ha ido bien, confirmamos la transacción
        $this->dataBase->commit();

        // 6. Devolver una respuesta JSON con la URL para redirigir
        return $this->jsonOk([
            'message' => 'Presupuesto creado correctamente.',
            'idpresupuesto' => $presupuesto->idpresupuesto,
            'url' => 'EditPresupuestoCliente?code=' . $presupuesto->idpresupuesto
        ]);

    } catch (\Throwable $e) {
        // Si algo falla, revertimos todos los cambios
        $this->dataBase->rollback();
        return $this->jsonError($e->getMessage());
    }
}

// NEW
protected function actionCreateProyecto(): bool
{
    // 1. Obtener y validar el ID de la oportunidad
    $id = (int)$this->request->get('id');
    if ($id <= 0) {
        return $this->jsonError('ID de oportunidad inválido.');
    }

    $op = new Oportunidad();
    if (false === $op->loadFromCode($id)) {
        return $this->jsonError('Oportunidad no encontrada.');
    }

    // 2. Validar prerrequisitos
    if (empty($op->codcliente)) {
        return $this->jsonError('La oportunidad debe estar asociada a un cliente para crear un proyecto.');
    }

    // 3. Crear el proyecto
    try {
        // Usamos el namespace completo del modelo Proyecto que proporcionaste
        $proyecto = new \FacturaScripts\Plugins\Proyectos\Model\Proyecto();
        
        // El método clear() del modelo ya establece valores por defecto (fecha, estado, etc.)
        $proyecto->clear(); 

        // 4. Mapear los datos desde la oportunidad
        $proyecto->nombre = $op->nombre;
        $proyecto->codcliente = $op->codcliente;
        
        // Combinamos objetivos y dolores en la descripción del proyecto
        $proyecto->descripcion = "Proyecto generado desde la oportunidad CRM.\n\n";
        $proyecto->descripcion .= "== OBJETIVOS ==\n" . ($op->objetivos_negocio ?: 'No definidos.') . "\n\n";
        $proyecto->descripcion .= "== PUNTOS DE DOLOR ==\n" . ($op->puntos_dolor ?: 'No definidos.');

        // 5. Guardar el proyecto
        if (false === $proyecto->save()) {
            // Si el modelo tiene un método para obtener errores, lo usamos
            $errors = method_exists($proyecto, 'getErrors') ? implode(', ', $proyecto->getErrors()) : 'Error desconocido.';
            throw new \Exception('No se pudo guardar el proyecto: ' . $errors);
        }

        // 6. Devolver una respuesta JSON con la URL para redirigir
        // OJO: La URL de edición puede variar. 'EditProyecto' es una suposición.
        // Adáptala al nombre correcto de tu controlador si es diferente.
        return $this->jsonOk([
            'message' => 'Proyecto creado correctamente.',
            'idproyecto' => $proyecto->idproyecto,
            'url' => 'EditProyecto?code=' . $proyecto->idproyecto
        ]);

    } catch (\Throwable $e) {
        return $this->jsonError($e->getMessage());
    }
}

protected function findContactByEmail(string $codcliente, string $email): ?Contacto
{
    $email = trim(strtolower((string)$email));
    if ($email === '') return null;

    $ct = new Contacto();
    foreach ($ct->all([new DataBaseWhere('codcliente', $codcliente)], ['fechaalta' => 'DESC']) as $c) {
        if (strtolower((string)($c->email ?? '')) === $email) return $c;
    }
    return null;
}
protected function upsertPrimaryContactForClient(Cliente $cli, array $data): ?Contacto
{
    $nombre   = trim((string)($data['nombre'] ?? ''));
    $empresa  = trim((string)($data['empresa'] ?? ''));
    $cargo    = (string)($data['cargo'] ?? '');
    $emailRaw = trim((string)($data['email'] ?? ''));
    $telRaw   = (string)($data['telefono'] ?? '');

    $email    = filter_var($emailRaw, FILTER_VALIDATE_EMAIL) ? $emailRaw : '';
    $telefono = substr(preg_replace('/\D+/', '', $telRaw), 0, 20);

    // 1) Si el cliente ya tiene contacto por defecto, úsalo
    if (!empty($cli->idcontactofact ?? null)) {
        $ct = new Contacto();
        if ($ct->loadFromCode((int)$cli->idcontactofact)) {
            if ($nombre   !== '') $ct->nombre    = $nombre;
            if ($email    !== '') $ct->email     = $email;
            if ($telefono !== '') $ct->telefono1 = $telefono;
            if ($cargo    !== '') $ct->cargo     = $cargo;
            if ($empresa  !== '') $ct->empresa   = $empresa;
            if (empty($ct->descripcion)) $ct->descripcion = $ct->nombre ?: $cli->nombre;
            $ct->save(); // si fallase, no pasa nada: seguimos abajo
            return $ct;
        }
    }

    // 2) Dedup por teléfono
    if ($telefono !== '') {
        $found = $this->findContactByPhone($cli->codcliente, $telefono);
        if ($found) {
            if ($nombre  !== '') $found->nombre  = $nombre;
            if ($email   !== '') $found->email   = $email;
            if ($cargo   !== '') $found->cargo   = $cargo;
            if ($empresa !== '') $found->empresa = $empresa;
            if (empty($found->descripcion)) $found->descripcion = $found->nombre ?: $cli->nombre;
            $found->save();
            return $found;
        }
    }

    // 3) Dedup por email
    if ($email !== '') {
        $found = $this->findContactByEmail($cli->codcliente, $email);
        if ($found) {
            if ($nombre    !== '') $found->nombre    = $nombre;
            if ($telefono  !== '') $found->telefono1 = $telefono;
            if ($cargo     !== '') $found->cargo     = $cargo;
            if ($empresa   !== '') $found->empresa   = $empresa;
            if (empty($found->descripcion)) $found->descripcion = $found->nombre ?: $cli->nombre;
            $found->save();
            return $found;
        }
    }

    // 4) Si no existe, creamos uno nuevo (usa tu helper robusto)
    return $this->createContactForClient($cli->codcliente, [
        'nombre'   => $nombre ?: 'Contacto',
        'email'    => $email,
        'telefono' => $telefono,
        'cargo'    => $cargo,
        'empresa'  => $empresa,
    ]);
}

}
