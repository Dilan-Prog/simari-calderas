<?php

namespace App\Services;

use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * PDF de una cotización para mandarla al cliente (correo de la bandeja, WhatsApp QR): la misma salida
 * que el portal (vista admin.quotes.pdf) y nunca con las notas internas.
 */
class QuotePdfService
{
    /** Cotizaciones de un cliente con esos ids (solo las que sí son suyas). */
    public function forCustomer(?int $customerId, array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $customerId || ! $ids) {
            return collect();
        }

        return Quote::where('customer_id', $customerId)->whereIn('id', $ids)->get();
    }

    /**
     * Lista corta para elegir qué cotización mandar: primero las ligadas a un negocio, luego las más
     * recientes.
     *
     * @return array<int,array{id:int,number:string,file_name:string,deal_label:?string,status:string,status_label:string,total_label:string}>
     */
    public function customerMenu(?int $customerId, int $limit = 20): array
    {
        if (! $customerId) {
            return [];
        }

        return Quote::where('customer_id', $customerId)
            ->with(['deals' => fn ($q) => $q->select('deals.id', 'deals.folio', 'deals.name')->orderByDesc('deals.id')])
            ->withExists('deals as has_deal')
            ->orderByDesc('has_deal')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (Quote $q) {
                $deal = $q->deals->first();
                $dealLabel = $deal
                    ? trim(implode(' · ', array_filter([(string) $deal->folio, (string) $deal->name])))
                        . ($q->deals->count() > 1 ? ' +' . ($q->deals->count() - 1) : '')
                    : null;

                return [
                    'id'           => $q->id,
                    'number'       => (string) $q->quote_number,
                    'file_name'    => $this->fileName($q),
                    'deal_label'   => $dealLabel ?: null,
                    'status'       => (string) $q->status,
                    'status_label' => Quote::statusLabel((string) $q->status),
                    'total_label'  => '$' . number_format((float) $q->total, 2) . ($q->currency ? ' ' . $q->currency : ''),
                ];
            })->all();
    }

    public function fileName(Quote $quote): string
    {
        $name = preg_replace('#[\\\\/\x00-\x1f:*?"<>|]+#u', '_', (string) $quote->quote_number) ?: 'cotizacion-' . $quote->id;

        return $name . '.pdf';
    }

    /** @return array{data:string,name:string,mime:string} */
    public function render(Quote $quote): array
    {
        $quote->load('items');
        $quote->notes = null; // las notas internas nunca salen (solo en memoria, no se guarda)

        return [
            'data' => Pdf::loadView('admin.quotes.pdf', ['quote' => $quote])->setPaper('a4', 'portrait')->output(),
            'name' => $this->fileName($quote),
            'mime' => 'application/pdf',
        ];
    }

    /**
     * PDF en un archivo temporal, envuelto como UploadedFile (para WhatsappBaileysService::sendMediaMessage).
     * Quien lo usa debe borrarlo con discard() al terminar.
     */
    public function temporaryUpload(Quote $quote): UploadedFile
    {
        $pdf = $this->render($quote);
        $path = tempnam(sys_get_temp_dir(), 'cot-pdf-');
        if ($path === false || file_put_contents($path, $pdf['data']) === false) {
            throw new RuntimeException('No se pudo generar el PDF de la cotización.');
        }

        return new UploadedFile($path, $pdf['name'], $pdf['mime'], UPLOAD_ERR_OK, true);
    }

    public function discard(?UploadedFile $file): void
    {
        if ($file && is_file($file->getPathname())) {
            @unlink($file->getPathname());
        }
    }
}
