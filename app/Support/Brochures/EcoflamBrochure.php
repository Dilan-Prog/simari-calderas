<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;

/** Catálogo Ecoflam. Mientras la marca no tenga productos públicos se anuncia como «Próximamente»; al tenerlos, se arma solo. */
class EcoflamBrochure extends ControlBrochure
{
    protected string $color = '#7A1626';

    public static function slug(): string
    {
        return 'ecoflam';
    }

    public function label(): string
    {
        return 'Ecoflam';
    }

    public function description(): string
    {
        return $this->available() ? 'Quemadores para calderas y procesos industriales.' : 'Quemadores para calderas y procesos industriales. Si ya buscas un modelo, escríbenos y te lo cotizamos.';
    }

    public function soon(): bool
    {
        return true;
    }

    protected function sampleSheet(): int
    {
        return 2;
    }

    protected function code(object $p): string
    {
        return $p->name;
    }

    protected function teaserSheet(): string
    {
        return C::box(0, 0, 612, 700, "background:{$this->color}") . C::text(36, 44, 300, 34, 'Ecoflam', 'color:#fff;font-weight:bold;letter-spacing:-1pt') . C::text(336, 52, 240, 14, 'Próximo catálogo', 'color:#fff;text-align:right')
            . C::text(36, 330, 560, 82, 'Próximamente', 'color:#fff;font-weight:bold;letter-spacing:-4pt;white-space:nowrap') . C::box(36, 430, 540, 1, 'border-top:1pt solid #fff') . C::text(36, 452, 460, 24, 'Quemadores para calderas<br>y procesos industriales', 'color:#fff;font-weight:bold;letter-spacing:-.5pt;line-height:1.2')
            . C::text(36, 640, 460, 12, 'Escríbenos si ya buscas un modelo.', 'color:#fff')
            . $this->coverBand();
    }

    protected function draw(): void
    {
        $logo = $this->brandLogo();
        $this->add($this->front($logo, $this->items->count() . ' productos en catálogo', C::fit($this->pick($this->items, null, null, false), 150, 118, 312, 272), 'Fuego bajo<br>control', 'Quemadores para calderas y procesos industriales.', $this->color));
        $this->add('');
        $this->photoList('Quemadores', 'Equipos Ecoflam disponibles en la tienda.', 'Modelos y precios', $this->items->all());
        $this->servicePage('Calibramos tu quemador', 'Equiterm Industries da servicio a quemadores y equipos térmicos.', 'images/about/area-2.jpg', ['quemadores', 'calderas', 'automatizacion', 'agua'], 'Agenda tu<br>servicio', 'Dinos qué quemador tienes y en qué ciudad está.');
        $this->company();
        $this->add($this->closing('¿Qué quemador<br>necesitas?', 'Dinos la capacidad, el combustible y para qué equipo es. Te mandamos la cotización.', $this->color, $logo, 'Ecoflam es marca de su respectivo dueño.'));
        $this->sheets[1] = $this->contents($this->color);
    }
}
