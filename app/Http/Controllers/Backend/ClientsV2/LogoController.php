<?php

namespace App\Http\Controllers\Backend\ClientsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\ActivityContext;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Logo del cliente: se guarda al elegirlo, sin esperar al «Guardar» de la ficha. */
class LogoController extends Controller
{
    public function store(Request $request, Customer $customer): JsonResponse
    {
        abort_unless(Customer::supportsLogo(), 422, 'Falta aplicar la migración del logo (php artisan migrate).');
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
