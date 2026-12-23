<?php

namespace App\Support\Brochures;

use App\Support\Brochures\Canvas as C;

/** Catálogo Honeywell: combustión, temperatura y automatización. Lo que no se reconozca por el nombre sale en «Más productos». */
class HoneywellBrochure extends ControlBrochure
{
    protected string $color = '#D5001C';

    /** Qué es cada pieza ControlEdge/HC900, por el inicio de su clave. */
    private const EDGE = [
        '900C30S' => 'CPU C30, SIL', '900C50S' => 'CPU C50, SIL', '900C50' => 'CPU C50', '900C70S' => 'CPU C70, SIL', '900C70' => 'CPU C70', '900C75S' => 'CPU C75 redundante, SIL', '900C75' => 'CPU C75 redundante',
        '900CP1-0300' => 'Procesador CPM, rango extendido', '900CP1' => 'Procesador CPM', '900SP1-0300' => 'Extensión PROFINET', '900SP1' => 'Procesador de expansión EPM',
        '900S50S' => 'Escáner de E/S, 1 puerto, SIL', '900S50' => 'Escáner de E/S, 1 puerto', '900S75S' => 'Escáner de E/S, 2 puertos, SIL', '900S75' => 'Escáner de E/S, 2 puertos', '900ES1' => 'Comunicación RS485/RS232',
        '900A01' => '8 entradas analógicas', '900B01' => '4 salidas analógicas', '900B08' => '8 salidas analógicas', '900G01' => '16 entradas, contacto seco', '900G02' => '16 entradas, 24 VDC', '900G03' => '16 entradas, 120/240 VAC', '900G04' => '16 entradas aisladas', '900G32' => '32 entradas, 24 VDC',
        '900H01' => '8 salidas de relevador', '900H02' => '16 salidas, 24 VDC', '900H03' => '8 salidas, 120/240 VAC', '900H32' => '32 salidas, 24 VDC', '900K01' => 'Pulso, frecuencia y cuadratura', '900U01' => 'E/S universal, 16 canales', '900U02' => 'E/S universal, SIL 2',
        '900P01' => 'Fuente de alimentación', '900PSM' => 'Estado de fuente redundante', '900R01' => 'Rack de 1 ranura', '900R08R' => 'Rack de 8, fuente redundante', '900R08' => 'Rack de 8 ranuras', '900R12R' => 'Rack de 12, fuente redundante', '900R12' => 'Rack de 12 ranuras', '900RSM' => 'Conmutación redundante', '900RNF' => 'Tapa para ranura RSM',
        '900TBK' => 'Bloque de 36, baja tensión', '900TBR' => 'Bloque de alta tensión', '900TCK' => 'Bloque Euro negro, 36 pos.', '900TEK' => 'Bloque Euro negro, 20 pos.', '900TER' => 'Bloque Euro rojo, 20 pos.', '900TNF' => 'Tapa para ranura libre', '900TSS' => 'Barra de tierra', '900J02' => '10 puentes de 2 posiciones', '900J10' => '10 puentes de 10 posiciones',
        '900RTA' => 'Terminal remota analógica', '900RTR' => 'Terminal remota con relevador', '900RTS' => 'Terminal remota, 16 canales', '900RTI' => 'Panel redundante UIO, SIL 2',
        '900RTC-34' => 'Cable de baja potencia', '900RTC-BA' => 'Cable de salida analógica', '900RTC-H' => 'Cable de alta tensión', '900RTC-L' => 'Cable de baja tensión',
        '900CR04' => 'Interfaz Control Station', '900CR10' => 'Pantalla táctil de 10.4"', '900CR15' => 'Pantalla táctil de 15"', '900CRAD' => 'Adaptador de panel', 'HCiRW07' => 'Pantalla táctil de 7"',
    ];

    /** Accesorios de combustión y proceso, por el inicio de su clave. */
    private const PARTS = [
        'R7847' => 'Rectificación', 'R7849' => 'Ultravioleta', 'R7861' => 'Ultravioleta', 'R7852' => 'Infrarrojo', 'C7027' => 'Ultravioleta', 'C7035' => 'Ultravioleta', 'C7061' => 'Ultravioleta, dinámico',
        'Q7800' => 'Base de montaje', 'S7800' => 'Pantalla y teclado', 'S7810' => 'Comunicación Modbus', 'S7820' => 'Reinicio remoto', 'ST7800A1039' => 'Tarjeta de purga, 30 s', 'ST7800A1054' => 'Tarjeta de purga, 60 s', 'ST7800' => 'Tarjeta de purga',
        'S8610' => 'Módulo de ignición, 24 VAC', 'ET401' => 'Transformador de ignición', 'E5-2M8' => 'Par de electrodos Westwood', 'RABO' => 'Medidor de gas rotativo Elster', '11680' => 'Orificio calibrado Maxon', '13445' => 'Toma de presión de 1/8"', '40935' => 'Filtro para OVENPAK II', 'MX20967' => 'Soporte de montaje Maxon',
        'STT17C' => 'Configurador', 'VCON1' => 'Configurador Versatilis', 'STMSB' => 'Manifold de 2 vías, 1/2" NPT', 'STT850' => 'Transmisor SmartLine', 'STT650' => 'Transmisor, riel DIN', 'STT700' => 'Transmisor de pastilla', 'STT173' => 'Transmisor de pastilla', '4-20 mA HART' => 'Transmisor de pastilla',
        '51453015' => 'Fuente de alimentación', '51453021-501' => '4 relevadores', '51453021-502' => '8 relevadores', '50012927' => 'Tarjeta de expansión', 'TrendView' => 'Memoria SD de 1 GB', 'Trend Manager' => 'Software, 1 registrador', 'TrendServer Pro, 1' => 'Software', 'TrendServer Pro, 5' => 'Software',
    ];

    public static function slug(): string
    {
        return 'honeywell';
    }

    public function label(): string
    {
        return 'Honeywell';
    }

    public function description(): string
    {
        return 'Controles de flama, presión y temperatura, válvulas de gas, variadores y automatización de procesos.';
    }

    protected function sampleSheet(): int
    {
        return 4;
    }

    protected function code(object $p): string
    {
        $n = trim(preg_replace(['/\s+/', '/\bHoneywell\b/i'], [' ', ''], $p->name));

        return match (true) {
            (bool) preg_match('/\bRABO\b/i', $n) => 'RABO',
            (bool) preg_match('/WESTWOOD\s+(E5\S+)/i', $n, $m) => $m[1],
            (bool) preg_match('/Trend ?Server Pro ?(\d)/i', $n, $m) => "TrendServer Pro, $m[1] " . ($m[1] === '1' ? 'usuario' : 'usuarios'),
            (bool) preg_match('/Trend Manager/i', $n) => 'Trend Manager Pro',
            (bool) preg_match('/TrendView/i', $n) => 'TrendView GR, 1 GB',
            (bool) preg_match('/Pastilla de temperatura 4-20/i', $n) => '4-20 mA HART',
            (bool) preg_match('/\b(\d{8}-\d{3})\b/', $n, $m) => $m[1],
            (bool) preg_match('/\b(TV[EM]\w+)[ -](\S+)/', $n, $m) => "$m[1]-$m[2]",
            (bool) preg_match('/\bDC120L 11131000/', $n) => 'DC120L-1-1-1-3-1-0-0-0',
            (bool) preg_match('/\b(200[01]-\d{3}-\S+)/', $n, $m) => $m[1],
            (bool) preg_match('/\b(900CRAD-10)\b/', $n, $m) => $m[1],
            (bool) preg_match('/\b(DCP?\d{3,4}\w*-\S+|900\w+-\w+|MVH\S+|HCi\w+|STMSB\S+|VCON1\S+|STT\d+\w*-\S+|STT\d+\w*|(?:RM|ST?|R|C|L|M|V|Q|MX|ET)\d{2,5}[A-Z]?\d*|11680|13445|40935)/', $n, $m) => rtrim($m[1], '-,'),
            default => $n,
        };
    }

    private function what(object $p): string
    {
        $c = $this->code($p);
        foreach (self::EDGE + self::PARTS as $k => $txt) {
            if (stripos($c, (string) $k) === 0) {
                return $txt . (preg_match('/^900RTC-/', $c) && preg_match('/([\d.]+)\s?M\b/', $p->name, $m) ? ', ' . $m[1] . ' m' : '');
            }
        }

        return '';
    }

    private function gauge(object $p): string
    {
        return ucfirst(trim($this->range($p) . (preg_match('/reinicio manual/iu', $p->desc) ? ', reinicio manual' : ''), ', '));
    }

    protected function draw(): void
    {
        $all = $this->items->all();
        $what = fn ($p) => $this->what($p);
        $this->add($this->front($this->brandLogo(), $this->items->count() . ' productos en catálogo', C::fit($this->hero(), 150, 118, 312, 272), 'Control para<br>cada proceso', 'Combustión, presión, temperatura y automatización industrial.', $this->color));
        $this->add('');
        $this->add('');

        $this->section('Control de flama', 'Serie 7800 para quemadores industriales y comerciales.', 'Serie 7800 y detectores', [
            ['Controles de flama', 'Módulos primarios de la serie 7800, a 120 VAC.', $this->pull($all, '/\bRM78/')],
            ['Amplificadores de flama', 'Se eligen según el tipo de detector.', $this->pull($all, '/amplificador de flama/i'), $what],
            ['Detectores de flama', 'Supervisan la flama del quemador.', $this->pull($all, '/detector\b.*flama/i'), $what],
            ['Módulos y accesorios 7800', 'Bases, pantallas, comunicación y purga.', $this->pull($all, '/\b(Q7800|S78[012]0|ST7800)/'), $what],
            ['Medición y accesorios', 'Piezas para tu tren de gas y quemador.', $this->pull($all, '/\bRABO\b|^11680|^13445|^40935|\bMX20967/i'), $what],
        ]);
        $this->section('Presión y modulación', 'Protección por presión y control de aire y combustible.', 'Pressuretrol, switches y Modutrol', [
            ['Pressuretrol', 'Control de presión para calderas de vapor.', $this->pull($all, '/pressuretrol/i'), fn ($p) => $this->gauge($p)],
            ['Switches de presión C6097', 'Para gas o aire en trenes de combustión.', $this->pull($all, '/\bC6097/'), fn ($p) => $this->gauge($p)],
            ['Modutrol', 'Motores de modulación con señal de 4 a 20 mA.', $this->pull($all, '/modutrol/i'), fn ($p) => preg_match('/switches auxiliares/i', $p->desc) ? 'Con switches auxiliares' : ''],
        ]);
        $this->section('Válvulas y tren de gas', 'Corte de seguridad, actuadores y encendido.', 'Válvulas, actuadores e ignición', [
            ['Válvulas de gas V5055', 'Cuerpo de válvula de corte de seguridad.', $this->pull($all, '/\bV5055/'), fn ($p) => preg_match('~(\d(?:-\d/\d)?)"\s*NPT~', $p->name . ' ' . $p->desc, $m) ? $m[1] . '" NPT' : ''],
            ['Actuadores V4055', 'Para válvula de gas, a 120 VAC.', $this->pull($all, '/\bV4055/'), fn ($p) => preg_match('/apertura (r[aá]pida|lenta)/iu', $p->desc, $m) ? 'Apertura ' . mb_strtolower($m[1]) : ''],
            ['Actuadores HercuLine', 'Posicionan compuertas y válvulas.', $this->pull($all, '/herculine/i')],
            ['Ignición', 'Módulo, transformador y electrodos.', $this->pull($all, '/ignici[oó]n/iu'), $what],
        ]);
        $this->section('Control de temperatura', 'Controladores para horno, caldera y proceso.', 'Series DC1000 a DC3500', [
            ['DC1010', 'Formato 1/16 DIN, 48 x 48 mm.', $this->pull($all, '/\bDC1010/')],
            ['DC1020 y DC1040', 'Formatos 1/8 DIN y 1/4 DIN.', $this->pull($all, '/\bDC10[24]0/')],
            ['DC1200 y DC1700', 'Formato 1/16 DIN con entrada universal.', $this->pull($all, '/\bDC(120[23]|1702)/')],
            ['DC120L', 'Formato 1/16 DIN, salida de relevador.', $this->pull($all, '/\bDC120L/')],
            ['DC2500, DC2900 y DC3200', 'Formato 1/4 DIN, 96 x 96 mm.', $this->pull($all, '/\bDC(2500|2900|3200)/')],
            ['DC2800', 'Formato 1/4 DIN con pantalla a color.', $this->pull($all, '/\bDC2800/')],
            ['DC3500 y programador DCP251', 'Formato 1/4 DIN para procesos con más de una señal.', $this->pull($all, '/\bDC(3500|P251)/')],
        ]);
        $this->section('Automatización', 'Controladores HC900 y ControlEdge 900.', 'HC900 y ControlEdge 900', [
            ['Procesadores y comunicación', 'CPU, expansión y escáner de entradas y salidas.', $this->pull($all, '/^900(C\d|CP1|SP1|S50|S75|ES1)/'), $what],
            ['Entradas y salidas', 'Módulos analógicos, digitales y universales.', $this->pull($all, '/\b900[ABGHKU]\d/'), $what],
            ['Racks y alimentación', 'Montaje, fuentes y redundancia.', $this->pull($all, '/\b900(P01|PSM|R\d|RSM|RNF)/'), $what],
            ['Terminales y cables', 'Conexión de campo y terminales remotas.', $this->pull($all, '/\b900(T|J|RT)/'), $what],
            ['Pantallas de operación', 'Para ver y operar el proceso.', $this->pull($all, '/\b900CR|\bHCiRW/'), $what],
        ]);
        $drives = $this->pull($all, '/variador de frecuencia/i');
        usort($drives, fn ($a, $b) => $this->kw($a) <=> $this->kw($b));
        $rec = $this->pull($all, '/videoregistrador\s+honeywell/i');
        $this->section('Variadores y registro', 'Velocidad de motores y datos de tu proceso.', 'H100, registradores y transmisores', [
            ['Variadores H100', 'Trifásicos, 380 a 480 VAC.', $drives, fn ($p) => $this->kw($p) . ' kW' . (preg_match('/([\d.]+)\s*HP/i', $p->name, $m) ? ", $m[1] HP" : '')],
            ['Videoregistradores', 'Registro de datos sin papel.', $rec],
            ['Para registradores', 'Tarjetas, memoria y software.', $this->pull($all, '/registrador|eztrend|trend ?(view|server|manager)|tarjeta de \d relev/i'), $what],
            ['Transmisores de temperatura', 'Salida de 4 a 20 mA.', $this->pull($all, '/transmisor|pastillas? de temperatura/i'), $what],
            ['Configuración y conexión', 'Para poner en marcha tus instrumentos.', $this->pull($all, '/configurador|manifold/i'), $what],
        ]);
        $this->photoList('Más productos', 'Otros equipos Honeywell disponibles en la tienda.', 'Otros equipos', $all);
        $this->servicePage('Lo instalamos y calibramos', 'Equiterm Industries da servicio a quemadores, calderas y sistemas de control.', 'images/about/area-2.jpg', ['quemadores', 'automatizacion', 'calderas', 'hidraulica'], 'Agenda tu<br>servicio', 'Dinos qué equipo tienes y en qué ciudad está.');
        $this->company();
        $this->add($this->closing('¿Qué número de<br>parte buscas?', 'Mándanos el número de parte o una foto de la placa. Te confirmamos el reemplazo y te mandamos la cotización.', $this->color, $this->brandLogo(), 'Honeywell es marca de su respectivo dueño.'));
        $this->sheets[1] = $this->contents($this->color);
        $this->sheets[2] = $this->guide('¿Qué necesitas controlar?', 'Ubica tu equipo y ve a la página que le toca.', [
            ['Un quemador', 'Control de flama', 'Controles RM7800, amplificadores y detectores.', 'Control de flama'],
            ['Presión de vapor, gas o aire', 'Pressuretrol y switches C6097', 'Protección y control de presión.', 'Presión y modulación'],
            ['El paso de gas', 'Válvulas V5055 y actuadores V4055', 'Corte de seguridad para el tren de gas.', 'Válvulas y tren de gas'],
            ['La temperatura', 'Controladores DC1000 a DC3500', 'De un solo punto a perfiles por programa.', 'Control de temperatura'],
            ['Todo el proceso', 'HC900 y ControlEdge 900', 'Procesadores, módulos, racks y pantallas.', 'Automatización'],
            ['Un motor o un registro', 'Variadores H100 y registradores', 'Velocidad, historial y transmisores.', 'Variadores y registro'],
        ], 3);
    }

    private function kw(object $p): float
    {
        return preg_match('/([\d.]+)\s*kW/i', $p->name, $m) ? (float) $m[1] : 0;
    }

    /** Foto de portada: un control de flama. */
    private function hero(): ?string
    {
        foreach ($this->items as $p) {
            if (preg_match('/\bRM78/', $p->name) && ($img = C::photo(C::path($p->photo), 1100, null, true, false, true)) && (getimagesize(C::dir('img') . '/' . $img)[0] ?? 0) > 400) {
                return $img;
            }
        }

        return $this->pick($this->items, null, null, false);
    }
}
