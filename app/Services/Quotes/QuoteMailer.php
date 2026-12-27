<?php

namespace App\Services\Quotes;

use App\Models\Quote;
use App\Services\EmailTrackingService;
use App\Services\WorkflowEngineService;
use Barryvdh\DomPDF\Facade\Pdf;

/** Manda una cotización por correo con su PDF y la deja como Enviada. Lo usan el envío clásico, el móvil y la vista SAP. */
class QuoteMailer
{
    public function __construct(private EmailTrackingService $tracking, private WorkflowEngineService $workflows)
    {
    }

    /**
     * @param  array{subject:string,html:string}  $rendered
     * @param  array<int,string>  $cc
     */
    public function send(Quote $quote, array $rendered, string $to, array $cc = []): void
    {
        $quote->loadMissing('items', 'createdBy', 'customer', 'servicePage');

        $this->tracking->sendTracked($to, $rendered, [
            'customer_id' => $quote->customer_id,
            'guest_email' => $quote->customer ? null : $quote->guest_email,
            'guest_name'  => $quote->customer ? null : $quote->guest_name,
        ], $this->pdf($quote), $cc);

        // sent_at SIEMPRE se actualiza a "ahora" (no solo la primera vez): un reenvío manual reinicia el reloj de 24h del
        // recordatorio automático de seguimiento (Workflow tipo 'quote', trigger stale), igual que un primer envío.
        $quote->update(['status' => 'sent', 'sent_at' => now()]);

        $this->workflows->resetCompletedFollowUps($quote, 'quote');
    }

    /** @return array{content:string,filename:string,mime:string} */
    public function pdf(Quote $quote): array
    {
        return [
            'content'  => Pdf::loadView('admin.quotes.pdf', ['quote' => $quote])->setPaper('a4', 'portrait')->output(),
            'filename' => "{$quote->quote_number}.pdf",
            'mime'     => 'application/pdf',
        ];
    }
}
