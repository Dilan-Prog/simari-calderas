<?php

namespace App\Http\Controllers\Backend\Integrations;

use App\Http\Controllers\Backend\Concerns\ReturnsToIntegrationsHub;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Base de los controladores de Integraciones > «Correo (buzón IMAP)»
 * (buzón, etiquetas y reglas). Agrega el panel `mail-imap` a los paneles
 * válidos del hub y redirige a él conservando la pestaña.
 */
abstract class MailSettingsController extends Controller
{
    use ReturnsToIntegrationsHub {
        integrationsHubPanels as baseIntegrationsHubPanels;
    }

    public const PANEL = 'mail-imap';

    protected function integrationsHubPanels(): array
    {
        return array_merge($this->baseIntegrationsHubPanels(), [self::PANEL]);
    }

    protected function backToMailPanel(Request $request, string $tab): RedirectResponse
    {
        return $this->backToIntegrations($request, self::PANEL, $tab);
    }
}
