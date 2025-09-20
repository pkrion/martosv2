<?php
namespace FacturaScripts\Plugins\MartosOS\Model;

use FacturaScripts\Core\Model\Base\ModelClass;
use FacturaScripts\Core\Model\Base\ModelTrait;
use FacturaScripts\Dinamic\Model\Contacto;
use FacturaScripts\Core\Base\DataBase\DataBaseWhere;


class Oportunidad extends ModelClass
{
    use ModelTrait;

    // -------- Core --------
    public $idoportunidad;
    public $nombre;
    public $codcliente;               // opcional
    public $codagente;
    public $valor_estimado;
    public $fecha_cierre_prevista;    // YYYY-MM-DD (nullable)
    public $probabilidad;             // 0..100
    public $idetapa;                  // FK etapa
    public $idfuente;                 // FK fuente (mos_crm_fuentes)
    public $idsector;                 // FK sector
    public $resultado;                // 'Abierta' | 'Ganada' | 'Perdida' (o lo que uses)
    public $ultima_actividad;         // datetime/string
    public $fecha_cambio_etapa;       // datetime
    public $objetivos_negocio;
    public $puntos_dolor;

    // -------- Contacto referencial (siempre en la oportunidad) --------
    public $contacto_id;              // idcontacto core del que se copió (opcional)
    public $contacto_nombre;
    public $contacto_email;
    public $contacto_telefono;
    public $contacto_cargo;
    public $contacto_empresa;

    // -------- Metadatos del formulario web --------
    /** @deprecated Unificado en puntos_dolor. Se mantiene por compatibilidad de esquema. */
    public $web_mensaje;
    public $web_utm_source;
    public $web_utm_medium;
    public $web_utm_campaign;
    public $web_referer;
    public $web_first_landing_page;
    public $web_newsletter_optin;     // bool
    public $web_consentimiento;       // bool
    public $web_form_id;
    public $web_form_name;

    // --- Último evento recibido ---
    public $web_event_type_last;   // form|call|whatsapp|email
    public $web_event_id_last;     // event_id del último evento
    public $web_origin_last;       // p.ej. 'floating_button'

    // --- IP del usuario (RGPD) ---
    public $web_remote_ip;         // IPv4/IPv6 (varchar 45)

    // --- Atribución First Touch (FT) ---
    public $web_channel_ft;
    public $web_source_ft;
    public $web_medium_ft;
    public $web_referrer_ft;
    public $web_landing_ft;
    public $web_click_id_ft;
    public $web_click_id_type_ft;

    // --- Atribución Last Touch (LT) ---
    public $web_channel_lt;
    public $web_source_lt;
    public $web_medium_lt;
    public $web_referrer_lt;
    public $web_landing_lt;
    public $web_click_id_lt;
    public $web_click_id_type_lt;

    // --- Sesión / dispositivo / navegación ---
    public $web_session_id;
    public $web_pageviews;
    public $web_device_type;
    public $web_user_agent;
    public $web_current_url;
    public $web_previous_url;
    public $web_recent_pages_json; // JSON compacto (máx. 5 items)
    public $web_recent_1;
    public $web_recent_2;
    public $web_recent_3;
    public $web_recent_4;
    public $web_recent_5;


    // =========================================================
    // Config tabla
    // =========================================================
    public static function tableName(): string
    {
        return 'oportunidades';
    }

    public static function primaryColumn(): string
    {
        return 'idoportunidad';
    }

    // =========================================================
    // Defaults suaves
    // =========================================================
    public function clear(): void
    {
        parent::clear();

        // defaults "suaves": sólo si están vacíos
        $this->probabilidad           = $this->probabilidad           ?? 0;
        $this->resultado              = $this->resultado              ?? 'Abierta';
        $this->idetapa                = $this->idetapa                ?? 1;     // etapa 1 si no llega
        $this->web_newsletter_optin   = (bool)($this->web_newsletter_optin   ?? false);
        $this->web_consentimiento     = (bool)($this->web_consentimiento     ?? false);

        // props virtuales limpias
        $this->web_recent_1 = $this->web_recent_2 = $this->web_recent_3 = $this->web_recent_4 = $this->web_recent_5 = null;
    }
    public function save(): bool
    {
        $this->fecha_cierre_prevista = $this->normalizeDateOrNull($this->fecha_cierre_prevista);
        return parent::save();
    }

    // =========================================================
    // Helpers útiles
    // =========================================================

    /** Oportunidad sin cliente asociado. */
    public function esAnonima(): bool
    {
        return empty($this->codcliente);
    }

    /** Nombre compacto para tarjetas/lista. */
    public function contactoDisplay(): string
    {
        return $this->contacto_nombre
            ?: ($this->contacto_email ?: ($this->contacto_telefono ?: ''));
    }

    protected function normalizeDateOrNull($v): ?string
    {
        if ($v === null) return null;
        $s = trim((string)$v);
        if ($s === '') return null;

        // Acepta DD/MM/YYYY
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $s)) {
            [$d,$m,$y] = explode('/', $s);
            if (checkdate((int)$m, (int)$d, (int)$y)) {
                return sprintf('%04d-%02d-%02d', $y, $m, $d);
            }
            return null;
        }

        // YYYY-MM-DD válido
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;

        // Otros formatos → inténtalo y si no, null
        try {
            $dt = new \DateTime($s);
            return $dt->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Copia segura de un Contacto core al bloque referencial. */
    public function applyContacto(Contacto $ct): void
    {
        $this->contacto_id       = $ct->idcontacto;
        $this->contacto_nombre   = trim($ct->fullName());
        $this->contacto_email    = $ct->email ?: null;
        $this->contacto_telefono = $ct->telefono ?: null;
        $this->contacto_cargo    = $ct->cargo ?: null;
        $this->contacto_empresa  = $ct->empresa ?: null;
    }

    // ---- Normalizador de claves (quita acentos/símbolos y pasa a snake_case) ----
    protected function normalizeKey(string $k): string
    {
        $k = trim($k);
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $k);
            if ($t !== false) $k = $t;
        }
        $k = strtolower($k);
        $k = preg_replace('/[^a-z0-9]+/', '_', $k);
        return trim($k, '_');
    }

    // ---- Fecha flexible a 'Y-m-d H:i:s' (acepta ISO/fecha corta) ----
   // Reemplaza tu normalizeDateTime por esta versión
protected function normalizeDateTime(?string $v): ?string
{
    $v = trim((string)$v);
    if ($v === '') return null;

    $tzLocal = new \DateTimeZone(\date_default_timezone_get() ?: 'Europe/Madrid');

    // Unix timestamp (s o ms)
    if (ctype_digit($v)) {
        $ts = strlen($v) > 10 ? (int)substr($v, 0, 10) : (int)$v;
        $dt = (new \DateTime('@' . $ts))->setTimezone($tzLocal);
        return $dt->format('Y-m-d H:i:s');
    }

    try {
        // ¿Trae offset/Z al final? (ISO 8601 con TZ)
        $hasTz = (bool)preg_match('/(Z|[+\-]\d{2}:\d{2})$/', $v);

        // Si NO trae TZ, interprétala ya en local; si trae TZ, parsea y luego convierte
        $dt = $hasTz ? new \DateTime($v) : new \DateTime($v, $tzLocal);
        $dt->setTimezone($tzLocal);

        return $dt->format('Y-m-d H:i:s');
    } catch (\Throwable $e) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return $v . ' 00:00:00';
        return null;
    }
}


    // ---- Desglosa el JSON de páginas recientes a 5 strings legibles ----
    public function syncRecentPageFields(): void
    {
        $items = [];
        if (!empty($this->web_recent_pages_json)) {
            $arr = json_decode((string)$this->web_recent_pages_json, true);
            if (is_array($arr)) $items = $arr;
        }
        $lines = [];
        foreach (array_slice($items, 0, 5) as $it) {
            $title = isset($it['title']) ? (string)$it['title'] : '';
            $path  = isset($it['path'])  ? (string)$it['path']  : '';
            $ts    = isset($it['time_spent']) ? (int)$it['time_spent'] : 0;
            $sc    = isset($it['scroll_max']) ? (int)$it['scroll_max'] : 0;
            $url   = isset($it['url']) ? (string)$it['url'] : '';
            $lines[] = trim(sprintf('%s · %s · tiempo %ss · scroll %d%% · %s', $title, $path, $ts, $sc, $url));
        }
        for ($i = 0; $i < 5; $i++) {
            $prop = 'web_recent_' . ($i + 1);
            $this->$prop = $lines[$i] ?? null;
        }
    }

    // ---- Resolver slug de fuente a partir de FT/LT del payload ----
    public function fuenteSlugFromAttrib(array $p): string
    {
        $ch   = strtolower((string)($p['channel_ft'] ?? $p['channel_lt'] ?? ''));
        $src  = strtolower((string)($p['source_ft']  ?? $p['source_lt']  ?? ''));
        $med  = strtolower((string)($p['medium_ft']  ?? $p['medium_lt']  ?? ''));
        $clid = strtolower((string)($p['click_id_type_ft'] ?? $p['click_id_type_lt'] ?? ''));

        // Paid por click id
        if ($clid !== '') {
            $map = [
                'gclid'   => 'paid-google-cpc',
                'msclkid' => 'paid-bing-cpc',
                'fbclid'  => 'paid-facebook-cpc',
                'ttclid'  => 'paid-tiktok-cpc',
                'twclid'  => 'paid-twitter-cpc',
            ];
            return $map[$clid] ?? 'paid-google-cpc';
        }

        // Direct
        if ($ch === 'direct' || ($ch === '' && $src === '' && $med === '')) return 'directo';

        // Organic
        if ($ch === 'organic' || $med === 'organic') {
            if (str_contains($src, 'google'))     return 'organico-google';
            if (str_contains($src, 'bing'))       return 'organico-bing';
            if (str_contains($src, 'duck'))       return 'organico-duckduckgo';
            return 'organico-otros';
        }

        // Social
        if ($ch === 'social' || $med === 'social') {
            if (str_contains($src, 'facebook'))   return 'social-facebook';
            if (str_contains($src, 'instagram'))  return 'social-instagram';
            if (str_contains($src, 'linkedin'))   return 'social-linkedin';
            if (str_contains($src, 'twitter') || $src === 'x') return 'social-x';
            if (str_contains($src, 'whatsapp'))   return 'social-whatsapp';
            if (str_contains($src, 'youtube'))    return 'social-youtube';
            if (str_contains($src, 'reddit'))     return 'social-reddit';
            return 'social-otros';
        }

        // Referral genérico
        if ($ch === 'referral' || $med === 'referral') return 'referido';

        // Último recurso
        return 'directo';
    }

    // ---- Lookup de idfuente por slug con cache simple ----
    protected static $__FUENTE_CACHE = [];

    // En Oportunidad.php
    public function fuenteIdBySlug(string $slug): ?int
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }
    
        if (array_key_exists($slug, self::$__FUENTE_CACHE)) {
            return self::$__FUENTE_CACHE[$slug] ?: null;
        }
    
        try {
            $fuenteModel = new \FacturaScripts\Plugins\MartosOS\Model\Fuente();
            
            // Creamos la condición de búsqueda como en la documentación
            $where = [new DataBaseWhere('slug', $slug)];
            
            // Usamos el método all() con el filtro
            $results = $fuenteModel->all($where);
    
            // Si hemos obtenido al menos un resultado, usamos el primero
            if (!empty($results)) {
                $id = (int) $results[0]->idfuente;
                self::$__FUENTE_CACHE[$slug] = $id;
                return $id;
            }
        } catch (\Throwable $e) {
            // En caso de un error grave de base de datos
            error_log('[Oportunidad][fuenteIdBySlug][DB_ERROR] ' . $e->getMessage());
        }
    
        self::$__FUENTE_CACHE[$slug] = null;
        return null;
    }
    // =========================================================
    // Mapeo desde payload web
    // =========================================================

    /**
     * Aplica un payload web (form/call/whatsapp) a la oportunidad.
     * - Contacto, consents, FT/LT, sesión, navegación, último evento e IP.
     * - Mensaje del form → **puntos_dolor** (no rellenamos web_mensaje).
     * - No mezcla phone_dialed/whatsapp_to con contacto_telefono.
     * - Rellena idfuente a partir de FT/LT si no llega.
     * @param array<string,mixed> $payload
     * @param array<string,string> $map clave_form => clave_modelo (opcional)
     */
    public function applyWebPayload(array $payload, array $map = []): void
    {
        // --- 0) Aplana y normaliza fields_raw (si llega como diccionario con etiquetas libres)
        if (!empty($payload['fields_raw']) && is_array($payload['fields_raw'])) {
            $norm = [];
            foreach ($payload['fields_raw'] as $k => $v) {
                $nk = $this->normalizeKey((string)$k);
                $norm[$nk] = is_scalar($v) ? (string)$v : json_encode($v);
            }
            // No pisar top-level explícito
            $payload = $payload + $norm;
        }

        // --- 1) Contacto + mensaje unificado en puntos_dolor ---
        $defaults = [
            // Contacto (ES/EN + variantes comunes)
            'nombre'                => 'contacto_nombre',
            'name'                  => 'contacto_nombre',
            'your-name'             => 'contacto_nombre',

            'email'                 => 'contacto_email',
            'your-email'            => 'contacto_email',
            'correo'                => 'contacto_email',

            'telefono'              => 'contacto_telefono',
            'your-phone'            => 'contacto_telefono',
            'tel'                   => 'contacto_telefono',

            'empresa'               => 'contacto_empresa',
            'company'               => 'contacto_empresa',
            'company_name'          => 'contacto_empresa',
            'business'              => 'contacto_empresa',
            'nombre_de_tu_empresa'  => 'contacto_empresa',

            // Mensaje → unificado en puntos_dolor
            'mensaje'                       => 'puntos_dolor',
            'message'                       => 'puntos_dolor',
            'your-message'                  => 'puntos_dolor',
            'consulta'                      => 'puntos_dolor',
            'lead_message'                  => 'puntos_dolor',
            'en_que_podemos_ayudarte'       => 'puntos_dolor',

            // UTM explícitas / referer / first landing
            'utm_source'    => 'web_utm_source',
            'utm_medium'    => 'web_utm_medium',
            'utm_campaign'  => 'web_utm_campaign',
            'referer'       => 'web_referer',
            'first_landing' => 'web_first_landing_page',

            // Consents (booleanos; "on" -> true)
            'marketing_optin'          => 'web_newsletter_optin',
            'rgpd_consent'             => 'web_consentimiento',
            'no_label_marketing_optin' => 'web_newsletter_optin',
            'no_label_rgpd_accept'     => 'web_consentimiento',

            // Form meta
            'form_id'       => 'web_form_id',
            'form_name'     => 'web_form_name',
        ];
        $map = $map ? ($map + $defaults) : $defaults;

        foreach ($map as $inKey => $modelKey) {
            if (!array_key_exists($inKey, $payload)) continue;
            $val = $payload[$inKey];
            if (in_array($modelKey, ['web_newsletter_optin','web_consentimiento'], true)) {
                $val = filter_var($val, FILTER_VALIDATE_BOOLEAN);
            }
            $this->$modelKey = ($val === '') ? null : $val;
        }

        // Teléfono de contacto: NO usar phone_dialed/whatsapp_to (eventos)
        if (empty($this->contacto_telefono)) {
            foreach (['contact_phone'] as $k) {
                if (!empty($payload[$k])) {
                    $this->contacto_telefono = (string)$payload[$k];
                    break;
                }
            }
        }
        
        // --- 2) Último evento + IP ---
        if (isset($payload['type']))      $this->web_event_type_last = (string)$payload['type'];
        if (isset($payload['event_id']))  $this->web_event_id_last   = (string)$payload['event_id'];
        if (isset($payload['origin']))    $this->web_origin_last     = (string)$payload['origin'];
        if (isset($payload['client_ip'])) $this->web_remote_ip       = (string)$payload['client_ip'];

        // --- 3) Atribución FT / LT ---
        $ftMap = [
            'channel_ft'       => 'web_channel_ft',
            'source_ft'        => 'web_source_ft',
            'medium_ft'        => 'web_medium_ft',
            'referrer_ft'      => 'web_referrer_ft',
            'landing_url_ft'   => 'web_landing_ft',
            'click_id_ft'      => 'web_click_id_ft',
            'click_id_type_ft' => 'web_click_id_type_ft',
        ];
        foreach ($ftMap as $k => $dst) if (isset($payload[$k])) $this->$dst = (string)$payload[$k];

        $ltMap = [
            'channel_lt'       => 'web_channel_lt',
            'source_lt'        => 'web_source_lt',
            'medium_lt'        => 'web_medium_lt',
            'referrer_lt'      => 'web_referrer_lt',
            'landing_url_lt'   => 'web_landing_lt',
            'click_id_lt'      => 'web_click_id_lt',
            'click_id_type_lt' => 'web_click_id_type_lt',
        ];
        foreach ($ltMap as $k => $dst) if (isset($payload[$k])) $this->$dst = (string)$payload[$k];

        // --- 4) Sesión / dispositivo / navegación ---
        if (isset($payload['session_id']))           $this->web_session_id   = (string)$payload['session_id'];
        if (isset($payload['pageviews_in_session'])) $this->web_pageviews    = (int)$payload['pageviews_in_session'];
        if (isset($payload['device_type']))          $this->web_device_type  = (string)$payload['device_type'];
        if (isset($payload['user_agent_short']))     $this->web_user_agent   = (string)$payload['user_agent_short'];
        if (isset($payload['current_url']))          $this->web_current_url  = (string)$payload['current_url'];
        if (isset($payload['previous_url']))         $this->web_previous_url = (string)$payload['previous_url'];

        if (!empty($payload['recent_pages']) && is_array($payload['recent_pages'])) {
            $this->web_recent_pages_json = json_encode(array_slice($payload['recent_pages'], 0, 5));
        }

        // --- 5) Nombre de oportunidad si está vacío ---
        // --- 5) Nombre inteligible si está vacío o es el placeholder ---
        if (empty($this->nombre) || strtolower(trim($this->nombre)) === 'nueva oportunidad') {
            // 1) Tipo de evento
            $etype = (string)($this->web_event_type_last ?? ($payload['type'] ?? ''));
            $labels = [
                'call_click'     => 'Llamada',
                'whatsapp_click' => 'WhatsApp',
                'form_submit'    => 'Formulario',
                'email_click'    => 'Email',
            ];
            $prefix = $labels[$etype] ?? ($etype ? ucfirst(str_replace('_',' ', $etype)) : 'Oportunidad');

            
            // 2) Fecha/hora del evento (timestamp → d/m/Y H:i)
            $whenStr = $this->normalizeDateTime(
                (string)($payload['timestamp'] ?? $payload['event_timestamp'] ?? $this->ultima_actividad ?? '')
            ) ?: date('Y-m-d H:i:s');
            try {
                $dt = new \DateTime($whenStr);
                $whenHuman = $dt->format('d/m/Y H:i');
            } catch (\Throwable $e) {
                $whenHuman = date('d/m/Y H:i');
            }

            

            // 4) Quién (empresa o nombre de contacto)
            $who = $this->contacto_empresa ?: ($this->contacto_nombre ?: '');
            $who = $who !== '' ? (' — ' . $who) : '';

            // 5) Nombre final
            $this->nombre = sprintf('%s %s%s', $prefix, $whenHuman, $who);
        }

        // --- 6) Timestamp del evento → ultima_actividad (no tocamos fecha_cierre_prevista)
        $ts = $payload['timestamp']
            ?? $payload['event_timestamp']
            ?? $payload['ts']
            ?? null;

        if ($ts) {
            $this->ultima_actividad = $this->normalizeDateTime((string)$ts) ?: $this->ultima_actividad;
        } elseif (!empty($payload['ultima_actividad'])) { // compat
            $ua = $this->normalizeDateTime((string)$payload['ultima_actividad']);
            if ($ua) $this->ultima_actividad = $ua;
        }

        // --- 7) Entry URL -> primera landing si está vacía
        if (empty($this->web_first_landing_page) && !empty($payload['entry_url'])) {
            $this->web_first_landing_page = (string)$payload['entry_url'];
        }       
        // --- 8) Resolver ID de la fuente de forma centralizada ---
        $this->idfuente = $this->_resolveIdFuente($payload);

        // --- 9) Sincroniza los 5 campos legibles de navegación
        $this->syncRecentPageFields();
    }
    
    private function _resolveIdFuente(array $payload): ?int
    {
        // --- Prioridad 1: ID numérico explícito ---
        $rawId = $payload['idfuente'] ?? null;
        if (is_numeric($rawId)) {
            return (int) $rawId;
        }

        // --- Prioridad 2: Slug explícito ---
        $explicitSlug = strtolower(trim((string)(
            $payload['fuente']       ?? 
            $payload['fuente_slug']  ?? 
            ($rawId ?? '') // Reutilizamos $rawId si era un string no numérico
        )));

        if ($explicitSlug !== '') {
            $id = $this->fuenteIdBySlug($explicitSlug);
            if ($id !== null) {
                return $id;
            }
        }

        // --- Prioridad 3: Deducir slug desde datos de atribución (FT/LT) ---
        $derivedSlug = $this->fuenteSlugFromAttrib($payload);
        $id = $this->fuenteIdBySlug($derivedSlug);
        if ($id !== null) {
            return $id;
        }

        // --- Prioridad 4: Fallback final a 'directo' ---
        // Si todo lo demás falla, se asume que la visita fue directa.
        // NOTA: Es crucial que una fuente con slug 'directo' exista en la tabla 'mos_crm_fuentes'.
        return $this->fuenteIdBySlug('directo');
    }
}