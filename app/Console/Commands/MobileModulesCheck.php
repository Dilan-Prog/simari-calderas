<?php

namespace App\Console\Commands;

use App\Services\Mobile\ModuleCatalog;
use App\Services\Mobile\ModuleCatalogValidator;
use Illuminate\Console\Command;
use Throwable;

/**
 * Revisa los módulos de solo consulta de la app móvil (config/mobile_modules/)
 * contra la base actual: valida la configuración y consulta la lista y el
 * detalle del primer registro de cada módulo.
 */
class MobileModulesCheck extends Command
{
    protected $signature = 'mobile:modules-check {module? : Revisar solo este módulo} {--show : Imprimir el JSON del primer registro}';

    protected $description = 'Revisa los módulos de consulta de la app móvil contra la base de datos';

    public function handle(ModuleCatalog $catalog, ModuleCatalogValidator $validator): int
    {
        $only = $this->argument('module');
        $failed = false;

        $errors = $validator->validate();
        foreach ($errors as $key => $list) {
            if ($only && $key !== $only) {
                continue;
            }
            $failed = true;
            foreach ($list as $msg) {
                $this->error("[$key] $msg");
            }
        }

        $rows = [];
        foreach ($catalog->definitions() as $key => $def) {
            if ($only && $key !== $only) {
                continue;
            }
            try {
                $page = $catalog->paginate($def, null, 3);
                $first = $page->getCollection()->first();
                $detail = $first ? $catalog->detail($def, $catalog->findRecord($def, $first->getKey())) : null;
                if ($detail && $this->option('show')) {
                    $this->line(json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                }
                $rows[] = [$key, $catalog->label($key, $def), $page->total(), $detail ? count($detail['fields']) : '-', $detail['title'] ?? '-', 'OK'];
            } catch (Throwable $e) {
                $failed = true;
                $rows[] = [$key, $catalog->label($key, $def), '-', '-', '-', 'ERROR: ' . mb_substr($e->getMessage(), 0, 120)];
            }
        }

        $this->table(['Módulo', 'Nombre', 'Registros', 'Campos (1º)', 'Título (1º)', 'Estado'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
