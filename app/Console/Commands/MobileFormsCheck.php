<?php

namespace App\Console\Commands;

use App\Services\Mobile\Forms\FormDefinitionValidator;
use App\Services\Mobile\Forms\FormRegistry;
use Illuminate\Console\Command;

/**
 * Revisa las definiciones de escritura de la app móvil (config/mobile_forms/):
 * adaptador, modelo, tipos de campo, catálogos de relation, modos offline y
 * permisos de las acciones. Contrato: docs/api-movil-escrituras.md.
 */
class MobileFormsCheck extends Command
{
    protected $signature = 'mobile:forms-check {module? : Revisar solo este módulo}';

    protected $description = 'Valida las definiciones de formularios de la app móvil (config/mobile_forms)';

    public function handle(FormDefinitionValidator $validator, FormRegistry $registry): int
    {
        $only = $this->argument('module');
        $errors = $validator->validate();
        $failed = false;

        $rows = [];
        foreach ($registry->rawEntries() as ['key' => $key, 'group' => $group, 'def' => $def]) {
            if ($only && $key !== $only) {
                continue;
            }
            $ops = [];
            foreach (FormRegistry::OPERATIONS as $op) {
                if (! empty($def[$op]) && is_array($def[$op])) {
                    $ops[] = $op . ':' . ($def[$op]['offline'] ?? '?');
                }
            }
            $actions = array_keys((array) ($def['actions'] ?? []));
            $rows[] = [$group, $key, implode(' ', $ops) ?: '-', implode(', ', $actions) ?: '-', empty($errors[$key]) ? 'OK' : 'ERROR'];
        }

        foreach ($errors as $key => $list) {
            if ($only && $key !== $only) {
                continue;
            }
            $failed = true;
            foreach ($list as $msg) {
                $this->error("[$key] $msg");
            }
        }

        if ($rows) {
            $this->table(['Grupo', 'Módulo', 'Operaciones', 'Acciones', 'Estado'], $rows);
        } else {
            $this->warn($only ? "No hay definición para «{$only}»." : 'No hay módulos en config/mobile_forms.');
        }

        if ($failed) {
            $this->error('Hay definiciones con errores.');

            return self::FAILURE;
        }
        $this->info('Definiciones de config/mobile_forms correctas.');

        return self::SUCCESS;
    }
}
