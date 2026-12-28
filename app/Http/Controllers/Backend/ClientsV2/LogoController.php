<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\ActivityContext;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Logo del cliente: se guarda al elegirlo, sin esperar al «Guardar» de la ficha. Llega como `url` (lo que devuelve el
 * selector de imágenes compartido: Galería, archivo subido o dirección de internet) o como archivo en `logo`.
 */
class LogoController extends Controller
{
    public function store(Request $request, Customer $customer): JsonResponse
    {
        abort_unless(Customer::supportsLogo(), 422, 'Falta aplicar la migración del logo (php artisan migrate).');
        if ($request->filled('url')) {
            $this->save($customer, $this->chosenImage($request));

            return response()->json(['ok' => true, 'url' => $customer->logo_url, 'message' => 'Logo guardado']);
        }
        // Sin SVG: puede traer código y se sirve desde el mismo dominio.
        $request->validate(['logo' => 'required|file|mimes:jpg,jpeg,png,webp|max:4096'], [
            'logo.required' => 'Elige la imagen del logo.',
            'logo.mimes' => 'El logo debe ser una imagen JPG, PNG o WEBP.',
            'logo.max' => 'El logo no debe pesar más de 4 MB.',
            'logo.uploaded' => 'No se pudo subir la imagen. Revisa que pese menos de 4 MB.',
        ]);

        $file = $request->file('logo');
        $name = Str::random(40) . '.' . $file->extension();
        $file->move(UploadPath::base() . '/' . Customer::LOGO_DIR, $name);
        $this->save($customer, Customer::LOGO_DIR . '/' . $name);

        return response()->json(['ok' => true, 'url' => $customer->logo_url, 'message' => 'Logo guardado']);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        if (Customer::supportsLogo()) {
            $this->save($customer, null);
        }

        return response()->json(['ok' => true, 'url' => null, 'message' => 'Logo quitado']);
    }

    /** Lo guardado en el sitio se anota como ruta relativa; una imagen externa del catálogo conserva su dirección. */
    private function chosenImage(Request $request): string
    {
        $url = trim((string) $request->validate(['url' => 'required|string|url|max:255'], [
            'url.url' => 'La dirección de la imagen no es válida.',
            'url.max' => 'La dirección de la imagen es demasiado larga.',
        ])['url']);
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));

        if (strcasecmp((string) parse_url($url, PHP_URL_HOST), $request->getHost()) === 0) {
            $rel = preg_replace('#^.*?/media/#', '', $path, 1, $n);
            $ok = $n === 1 && ! str_contains($rel, '..') && preg_match('/\.(jpe?g|png|webp|svg|gif|bmp)$/i', $rel)
                // El logo de otro cliente no se comparte: se borraría junto con ese cliente.
                && ! str_starts_with($rel, Customer::LOGO_DIR . '/') && is_file(UploadPath::full($rel));
            throw_unless($ok, ValidationException::withMessages(['url' => 'Esa imagen ya no está en la Galería. Elige otra.']));

            return $rel;
        }
        throw_unless(preg_match('#^https?://#i', $url), ValidationException::withMessages(['url' => 'La dirección de la imagen no es válida.']));

        return $url;
    }

    private function save(Customer $customer, ?string $path): void
    {
        $old = $customer->getRawOriginal('logo_url');
        $customer->logo_url = $path;
        // No cambia updated_at: la ficha abierta lo usa para saber si otra persona guardó en medio.
        $customer->timestamps = false;
        ActivityContext::run('ficha', fn () => $customer->save());
        Customer::deleteLogoFile($old);
    }
}
