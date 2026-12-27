<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Mail\MarketingEmailMailable;
use App\Models\EmailTemplate;
use App\Models\Quote;
use App\Services\LeadMailService;
use App\Services\Quotes\QuoteMailer;
use App\Support\EmailTemplates\Blocks;
use App\Support\EmailTemplates\Renderer;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Cotizaciones v2 — «Enviar por correo» (Plantillas-correo--cotizacion.dc.html): elige la plantilla, ajusta las variables
 * solo para ese envío, ve el correo y lo manda con su PDF. Sin cambios sale igual que el envío de siempre.
 */
class EmailController extends Controller
{
    private const STATES = ['draft' => ['Borrador', 'neu'], 'sent' => ['Enviada', 'info'], 'accepted' => ['Tratada completamente', 'ok'], 'rejected' => ['Rechazada', 'bad'], 'expired' => ['Validez vencida', 'warn']];

    public function __construct(private QuoteMailer $mailer, private LeadMailService $smtp)
    {
    }

    public function show(Quote $quote)
    {
        $templates = $this->templates();
        abort_if($templates->isEmpty(), 503, 'Falta la plantilla del sistema para enviar cotizaciones.');
        $vars = Renderer::quoteVars($quote);

        return view('admin.quotes-v2.email', [
            'quote' => $quote, 'templates' => $templates, 'selected' => $templates->first()->id,
            'to' => $quote->customer?->email ?: $quote->guest_email,
            'auto' => ['contact.name' => $vars['contact.name'], 'contact.company' => $vars['contact.company'], 'quote.valid_until' => $vars['quote.valid_until'], 'quote.seller' => $vars['quote.seller']],
            'state' => self::STATES[$quote->status] ?? [$quote->status, 'neu'],
            'blocked' => $this->blocked($quote), 'problem' => $this->smtp->smtpProblem(),
            'sentAt' => SapDate::dt($quote->sent_at), 'canTemplates' => (bool) auth()->user()?->hasPermission('email-marketing', 'view') && EmailTemplate::ready(),
        ]);
    }

    /** Correo tal como saldría, con lo que se está ajustando. */
    public function preview(Request $request, Quote $quote): JsonResponse
    {
        [$template, $changes] = $this->input($request);

        return response()->json(Renderer::quote($template, $quote, $changes));
    }

    public function send(Request $request, Quote $quote): JsonResponse
    {
        if ($why = $this->blocked($quote)) {
            return response()->json(['message' => $why], 422);
        }
        [$template, $changes] = $this->input($request);
        [$to, $cc] = $this->recipients($request);
        try {
            $this->mailer->send($quote, Renderer::quote($template, $quote, $changes), $to, $cc);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo enviar el correo: revisa la dirección y el correo de salida. La cotización no cambió.'], 422);
        }

        return response()->json(['ok' => true, 'message' => "Cotización {$quote->quote_number} enviada a {$to}.", 'redirect' => route('admin.quotes-v2.show', $quote)]);
    }

    /** Prueba para ti: mismo correo y PDF, sin copia, sin registro y sin cambiar la cotización. */
    public function test(Request $request, Quote $quote): JsonResponse
    {
        $to = (string) auth()->user()?->email;
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => 'Tu usuario no tiene un correo válido para recibir la prueba.'], 422);
        }
        [$template, $changes] = $this->input($request);
        $mail = Renderer::quote($template, $quote, $changes);
        try {
            Mail::to($to)->send(new MarketingEmailMailable(['subject' => '[PRUEBA] ' . $mail['subject'], 'html' => $mail['html']], null, $this->mailer->pdf($quote)));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo enviar la prueba: revisa el correo de salida en Integraciones.'], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Prueba enviada a ' . $to . '. La cotización no cambió.']);
    }

    /** La del sistema primero (predeterminada); luego las activas para cotización. Sin la migración, solo la del sistema. */
    private function templates(): Collection
    {
        $default = EmailTemplate::where('system_key', 'quote_manual_send')->get();

        return $default->concat(EmailTemplate::available('cotizacion')->whereNotIn('id', $default->pluck('id'))->get())->values()
            ->each(fn (EmailTemplate $t) => $t->setAttribute('has_text', Blocks::firstText((array) $t->blocks_json, 'texto') !== null));
    }

    /** @return array{0:EmailTemplate,1:array<string,string>} */
    private function input(Request $request): array
    {
        $data = Validator::make($request->all(), [
            'template_id' => ['required', 'integer'],
            'changes' => ['nullable', 'array:name,company,valid_until,seller,message'],
            'changes.*' => ['nullable', 'string', 'max:3000'],
        ], ['template_id.*' => 'Elige una plantilla.', 'changes.*.max' => 'Ese texto admite máximo 3000 caracteres.'])->validate();
        $template = $this->templates()->firstWhere('id', (int) $data['template_id']);
        if (! $template) {
            abort(response()->json(['message' => 'Esa plantilla ya no está disponible: elige otra.', 'errors' => ['template_id' => ['Esa plantilla ya no está disponible: elige otra.']]], 422));
        }
        $changes = [];
        foreach (['name' => 'contact.name', 'company' => 'contact.company', 'valid_until' => 'quote.valid_until', 'seller' => 'quote.seller', 'message' => 'message'] as $k => $var) {
            if (array_key_exists($k, $data['changes'] ?? [])) {
                $changes[$var] = trim((string) $data['changes'][$k]);
            }
        }

        return [$template, $changes];
    }

    /** @return array{0:string,1:array<int,string>} */
    private function recipients(Request $request): array
    {
        $request->merge(['to' => strtolower(trim((string) $request->input('to')))]);
        $cc = [];
        $v = Validator::make($request->all(), ['to' => ['required', 'email', 'max:190'], 'cc' => ['nullable', 'string', 'max:500']], [
            'to.required' => 'Escribe a qué correo se manda.', 'to.email' => 'El correo no es válido.', 'cc.max' => 'La copia admite máximo 500 caracteres.',
        ]);
        $v->after(function ($v) use ($request, &$cc) {
            try {
                $cc = $this->smtp->parseCc((string) $request->input('cc'), (string) $request->input('to'));
            } catch (RuntimeException $e) {
                $v->errors()->add('cc', $e->getMessage());
            }
        });
        $v->validate();

        return [$request->input('to'), $cc];
    }

    private function blocked(Quote $quote): ?string
    {
        return in_array($quote->status, ['draft', 'sent'], true) ? null : 'Solo se envían cotizaciones en borrador o enviadas.';
    }
}
