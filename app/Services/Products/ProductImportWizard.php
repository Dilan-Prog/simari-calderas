<?php

namespace App\Services\Products;

use App\Imports\Concerns\ProductImportRules;
use App\Imports\ProductsImport;
use App\Imports\ProductsUpdateImport;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Products;
use App\Support\ProductImportHeaders;
use App\Support\ActivityContext;
use App\Traits\NormalizesProductFields;
use App\Traits\ResolvesAdditionalCategories;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

/**
 * Asistente de importación de 4 pasos de la vista SAP de Productos
 * (Archivo → Mapear columnas → Validar → Confirmar).
 *
 * El archivo y su estado viven en storage/app/tmp/imports/{uuid}/ mientras
 * dura el asistente (state.json). Valida con las MISMAS reglas que la
 * importación clásica (ProductImportRules) y guarda reutilizando
 * ProductsImport / ProductsUpdateImport fila por fila, en lotes de 200.
 */
class ProductImportWizard
{
    use NormalizesProductFields;
    use ResolvesAdditionalCategories;
    use ProductImportRules;

    public const CHUNK = 200;
    public const MODES = ['create', 'update', 'upsert'];
    public const DIR = 'tmp/imports';

    /**
     * Campos del sistema que se pueden mapear. key = clave de la plantilla
     * (la misma que produce WithHeadingRow con el encabezado de la plantilla).
     * Orden y nombres del diseño ProductosImportar (dic 2026): «SKU interno», «SKU de proveedor»,
     * «Descripción» (el nombre del producto), …, «Descripción corta», «Descripción larga».
     * Los encabezados viejos («Nombre», «SKU», «SKU Proveedor», «Descripción» = larga) siguen como alias:
     * ver autoMap() y App\Support\ProductImportHeaders.
     */
    public const FIELDS = [
        'sku' => ['label' => 'SKU interno', 'aliases' => ['codigo', 'clave', 'sku']],
        'sku_proveedor' => ['label' => 'SKU de proveedor', 'aliases' => ['sku_del_proveedor', 'sku_proveedor', 'sku_proveedor_no_se_importa']],
        'nombre' => ['label' => 'Descripción', 'aliases' => ['nombre', 'producto', 'nombre_del_producto', 'name']],
        'modelo' => ['label' => 'Modelo', 'aliases' => ['model']],
        'categoria_principal' => ['label' => 'Categoría Principal', 'aliases' => ['categoria']],
        'subcategoria' => ['label' => 'Subcategoría', 'aliases' => []],
        'categoria_hija' => ['label' => 'Categoría Hija', 'aliases' => []],
        'marca' => ['label' => 'Marca', 'aliases' => ['brand']],
        'proveedor' => ['label' => 'Proveedor principal', 'aliases' => ['proveedor', 'proveedor_principal', 'supplier', 'main_supplier']],
        'tipo_material' => ['label' => 'Tipo de material', 'aliases' => ['tipo_de_material', 'tipo']],
        'descripcion_corta' => ['label' => 'Descripción corta', 'aliases' => ['desc_corta']],
        'descripcion' => ['label' => 'Descripción larga', 'aliases' => ['descripcion_completa', 'desc_larga']],
        'precio' => ['label' => 'Precio', 'aliases' => ['precio_de_venta', 'price']],
        'precio_comparativo' => ['label' => 'Precio comparativo', 'aliases' => ['precio_de_comparacion', 'precio_anterior']],
        'costo' => ['label' => 'Costo', 'aliases' => ['costo_del_articulo', 'cost']],
        'stock' => ['label' => 'Existencia (Stock)', 'aliases' => ['existencia', 'inventario']],
        'unidad_stock' => ['label' => 'Unidad de stock', 'aliases' => ['unidad', 'unidad_de_medida']],
        'moneda' => ['label' => 'Moneda', 'aliases' => ['currency']],
        'disponibilidad' => ['label' => 'Disponibilidad', 'aliases' => []],
        'activo' => ['label' => 'Activo', 'aliases' => []],
        'destacado' => ['label' => 'Destacado', 'aliases' => []],
        'nuevo' => ['label' => 'Nuevo', 'aliases' => []],
        'recomendado' => ['label' => 'Recomendado', 'aliases' => []],
        'publicar_web' => ['label' => 'Publicar web', 'aliases' => ['publicar_en_sitio_web']],
        'imagen_url' => ['label' => 'Imagen URL', 'aliases' => ['imagen', 'url_imagen']],
        'costo_envio' => ['label' => 'Costo de envío', 'aliases' => ['costo_de_envio']],
        'envio_gratis_desde' => ['label' => 'Envío gratis desde', 'aliases' => []],
        'punto_reorden' => ['label' => 'Punto de reorden', 'aliases' => ['punto_de_reorden']],
        'mostrar_merchant_center' => ['label' => 'Google Merchant Center', 'aliases' => ['merchant', 'merchant_center']],
        'categorias_adicionales' => ['label' => 'Categorías adicionales', 'aliases' => []],
        'garantia' => ['label' => 'Garantía', 'aliases' => ['warranty']],
        'meta_titulo' => ['label' => 'Meta título', 'aliases' => ['seo_title', 'meta_title']],
        'meta_descripcion' => ['label' => 'Meta descripción', 'aliases' => ['seo_description', 'meta_description']],
        'slug' => ['label' => 'Slug', 'aliases' => ['url_amigable']],
        'tiempo_entrega' => ['label' => 'Tiempo de entrega', 'aliases' => ['tiempo_de_entrega', 'lead_time']],
        'precio_incluye_iva' => ['label' => 'Precio incluye IVA', 'aliases' => ['incluye_iva']],
        'acepta_msi' => ['label' => 'Acepta MSI', 'aliases' => ['msi', 'meses_sin_intereses']],
        'peso' => ['label' => 'Peso (kg)', 'aliases' => ['peso_kg', 'weight']],
        'alto' => ['label' => 'Alto (cm)', 'aliases' => ['alto_cm', 'height']],
        'ancho' => ['label' => 'Ancho (cm)', 'aliases' => ['ancho_cm', 'width']],
        'largo' => ['label' => 'Largo (cm)', 'aliases' => ['largo_cm', 'length']],
        'etiquetas' => ['label' => 'Etiquetas', 'aliases' => ['tags']],
        'imagen_alt' => ['label' => 'Texto alternativo de imagen', 'aliases' => ['alt_de_imagen', 'imagen_alt']],
        'palabras_clave' => ['label' => 'Palabras clave SEO', 'aliases' => ['seo_keywords', 'keywords']],
        'og_titulo' => ['label' => 'OG Título', 'aliases' => ['og_title']],
        'og_descripcion' => ['label' => 'OG Descripción', 'aliases' => ['og_description']],
        'og_imagen' => ['label' => 'OG Imagen URL', 'aliases' => ['og_image', 'og_imagen']],
        'og_imagen_alt' => ['label' => 'OG Imagen alt', 'aliases' => ['og_image_alt']],
        'url_canonica' => ['label' => 'URL canónica', 'aliases' => ['canonical_url', 'url_canonica']],
    ];

    /** Campos obligatorios por modo (para el paso 2). */
    public const REQUIRED = [
        'create' => ['nombre', 'sku', 'categoria_principal', 'marca', 'precio'],
        'update' => ['sku'],
        'upsert' => ['sku'],
    ];

    /** @var array<int,array<string,int>> */
    private array $categoriesByParentId = [];

    /** @var array<string,int> */
    private array $brandsByName = [];

    private int $currentRowNumber = 0;

    public function __construct()
    {
        foreach (Category::select('id', 'name', 'parent_id')->get() as $cat) {
            $this->categoriesByParentId[$cat->parent_id ?? 0][strtolower(trim($cat->name))] = $cat->id;
        }
        $this->brandsByName = Brand::pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [strtolower(trim($name)) => $id])
            ->toArray();
    }

    /** Lo pide ResolvesAdditionalCategories (número de fila del archivo). */
    public function getRowNumber(): int
    {
        return $this->currentRowNumber;
    }

    // ── Estado en disco ─────────────────────────────────────────────

    public static function path(string $uuid, string $file = ''): string
    {
        return self::DIR . '/' . $uuid . ($file !== '' ? '/' . $file : '');
    }

    public static function validUuid(string $uuid): bool
    {
        return (bool) preg_match('/^[0-9a-f\-]{36}$/', $uuid);
    }

    public static function loadState(string $uuid): ?array
    {
        if (!self::validUuid($uuid) || !Storage::disk('local')->exists(self::path($uuid, 'state.json'))) {
            return null;
        }

        return json_decode(Storage::disk('local')->get(self::path($uuid, 'state.json')), true) ?: null;
    }

    public static function saveState(string $uuid, array $state): void
    {
        Storage::disk('local')->put(self::path($uuid, 'state.json'), json_encode($state, JSON_UNESCAPED_UNICODE));
    }

    public static function discard(string $uuid): void
    {
        if (self::validUuid($uuid)) {
            Storage::disk('local')->deleteDirectory(self::path($uuid));
        }
    }

    /** Borra asistentes abandonados (más de 24 h). */
    public static function purgeOld(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->directories(self::DIR) as $dir) {
            $state = $disk->path($dir . '/state.json');
            $mtime = is_file($state) ? filemtime($state) : @filemtime($disk->path($dir));
            if ($mtime && $mtime < now()->subDay()->getTimestamp()) {
                $disk->deleteDirectory($dir);
            }
        }
    }

    // ── Paso 1: archivo ─────────────────────────────────────────────

    /**
     * Guarda y lee el archivo. Devuelve [uuid, state] o lanza
     * \RuntimeException con un mensaje para el usuario.
     */
    public function start(UploadedFile $file, string $mode, int $userId): array
    {
        self::purgeOld();

        $uuid = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $stored = $file->storeAs(self::path($uuid), 'archivo.' . $ext, 'local');
        $fullPath = Storage::disk('local')->path($stored);

        try {
            [$headers, $rows, $sheet] = $this->readSheet($fullPath, $ext);
        } catch (\RuntimeException $e) {
            self::discard($uuid);
            throw $e;
        } catch (\Throwable $e) {
            self::discard($uuid);
            throw new \RuntimeException('No se pudo leer el archivo. Revisa que sea un Excel o CSV válido.');
        }

        if (count($headers) === 0) {
            self::discard($uuid);
            throw new \RuntimeException('El archivo no tiene encabezados en la primera fila.');
        }
        if (count($rows) === 0) {
            self::discard($uuid);
            throw new \RuntimeException('El archivo no tiene filas de productos debajo de los encabezados.');
        }

        $state = [
            'uuid' => $uuid,
            'user_id' => $userId,
            'mode' => in_array($mode, self::MODES, true) ? $mode : 'upsert',
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'sheet' => $sheet,
            'headers' => $headers,
            'rows' => $rows,
            'mapping' => $this->autoMap($headers, $rows),
            'edits' => [],
            'results' => ['created' => [], 'updated' => [], 'skipped' => [], 'image_failures' => [], 'warnings' => []],
            'processed' => 0,
            'created_at' => now()->toIso8601String(),
        ];
        self::saveState($uuid, $state);

        return [$uuid, $state];
    }

    /**
     * @return array{0: array<int,string>, 1: array<int,array{row:int, cells:array<int,mixed>}>, 2: string}
     */
    private function readSheet(string $path, string $ext): array
    {
        if ($ext === 'csv') {
            $reader = new Csv();
            $reader->setInputEncoding(Csv::GUESS_ENCODING);
            $reader->setDelimiter($this->guessCsvDelimiter($path));
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $sheetName = 'CSV';
        } else {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getSheetByName('Productos');
            if (!$sheet) {
                throw new \RuntimeException('El archivo no tiene una hoja llamada «Productos». No cambies el nombre de la hoja de la plantilla.');
            }
            $sheetName = 'Productos';
        }

        $data = $sheet->toArray(null, true, false, false);
        $headerRow = array_shift($data) ?? [];
        $headers = [];
        foreach ($headerRow as $i => $h) {
            $h = trim((string) $h);
            if ($h !== '') {
                $headers[$i] = $h;
            }
        }

        $rows = [];
        foreach ($data as $offset => $cells) {
            $clean = [];
            $nonEmpty = false;
            foreach ($headers as $i => $_) {
                $value = $cells[$i] ?? null;
                if (is_string($value)) {
                    $value = trim($value);
                    if ($value === '') {
                        $value = null;
                    }
                }
                if ($value !== null) {
                    $nonEmpty = true;
                }
                $clean[$i] = $value;
            }
            if ($nonEmpty) {
                $rows[] = ['row' => $offset + 2, 'cells' => $clean];
            }
        }

        return [$headers, $rows, $sheetName];
    }

    private function guessCsvDelimiter(string $path): string
    {
        $line = (string) fgets(fopen($path, 'r'));

        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }

    // ── Paso 2: mapeo ───────────────────────────────────────────────

    public static function headerKey(string $header): string
    {
        return Str::slug($header, '_');
    }

    /**
     * Detección automática: exacta (mismo nombre sin acentos ni mayúsculas, o
     * un alias conocido) o parecida (texto similar). Cada campo se asigna a
     * una sola columna.
     *
     * @return array<int,array{field:?string,status:string}>  índice de columna => mapeo
     */
    public function autoMap(array $headers, array $rows = []): array
    {
        $mapping = [];
        $used = [];
        // Archivo viejo (trae «Nombre»): ahí «Descripción» es la descripción larga, no el nombre.
        $legacy = ProductImportHeaders::isLegacy(array_map(fn ($h) => self::headerKey((string) $h), $headers));
        // Primero las exactas, para que una parecida no "robe" el campo.
        foreach ($headers as $i => $header) {
            $key = self::headerKey($header);
            if ($key === 'descripcion') {
                $field = $legacy ? 'descripcion' : 'nombre';
                if (!isset($used[$field])) {
                    $mapping[$i] = ['field' => $field, 'status' => 'exact'];
                    $used[$field] = true;
                }
                continue;
            }
            foreach (self::FIELDS as $field => $def) {
                if (isset($used[$field])) {
                    continue;
                }
                if ($key === $field || in_array($key, $def['aliases'], true) || $key === self::headerKey($def['label'])) {
                    $mapping[$i] = ['field' => $field, 'status' => 'exact'];
                    $used[$field] = true;
                    break;
                }
            }
        }
        foreach ($headers as $i => $header) {
            if (isset($mapping[$i])) {
                continue;
            }
            $key = self::headerKey($header);
            $best = null;
            $bestScore = 0;
            foreach (self::FIELDS as $field => $def) {
                if (isset($used[$field])) {
                    continue;
                }
                foreach (array_merge([$field], $def['aliases']) as $candidate) {
                    similar_text($key, $candidate, $pct);
                    $score = $pct;
                    if (strlen($key) >= 4 && (str_contains($candidate, $key) || str_contains($key, $candidate))) {
                        $score = max($score, 85);
                    }
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $best = $field;
                    }
                }
            }
            if ($best && $bestScore >= 75) {
                $mapping[$i] = ['field' => $best, 'status' => 'similar'];
                $used[$best] = true;
            } else {
                $mapping[$i] = ['field' => null, 'status' => 'none'];
            }
        }
        ksort($mapping);

        return $mapping;
    }

    /**
     * Revisa el mapeo elegido: campos repetidos y obligatorios que faltan.
     *
     * @return array{duplicates: string[], missing: string[]}
     */
    public static function checkMapping(array $mapping, string $mode): array
    {
        $count = [];
        foreach ($mapping as $m) {
            if (!empty($m['field'])) {
                $count[$m['field']] = ($count[$m['field']] ?? 0) + 1;
            }
        }
        $duplicates = array_keys(array_filter($count, fn ($n) => $n > 1));
        $missing = array_values(array_diff(self::REQUIRED[$mode] ?? ['sku'], array_keys($count)));

        return ['duplicates' => $duplicates, 'missing' => $missing];
    }

    // ── Paso 3: validar ─────────────────────────────────────────────

    /**
     * Fila del archivo convertida a [campo => valor], con las correcciones en
     * línea aplicadas encima.
     */
    public static function rowValues(array $state, array $row): array
    {
        $values = [];
        foreach ($state['mapping'] as $i => $m) {
            if (!empty($m['field'])) {
                $values[$m['field']] = $row['cells'][$i] ?? null;
            }
        }
        foreach (($state['edits'][$row['row']] ?? []) as $field => $value) {
            if (array_key_exists($field, self::FIELDS)) {
                $values[$field] = ($value === '' ? null : $value);
            }
        }

        return $values;
    }

    /**
     * Valida todas las filas. Devuelve filas con estatus/acción/errores/avisos y
     * los conteos. No guarda nada.
     */
    public function validateAll(array $state): array
    {
        $mode = $state['mode'];
        $existing = Products::pluck('id', 'sku')
            ->mapWithKeys(fn ($id, $sku) => [strtolower(trim((string) $sku)) => $id])
            ->toArray();

        $skuCount = [];
        foreach ($state['rows'] as $row) {
            $sku = strtolower(trim((string) (self::rowValues($state, $row)['sku'] ?? '')));
            if ($sku !== '') {
                $skuCount[$sku] = ($skuCount[$sku] ?? 0) + 1;
            }
        }

        $out = [];
        $counts = ['total' => 0, 'ready' => 0, 'warning' => 0, 'error' => 0, 'create' => 0, 'update' => 0, 'skip' => 0];
        foreach ($state['rows'] as $row) {
            $result = $this->validateRow($state, $row, $mode, $existing, $skuCount);
            $out[] = $result;
            $counts['total']++;
            $counts[$result['status']]++;
            $counts[$result['action']]++;
        }

        return ['rows' => $out, 'counts' => $counts];
    }

    /** @var array<string,bool>|null SKUs (en minúsculas) de productos en la papelera. */
    private ?array $trashedSkuCache = null;

    /** Un SKU en la papelera sigue reservado: ni se crea otro con él ni se actualiza el borrado. */
    private function trashedSkus(): array
    {
        if ($this->trashedSkuCache === null) {
            $this->trashedSkuCache = method_exists(Products::class, 'onlyTrashed')
                ? Products::onlyTrashed()->pluck('sku')->mapWithKeys(fn ($sku) => [strtolower(trim((string) $sku)) => true])->toArray()
                : [];
        }

        return $this->trashedSkuCache;
    }

    private function validateRow(array $state, array $row, string $mode, array $existing, array $skuCount): array
    {
        $this->currentRowNumber = (int) $row['row'];
        $values = self::rowValues($state, $row);
        $skuKey = strtolower(trim((string) ($values['sku'] ?? '')));
        $exists = $skuKey !== '' && isset($existing[$skuKey]);

        $action = match ($mode) {
            'create' => 'create',
            'update' => 'update',
            default => $exists ? 'update' : 'create',
        };

        $errors = [];
        $warnings = [];

        // Las celdas que vienen como número desde Excel se validan como texto,
        // igual que en la importación clásica.
        $data = array_map(fn ($v) => is_float($v) && floor($v) == $v && abs($v) < PHP_INT_MAX ? (int) $v : $v, $values);

        $validator = Validator::make(
            $data,
            $action === 'create' ? $this->createRowRules() : $this->updateRowRules(),
            $action === 'create' ? $this->createRowMessages() : $this->updateRowMessages()
        );
        foreach ($validator->errors()->messages() as $field => $messages) {
            $errors[$field] = $messages[0];
        }
        foreach ($this->categoryChainRowErrors($data, $action === 'update') as $field => $message) {
            $errors[$field] ??= $message;
        }

        if ($skuKey !== '') {
            if (isset($this->trashedSkus()[$skuKey])) {
                $errors['sku'] ??= 'Ese SKU está en la papelera: restáuralo o elimínalo definitivamente.';
            }
            if (($skuCount[$skuKey] ?? 0) > 1) {
                $errors['sku'] ??= 'Este SKU se repite en el archivo; deja una sola fila por SKU.';
            }
            if ($mode === 'create' && $exists) {
                $errors['sku'] ??= 'El SKU ya existe en el sistema. Para cambiarlo usa «Actualizar existentes» o «Crear y actualizar».';
            }
            if ($mode === 'update' && !$exists) {
                $errors['sku'] ??= 'El SKU no existe en el sistema; en este modo solo se actualizan productos que ya existen.';
            }
        }

        // Avisos (la fila se importa igual).
        $price = $this->sanitizePrice($values['precio'] ?? null);
        $cost = $this->sanitizePrice($values['costo'] ?? null);
        $compare = $this->sanitizePrice($values['precio_comparativo'] ?? null);
        if ($price !== null && $cost !== null && $cost > $price) {
            $warnings['costo'] = 'El costo es mayor que el precio de venta.';
        }
        if ($price !== null && $compare !== null && $compare > 0 && $compare < $price) {
            $warnings['precio_comparativo'] = 'El precio comparativo es menor que el precio de venta.';
        }
        $stock = $values['stock'] ?? null;
        $availability = $this->present(is_scalar($values['disponibilidad'] ?? null) ? (string) $values['disponibilidad'] : null)
            ? $this->normalizeProductAvailability($values['disponibilidad'])
            : ($action === 'create' ? 'available' : null);
        if ($stock !== null && (string) $stock !== '' && (int) $stock === 0 && $availability === 'available') {
            $warnings['stock'] = 'Existencia en 0 con disponibilidad «Disponible».';
        }
        if (array_key_exists('categorias_adicionales', $values) && $this->present(is_scalar($values['categorias_adicionales']) ? (string) $values['categorias_adicionales'] : null)) {
            $before = count($this->additionalCategoryWarnings);
            $this->resolveAdditionalCategories($values['categorias_adicionales'], (string) ($values['sku'] ?? ''));
            $unknown = array_slice($this->additionalCategoryWarnings, $before);
            if ($unknown) {
                $warnings['categorias_adicionales'] = 'No existe: ' . implode(', ', array_column($unknown, 'value')) . '. Se importa sin esas categorías.';
            }
        }
        // Proveedor principal y SKU de proveedor (18 dic 2026): se guardan en suppliers_products como principal.
        $supName = trim((string) (is_scalar($values['proveedor'] ?? null) ? $values['proveedor'] : ''));
        $supSku = trim((string) (is_scalar($values['sku_proveedor'] ?? null) ? $values['sku_proveedor'] : ''));
        if ($supName !== '' && $this->supplierId($supName) === null) {
            $warnings['proveedor'] = "No existe el proveedor «{$supName}»: dalo de alta en Proveedores. La fila se importa sin cambiar proveedor.";
        } elseif ($supName === '' && $supSku !== '' && $action === 'create') {
            $warnings['sku_proveedor'] = 'Sin «Proveedor principal» el SKU de proveedor se guarda en el producto, sin ligarlo a un proveedor.';
        }
        foreach (\App\Services\Products\ProductExportColumns::SIMPLE as $f => [$col, $kind]) {
            $v = is_scalar($values[$f] ?? null) ? trim((string) $values[$f]) : '';
            if ($v === '') {
                continue;
            }
            if ($kind === 'bool' && self::yesNo($v) === null) {
                $errors[$f] ??= 'Escribe Si o No.';
            } elseif ($kind === 'num' && (!is_numeric(str_replace(',', '', $v)) || (float) str_replace(',', '', $v) < 0)) {
                $errors[$f] ??= 'Debe ser un número mayor o igual a 0.';
            }
        }
        $slugIn = Str::slug(is_scalar($values['slug'] ?? null) ? (string) $values['slug'] : '');
        if ($slugIn !== '' && Products::withTrashed()->where('slug', $slugIn)->whereRaw('LOWER(sku) <> ?', [$skuKey])->exists()) {
            $warnings['slug'] = "El slug «{$slugIn}» ya lo usa otro producto: se conserva el actual.";
        }
        foreach (['meta_titulo' => 255, 'meta_descripcion' => 500, 'garantia' => 1000] as $f => $max) {
            if (is_scalar($values[$f] ?? null) && mb_strlen((string) $values[$f]) > $max) {
                $errors[$f] ??= "Máximo {$max} caracteres.";
            }
        }
        if ($this->present(is_scalar($values['imagen_url'] ?? null) ? (string) $values['imagen_url'] : null) && !isset($errors['imagen_url'])) {
            $warnings['imagen_url'] = 'La imagen se descarga al final; si la URL no responde, el producto se importa sin ella.';
        }

        $status = $errors ? 'error' : ($warnings ? 'warning' : 'ready');

        return [
            'row' => (int) $row['row'],
            'status' => $status,
            'action' => $errors ? 'skip' : $action,
            'values' => [
                'sku' => $values['sku'] ?? null,
                'nombre' => $values['nombre'] ?? null,
                'categoria' => $values['categoria_principal'] ?? null,
                'marca' => $values['marca'] ?? null,
                'tipo_material' => $values['tipo_material'] ?? null,
                'precio' => $values['precio'] ?? null,
                'stock' => $values['stock'] ?? null,
            ],
            'all' => $values,
            'errors' => $errors,
            'warnings' => $warnings,
            'edited' => !empty($state['edits'][$row['row']]),
        ];
    }

    // ── Paso 4: importar ────────────────────────────────────────────

    /**
     * Procesa el lote que empieza en $offset (en el orden de las filas del
     * archivo). Las filas con error se omiten. Cada lote va en su propia
     * transacción y deja la bitácora con origen «importacion».
     */
    /** Columnas que «Deshacer importación» nunca regresa (llaves y marcas de tiempo). */
    private const UNDO_IGNORE = ['id', 'created_at', 'updated_at', 'deleted_at', 'deleted_by'];

    /** Guarda en $state['undo'] los valores anteriores de las columnas que cambió la importación. */
    private function rememberUpdate(array &$state, int $id, array $priorAttrs): void
    {
        $after = Products::find($id);
        if (!$after) {
            return;
        }
        $old = [];
        foreach ($after->getAttributes() as $col => $value) {
            if (in_array($col, self::UNDO_IGNORE, true) || !array_key_exists($col, $priorAttrs)) {
                continue;
            }
            if ((string) $priorAttrs[$col] !== (string) $value) {
                $old[$col] = $priorAttrs[$col];
            }
        }
        // Si el mismo producto ya estaba (no debería: SKU repetido es error), se conserva el primer «antes».
        $prev = $state['undo']['updated'][$id]['old'] ?? [];
        $state['undo']['updated'][$id] = [
            'old' => $prev + $old,
            'after' => (string) $after->updated_at,
        ];
    }

    /**
     * Registra (o actualiza) la fila de import_batches de esta importación real,
     * para «Deshacer importación». Sin la tabla no hace nada.
     */
    public static function persistBatch(array $state): void
    {
        if (!Schema::hasTable('import_batches')) {
            return;
        }
        $created = $state['undo']['created'] ?? [];
        $updated = $state['undo']['updated'] ?? [];
        \App\Models\ImportBatch::updateOrCreate(['id' => $state['uuid']], [
            'user_id' => $state['user_id'] ?? null,
            'mode' => $state['mode'],
            'file_name' => $state['original_name'] ?? null,
            'created_ids' => $created ?: null,
            'updated_snapshot' => $updated ?: null,
            'rows_created' => count($created),
            'rows_updated' => count($updated),
            'created_at' => $state['run_started_at'] ?? now(),
        ]);
    }

    /** Campos que no pasan por ProductsImport / ProductsUpdateImport: el asistente los guarda después. */
    private const EXTRA_FIELDS = ['proveedor', 'sku_proveedor', 'garantia', 'meta_titulo', 'meta_descripcion', 'slug',
        'tiempo_entrega', 'precio_incluye_iva', 'acepta_msi', 'peso', 'alto', 'ancho', 'largo', 'etiquetas', 'imagen_alt',
        'palabras_clave', 'og_titulo', 'og_descripcion', 'og_imagen', 'og_imagen_alt', 'url_canonica'];

    /** Sí/No de la plantilla (también 1/0, true/false, x). null = no se entiende. */
    private static function yesNo(string $v): ?bool
    {
        $k = mb_strtolower(trim(\Illuminate\Support\Str::ascii($v)));

        return match (true) {
            in_array($k, ['si', 's', '1', 'true', 'x', 'yes', 'y'], true) => true,
            in_array($k, ['no', 'n', '0', 'false'], true) => false,
            default => null,
        };
    }

    /** @var array<string,int|null> */
    private array $supplierIds = [];

    private function supplierId(string $name): ?int
    {
        $k = mb_strtolower(trim($name));
        if (!array_key_exists($k, $this->supplierIds)) {
            $this->supplierIds[$k] = Schema::hasTable('suppliers')
                ? (DB::table('suppliers')->whereRaw('LOWER(TRIM(company_name)) = ?', [$k])->value('id') ?: null)
                : null;
        }

        return $this->supplierIds[$k];
    }

    /**
     * Garantía, Meta título / descripción y el proveedor principal (con su SKU). Celda vacía = no se toca.
     * Proveedor: queda como principal (los demás dejan de serlo); sin proveedor, el SKU va al principal actual.
     */
    private function applyExtras(Products $product, array $extras): void
    {
        $txt = fn ($k) => is_scalar($extras[$k] ?? null) ? trim((string) $extras[$k]) : '';
        $dirty = false;
        foreach (['garantia' => 'warranty_text', 'meta_titulo' => 'seo_title', 'meta_descripcion' => 'seo_description'] as $f => $col) {
            if ($txt($f) !== '' && Schema::hasColumn('products', $col)) {
                $product->{$col} = $txt($f);
                $dirty = true;
            }
        }
        foreach (\App\Services\Products\ProductExportColumns::SIMPLE as $f => [$col, $kind]) {
            $v = $txt($f);
            if ($v === '' || !Schema::hasColumn('products', $col)) {
                continue;
            }
            $val = match ($kind) {
                'bool' => self::yesNo($v),
                'num' => is_numeric(str_replace(',', '', $v)) ? (float) str_replace(',', '', $v) : null,
                'tags' => array_values(array_filter(array_map('trim', preg_split('/[,;]/', $v)), fn ($t) => $t !== '')),
                default => mb_substr($v, 0, $col === 'og_description' ? 2000 : 255),
            };
            if ($val !== null) {
                $product->{$col} = $val;
                $dirty = true;
            }
        }
        $slug = Str::slug($txt('slug'));
        if ($slug !== '' && $slug !== $product->slug && !Products::withTrashed()->where('slug', $slug)->where('id', '<>', $product->id)->exists()) {
            $product->slug = $slug;
            $dirty = true;
        }
        if ($dirty) {
            $product->save();
        }
        if (!Schema::hasTable('suppliers_products')) {
            return;
        }
        $sku = $txt('sku_proveedor');
        $supId = $txt('proveedor') !== '' ? $this->supplierId($txt('proveedor')) : null;
        if ($supId) {
            DB::table('suppliers_products')->where('product_id', $product->id)->where('supplier_id', '<>', $supId)->update(['is_primary' => false]);
            $row = DB::table('suppliers_products')->where('product_id', $product->id)->where('supplier_id', $supId)->first();
            $vals = ['is_primary' => true, 'updated_at' => now()] + ($sku !== '' ? ['sku' => $sku] : []);
            if ($row) {
                DB::table('suppliers_products')->where('id', $row->id)->update($vals);
            } else {
                DB::table('suppliers_products')->insert($vals + ['supplier_id' => $supId, 'product_id' => $product->id, 'created_at' => now()]);
            }
        } elseif ($sku !== '' && $txt('proveedor') === '') {
            $primary = DB::table('suppliers_products')->where('product_id', $product->id)->orderByDesc('is_primary')->orderBy('id')->first();
            if ($primary) {
                DB::table('suppliers_products')->where('id', $primary->id)->update(['sku' => $sku, 'updated_at' => now()]);
            } elseif (Schema::hasColumn('products', 'supplier_sku')) {
                // Sin proveedor ligado: se guarda en el campo del producto para no perder el SKU.
                $product->forceFill(['supplier_sku' => $sku])->save();
            }
        }
    }

    public function runChunk(array &$state, int $offset): array
    {
        $rows = array_slice($state['rows'], $offset, self::CHUNK);
        $existing = Products::pluck('id', 'sku')
            ->mapWithKeys(fn ($id, $sku) => [strtolower(trim((string) $sku)) => $id])
            ->toArray();
        $skuCount = [];
        foreach ($state['rows'] as $row) {
            $sku = strtolower(trim((string) (self::rowValues($state, $row)['sku'] ?? '')));
            if ($sku !== '') {
                $skuCount[$sku] = ($skuCount[$sku] ?? 0) + 1;
            }
        }

        $work = function () use (&$state, $rows, $existing, $skuCount) {
            $creator = new ProductsImport();
            $updater = new ProductsUpdateImport();
            $createdSkus = [];
            $updatedSkus = [];

            DB::transaction(function () use (&$state, $rows, $existing, $skuCount, $creator, $updater, &$createdSkus, &$updatedSkus) {
                foreach ($rows as $row) {
                    $check = $this->validateRow($state, $row, $state['mode'], $existing, $skuCount);
                    if ($check['status'] === 'error') {
                        $state['results']['skipped'][] = [
                            'row' => $check['row'],
                            'sku' => $check['values']['sku'],
                            'reason' => implode(' ', array_values($check['errors'])),
                        ];
                        continue;
                    }

                    $data = array_map(fn ($v) => is_float($v) && floor($v) == $v && abs($v) < PHP_INT_MAX ? (int) $v : $v, $check['all']);
                    $extras = array_intersect_key($data, array_flip(self::EXTRA_FIELDS));
                    $data = array_diff_key($data, $extras);
                    if ($check['action'] === 'create') {
                        $creator->rememberRowNumber($check['row']);
                        $product = $creator->model($data);
                        if ($product instanceof Products) {
                            $product->save();
                            $createdSkus[] = $product->sku;
                            // «Deshacer importación»: se recuerda el id y su updated_at de recién creado.
                            $this->applyExtras($product, $extras);
                            $state['undo']['created'][$product->id] = (string) $product->fresh()?->updated_at;
                        } else {
                            $state['results']['skipped'][] = ['row' => $check['row'], 'sku' => $check['values']['sku'], 'reason' => 'El SKU ya existe o la fila no se pudo crear.'];
                        }
                    } else {
                        $before = $updater->updatedCount;
                        $prior = Products::where('sku', $data['sku'])->first();
                        $priorAttrs = $prior ? $prior->getAttributes() : null;
                        $updater->rememberRowNumber($check['row']);
                        $updater->model($data);
                        if ($updater->updatedCount > $before) {
                            $updatedSkus[] = (string) $data['sku'];
                            if ($fresh = Products::where('sku', $data['sku'])->first()) {
                                $this->applyExtras($fresh, $extras);
                            }
                            if ($prior) {
                                $this->rememberUpdate($state, $prior->id, $priorAttrs);
                            }
                        } else {
                            $state['results']['skipped'][] = ['row' => $check['row'], 'sku' => $check['values']['sku'], 'reason' => 'El SKU no existe en el sistema.'];
                        }
                    }
                }
            });

            // Fuera de la transacción: categorías adicionales e imágenes por URL.
            $creator->finish();
            $updater->finish();

            foreach (Products::whereIn('sku', $createdSkus)->get(['id', 'sku', 'name']) as $p) {
                $state['results']['created'][] = ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name];
            }
            foreach (Products::whereIn('sku', $updatedSkus)->get(['id', 'sku', 'name']) as $p) {
                $state['results']['updated'][] = ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name];
            }
            $state['results']['image_failures'] = array_merge($state['results']['image_failures'], $creator->imageDownloadFailures, $updater->imageDownloadFailures);
            $state['results']['warnings'] = array_merge($state['results']['warnings'], $creator->additionalCategoryWarnings, $updater->additionalCategoryWarnings);
        };

        if (class_exists(ActivityContext::class)) {
            ActivityContext::run('importacion', $work, $state['uuid']);
        } else {
            $work();
        }

        $state['processed'] = min(count($state['rows']), $offset + count($rows));

        return [
            'processed' => $state['processed'],
            'total' => count($state['rows']),
            'done' => $state['processed'] >= count($state['rows']),
            'next_offset' => $state['processed'],
            'created' => count($state['results']['created']),
            'updated' => count($state['results']['updated']),
            'skipped' => count($state['results']['skipped']),
        ];
    }
}
