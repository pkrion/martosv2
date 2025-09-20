<?php
namespace FacturaScripts\Plugins\MartosOS\Service;

use FacturaScripts\Plugins\MartosOS\Model\Etapa;
use FacturaScripts\Plugins\MartosOS\Model\Sector;
use FacturaScripts\Plugins\MartosOS\Model\Fuente;

class OptionsProvider
{
    public static function stages(): array
    {
        $m = new Etapa();
        return array_map(function($e){
            return [
                'id' => (int) $e->idetapa,
                'slug' => (string) $e->slug,
                'nombre' => (string) $e->nombre,
                'orden' => (int) $e->orden,
                'color' => (string) $e->color,
                'probabilidad' => (int) $e->probabilidad_default,
                'is_won' => (bool) $e->is_won,
                'is_lost' => (bool) $e->is_lost,
                'is_active' => (bool) $e->is_active,
            ];
        }, $m->all([], ['orden' => 'ASC']));
    }

    public static function sectors(): array
    {
        $m = new Sector();
        return array_map(function($s){
            return [
                'id' => (int) $s->idsector,
                'slug' => (string) $s->slug,
                'nombre' => (string) $s->nombre,
                'orden' => (int) $s->orden,
                'is_active' => (bool) $s->is_active,
            ];
        }, $m->all([], ['orden' => 'ASC']));
    }

    public static function sources(): array
    {
        $m = new Fuente();
        return array_map(function($s){
            return [
                'id' => (int) $s->idfuente,
                'slug' => (string) $s->slug,
                'nombre' => (string) $s->nombre,
                'canal' => (string) $s->canal,
                'orden' => (int) $s->orden,
                'is_active' => (bool) $s->is_active,
            ];
        }, $m->all([], ['orden' => 'ASC']));
    }
}
