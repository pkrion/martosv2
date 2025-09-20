<?php
namespace FacturaScripts\Plugins\MartosOS;
use FacturaScripts\Core\Controller\ApiRoot;
use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Template\InitClass;
use FacturaScripts\Plugins\MartosOS\Model\Etapa;
use FacturaScripts\Plugins\MartosOS\Model\Sector;
use FacturaScripts\Plugins\MartosOS\Model\Fuente;

class Init extends InitClass
{
    public function init(): void
    {
        // Semillas iniciales si las tablas están vacías
        $this->seedIfEmpty();
        Kernel::addRoute('/api/3/ma-ingest', 'ApiControllerMaIngest', -1);
        ApiRoot::addCustomResource('ma-ingest');
    }

    public function update(): void
    {
        $this->seedIfEmpty();
    }
    public function uninstall(): void
    {
    }


    protected function seedIfEmpty(): void
    {
        try {
            $etapa = new Etapa();
            if (0 === (int) $etapa->count([])) {
                $this->seedFromJson($etapa, __DIR__ . '/Seeds/etapas.json',
                    ['slug','nombre','orden','color','probabilidad_default','is_won','is_lost','is_active']);
            }
        } catch (\Throwable $e) {}

        try {
            $sector = new Sector();
            if (0 === (int) $sector->count([])) {
                $this->seedFromJson($sector, __DIR__ . '/Seeds/sectores.json',
                    ['slug','nombre','orden','is_active']);
            }
        } catch (\Throwable $e) {}

        try {
            $fuente = new Fuente();
            if (0 === (int) $fuente->count([])) {
                // tabla vacía → seed completo
                $this->seedFromJson($fuente, __DIR__ . '/Seeds/fuentes.json',
                    ['slug','nombre','canal','orden','is_active']);
            } else {
                // tabla NO vacía → backfill por slug (añade solo los que falten)
                $this->seedMissingFromJson(new Fuente(), __DIR__ . '/Seeds/fuentes.json',
                    ['slug','nombre','canal','orden','is_active'], 'slug', false);
            }
        } catch (\Throwable $e) {}
    }


    /**
     * Siembra los registros que falten comparando por $uniqueField (por defecto 'slug').
     * - $fields: columnas permitidas (incluye 'slug').
     * - $updateExisting=false: no toca los existentes, solo inserta los faltantes.
     */
    protected function seedMissingFromJson($model, string $file, array $fields, string $uniqueField = 'slug', bool $updateExisting = false): void
    {
        try {
            if (!is_readable($file)) { error_log('[MartosOS][seed] no se puede leer: ' . $file); return; }
            $rows = json_decode((string) file_get_contents($file), true);
            if (!is_array($rows))   { error_log('[MartosOS][seed] JSON inválido: ' . $file); return; }

            $class = get_class($model);
            foreach ($rows as $row) {
                if (!isset($row[$uniqueField])) continue;
                $slug = (string) $row[$uniqueField];

                /** @var \FacturaScripts\Core\Model\Base\ModelClass $it */
                $it = new $class();
                $exists = method_exists($it, 'loadFromCode') && $it->loadFromCode($uniqueField, $slug);

                if ($exists) {
                    if ($updateExisting) {
                        foreach ($fields as $f) {
                            if ($f === $uniqueField) continue;
                            if (array_key_exists($f, $row)) $it->$f = $row[$f];
                        }
                        $it->save();
                    }
                } else {
                    foreach ($fields as $f) {
                        if (array_key_exists($f, $row)) $it->$f = $row[$f];
                    }
                    $it->save();
                }
            }
        } catch (\Throwable $e) {
            error_log('[MartosOS][seed][ERR] ' . $e->getMessage());
        }
    }

}
