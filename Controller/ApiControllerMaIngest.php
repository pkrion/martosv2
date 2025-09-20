<?php
namespace FacturaScripts\Plugins\MartosOS\Controller;

use FacturaScripts\Core\Template\ApiController;
use FacturaScripts\Plugins\MartosOS\Model\Oportunidad;

class ApiControllerMaIngest extends ApiController
{
    /** Activar/desactivar logs de depuración */
    private const MA_DEBUG = false;

    /** Escribir logs en archivo propio (evita truncado de nginx) */
    private const MA_LOG_TO_FILE = false;
    private const MA_LOG_FILE    = '/var/log/facturascripts/ma_ingest.log';

    /** Tamaño del chunk de escritura (cada chunk = 1 línea) */
    private const MA_CHUNK_BYTES = 2000;

    // ====================== UTILIDADES DE LOG ======================

    private function maWriteLine(string $line): void
    {
        if (self::MA_LOG_TO_FILE) {
            error_log($line . PHP_EOL, 3, self::MA_LOG_FILE);
        } else {
            error_log($line);
        }
    }

    private function maWriteChunked(string $prefix, string $payload): void
    {
        $len = strlen($payload);
        if ($len <= self::MA_CHUNK_BYTES) {
            $this->maWriteLine($prefix . $payload);
            return;
        }
        $parts = (int)ceil($len / self::MA_CHUNK_BYTES);
        for ($i = 0; $i < $parts; $i++) {
            $chunk = substr($payload, $i * self::MA_CHUNK_BYTES, self::MA_CHUNK_BYTES);
            $this->maWriteLine($prefix . '[' . ($i + 1) . '/' . $parts . '] ' . $chunk);
        }
    }

    private function maLogJson(string $tag, string $reqId, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false) {
            $this->maWriteChunked("[$tag][$reqId] ", print_r($data, true));
            return;
        }
        $this->maWriteChunked("[$tag][$reqId] ", $json);
    }

    /** Para diagnóstico: claves candidatas del payload → campos del modelo */
    private function fieldSynonyms(): array
    {
        return [
            'contacto_nombre'         => ['lead_name','nombre','name','your-name'],
            'contacto_email'          => ['lead_email','email','your-email','correo'],
            'contacto_telefono'       => ['lead_phone','telefono','phone','your-phone','tel'],
            'contacto_empresa'        => ['empresa','company','company_name','business','nombre_de_tu_empresa'],
            'puntos_dolor'            => ['mensaje','message','your-message','consulta','lead_message','en_que_podemos_ayudarte'],
            'web_first_landing_page'  => ['entry_url','first_landing'],
        ];
    }

    private function collectFieldCandidates(array $payload): array
    {
        $map = $this->fieldSynonyms();
        $out = [];
        foreach ($map as $target => $keys) {
            $present = [];
            foreach ($keys as $k) {
                if (array_key_exists($k, $payload)) $present[$k] = $payload[$k];
            }
            $out[$target] = $present;
        }
        return $out;
    }

    // ====================== CONTROLADOR ======================

    protected function runResource(): void
    {
        // --- CORS preflight ---
        if (isset($_SERVER['REQUEST_METHOD']) && 'OPTIONS' === $_SERVER['REQUEST_METHOD']) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Headers: Content-Type, Token, X-API-Key, X-MA-Nonce');
            header('Access-Control-Allow-Methods: POST, OPTIONS');
            $this->response->setStatusCode(204);
            $this->response->setContent('');
            return;
        }
        header('Access-Control-Allow-Origin: *');

        // --- Request ID para correlación ---
        try {
            $reqId = bin2hex(random_bytes(4));
        } catch (\Throwable $e) {
            $reqId = (string)mt_rand(100000, 999999);
        }

        // --- Parse payload (JSON o POST plano) ---
        $contentType = $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        $raw         = file_get_contents('php://input') ?: '';
        $json        = (stripos($contentType, 'application/json') !== false) ? json_decode($raw, true) : null;
        $payload     = is_array($json) ? $json : (empty($_POST) ? ['_raw' => $raw] : $_POST);

        // --- Aplanar maattrib_core sobre top-level si viene anidado ---
        if (isset($payload['maattrib_core']) && is_array($payload['maattrib_core'])) {
            $payload = $payload['maattrib_core'] + $payload; // prioridad a core
            unset($payload['maattrib_core']);
        }

        // --- Inyectar cabeceras útiles si no vienen en JSON ---
        if (empty($payload['client_ip']) && isset($_SERVER['REMOTE_ADDR'])) {
            $payload['client_ip'] = $_SERVER['REMOTE_ADDR'];
        }
        if (empty($payload['user_agent']) && isset($_SERVER['HTTP_USER_AGENT'])) {
            $payload['user_agent'] = $_SERVER['HTTP_USER_AGENT']; // por si quieres mapearlo en el modelo
        }

        // --- PREMAP logs ---
        if (self::MA_DEBUG) {
            $headers = function_exists('getallheaders') ? getallheaders() : [];
            $this->maLogJson('MaIngest:PREMAP', $reqId, [
                'meta' => [
                    'ts'           => date('c'),
                    'method'       => $_SERVER['REQUEST_METHOD'] ?? null,
                    'remote_addr'  => $_SERVER['REMOTE_ADDR'] ?? null,
                    'content_type' => $contentType,
                    'content_len'  => $_SERVER['CONTENT_LENGTH'] ?? null,
                    'headers'      => $headers,
                ],
                'payload' => $payload,
            ]);
            $this->maLogJson('MaIngest:PREMAP-FIELDS', $reqId, [
                'candidates' => $this->collectFieldCandidates($payload),
            ]);
        }

        // --- Crear y mapear a Oportunidad ---
        $op = new Oportunidad();
        try {
            $op->clear(); // defaults suaves (idetapa=1, etc.)
            $op->applyWebPayload($payload);
            
            // Si por lo que sea no viene timestamp, asegura ultima_actividad = ahora
            if (empty($op->ultima_actividad)) {
                $op->ultima_actividad = date('Y-m-d H:i:s');
            }

            // --- POSTMAP logs ---
            if (self::MA_DEBUG) {
                $snap = $op->toArray();
                // Algunos campos no siempre aparecen en toArray()
                $snap['_idetapa']               = $op->idetapa;
                $snap['_ultima_actividad']      = $op->ultima_actividad;
                $snap['_fecha_cierre_prevista'] = $op->fecha_cierre_prevista;
                $this->maLogJson('MaIngest:POSTMAP', $reqId, $snap);

                $vals = [
                    'contacto_nombre'        => $op->contacto_nombre,
                    'contacto_email'         => $op->contacto_email,
                    'contacto_telefono'      => $op->contacto_telefono,
                    'contacto_empresa'       => $op->contacto_empresa,
                    'puntos_dolor'           => $op->puntos_dolor,
                    'web_first_landing_page' => $op->web_first_landing_page,
                    'idfuente'               => $op->idfuente,
                    'web_recent_1'           => $op->web_recent_1,
                    'web_recent_2'           => $op->web_recent_2,
                    'web_recent_3'           => $op->web_recent_3,
                    'web_recent_4'           => $op->web_recent_4,
                    'web_recent_5'           => $op->web_recent_5,
                ];
                $cands = $this->collectFieldCandidates($payload);
                $gaps  = [];
                foreach ($vals as $target => $val) {
                    $present = $cands[$target] ?? [];
                    if ((is_null($val) || $val === '') && !empty($present)) {
                        $gaps[$target] = [
                            'present_keys' => array_keys($present),
                            'present_vals' => array_values($present),
                            'final_val'    => $val,
                        ];
                    }
                }
                $this->maLogJson('MaIngest:POSTMAP-FIELDS', $reqId, [
                    'values' => $vals,
                    'gaps'   => $gaps,
                ]);
            }

            // Guardar
            $saved = $op->save();

            // Log de error si falla
            if (self::MA_DEBUG && !$saved) {
                $errs = method_exists($op, 'getModelErrors') ? $op->getModelErrors() : ($op->errors ?? []);
                $this->maLogJson('MaIngest:SAVE-ERR', $reqId, [
                    'errors' => $errs,
                    'model'  => $op->toArray(),
                ]);
            }
        } catch (\Throwable $e) {
            if (self::MA_DEBUG) {
                $this->maWriteChunked('[MaIngest:EX][' . $reqId . '] ', $e->getMessage() . ' :: ' . $e->getTraceAsString());
            }
            $saved = false;
        }

        // --- Respuesta estándar ---
        $this->response->setStatusCode(200);
        $this->response->headers->set('Content-Type', 'application/json; charset=utf-8');
        $this->response->setContent(json_encode([
            'ok' => (bool)$saved,
            'id' => $saved ? ($op->idoportunidad ?? null) : null,
        ]));
    }
}
