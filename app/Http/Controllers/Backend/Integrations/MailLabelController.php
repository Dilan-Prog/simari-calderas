<?php

namespace App\Http\Controllers\Backend\Integrations;

use App\Models\Mail\EmailLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Integraciones > «Correo (buzón IMAP)» > Etiquetas: CRUD de EmailLabel. */
class MailLabelController extends MailSettingsController
{
    public function store(Request $request): RedirectResponse
    {
        EmailLabel::create($this->validated($request, null));

        return $this->backToMailPanel($request, 'etiquetas')->with('success', 'Etiqueta creada.');
    }

    public function update(Request $request, EmailLabel $label): RedirectResponse
    {
        $label->update($this->validated($request, $label));

        return $this->backToMailPanel($request, 'etiquetas')->with('success', 'Etiqueta actualizada.');
    }

    public function destroy(Request $request, EmailLabel $label): RedirectResponse
    {
        $count = $label->threads()->count();
        $label->threads()->detach();
        $label->delete();

        return $this->backToMailPanel($request, 'etiquetas')->with(
            'success',
            'Etiqueta eliminada' . ($count ? " (se quitó de {$count} conversación" . ($count === 1 ? '' : 'es') . ')' : '') . '.'
        );
    }

    protected function validated(Request $request, ?EmailLabel $label): array
    {
        $data = $request->validate([
            'name'       => ['required', 'string', 'max:60', Rule::unique('email_labels', 'name')->ignore($label?->id)],
            'color'      => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort_order' => ['nullable', 'integer', 'between:0,65535'],
        ], [
            'name.required'  => 'Escribe el nombre de la etiqueta.',
            'name.max'       => 'El nombre de la etiqueta no debe tener más de 60 caracteres.',
            'name.unique'    => 'Ya existe una etiqueta con ese nombre.',
            'color.required' => 'Elige un color.',
            'color.regex'    => 'El color debe tener formato #RRGGBB.',
            'sort_order.*'   => 'El orden debe ser un número entre 0 y 65535.',
        ]);

        $data['name'] = trim($data['name']);
        $data['color'] = strtolower($data['color']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 100);

        return $data;
    }
}
