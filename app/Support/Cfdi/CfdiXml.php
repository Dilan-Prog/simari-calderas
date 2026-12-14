<?php

namespace App\Support\Cfdi;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Lector de XML de CFDI (4.0, y 3.3 por compatibilidad) para Finanzas (CxC y CxP).
 *
 *   $cfdi = CfdiXml::parse($xmlString);   // array o lanza CfdiXmlException con un mensaje para el usuario
 *   CfdiXml::totalMatches($cfdi, 1160.00); // true si el Total del XML coincide (tolerancia 0.01)
 *   CfdiXml::totalWarning($cfdi, 1160.00); // null o «El total del XML (…) no coincide con … diferencia …»
 *
 * Devuelve: version, uuid (del TimbreFiscalDigital; '' si no está timbrado), serie, folio, serie_folio,
 * fecha (Y-m-d), fecha_hora (Y-m-d H:i:s), tipo (I|E|P|N|T), tipo_label, moneda, tipo_cambio, subtotal,
 * descuento, total, impuestos_trasladados, metodo_pago (PUE|PPD), forma_pago (01, 03, 99…), uso_cfdi,
 * lugar_expedicion, emisor {rfc, nombre, regimen}, receptor {rfc, nombre, regimen, cp, uso},
 * fecha_timbrado, rfc_pac, pagos (solo tipo P: [{fecha, forma, moneda, monto, documentos:[{uuid, serie, folio,
 * parcialidad, saldo_anterior, pagado, saldo_insoluto}]}]).
 *
 * Seguro: sin red ni entidades externas (LIBXML_NONET, sin DTD), tamaño máximo 5 MB.
 */
class CfdiXml
{
    public const NS_CFDI4 = 'http://www.sat.gob.mx/cfd/4';
    public const NS_CFDI3 = 'http://www.sat.gob.mx/cfd/3';
    public const NS_TFD = 'http://www.sat.gob.mx/TimbreFiscalDigital';
    public const NS_PAGOS20 = 'http://www.sat.gob.mx/Pagos20';
    public const NS_PAGOS10 = 'http://www.sat.gob.mx/Pagos';

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const TOLERANCE = 0.01;

    public const UUID_PATTERN = '/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/i';

    public const RFC_PATTERN = '/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/iu';

    /** Catálogos SAT que usan los formularios (clave => etiqueta). */
    public const USO_CFDI = [
        'G01' => 'G01 · Adquisición de mercancías',
        'G02' => 'G02 · Devoluciones, descuentos o bonificaciones',
        'G03' => 'G03 · Gastos en general',
        'I01' => 'I01 · Construcciones',
        'I02' => 'I02 · Mobiliario y equipo de oficina',
        'I03' => 'I03 · Equipo de transporte',
        'I04' => 'I04 · Equipo de cómputo y accesorios',
        'I08' => 'I08 · Otra maquinaria y equipo',
        'S01' => 'S01 · Sin efectos fiscales',
        'CP01' => 'CP01 · Pagos',
    ];

    public const METODO_PAGO = [
        'PUE' => 'PUE · Pago en una sola exhibición',
        'PPD' => 'PPD · Pago en parcialidades o diferido',
    ];

    public const FORMA_PAGO = [
        '01' => '01 · Efectivo',
        '02' => '02 · Cheque nominativo',
        '03' => '03 · Transferencia electrónica de fondos',
        '04' => '04 · Tarjeta de crédito',
        '28' => '28 · Tarjeta de débito',
        '17' => '17 · Compensación',
        '99' => '99 · Por definir',
    ];

    public const TIPOS = ['I' => 'Ingreso', 'E' => 'Egreso', 'P' => 'Pago', 'N' => 'Nómina', 'T' => 'Traslado'];

    /** @throws CfdiXmlException */
    public static function parse(string $xml): array
    {
        if (trim($xml) === '') {
            throw new CfdiXmlException('El archivo XML está vacío.');
        }
        if (strlen($xml) > self::MAX_BYTES) {
            throw new CfdiXmlException('El XML pesa más de 5 MB: no parece un CFDI.');
        }
        if (preg_match('/<!DOCTYPE/i', $xml)) {
            throw new CfdiXmlException('El XML trae una declaración DOCTYPE: no es un CFDI válido.');
        }

        $prev = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $ok || ! $doc->documentElement) {
            throw new CfdiXmlException('El archivo no es un XML válido.');
        }

        $root = $doc->documentElement;
        $ns = $root->namespaceURI;
        if ($root->localName !== 'Comprobante' || ! in_array($ns, [self::NS_CFDI4, self::NS_CFDI3], true)) {
            throw new CfdiXmlException('El XML no es un CFDI: falta el nodo cfdi:Comprobante (versión 4.0 o 3.3).');
        }

        $x = new DOMXPath($doc);
        $x->registerNamespace('c', $ns);
        $x->registerNamespace('tfd', self::NS_TFD);
        $x->registerNamespace('p20', self::NS_PAGOS20);
        $x->registerNamespace('p10', self::NS_PAGOS10);

        $a = fn (?DOMElement $el, string $name) => $el && $el->hasAttribute($name) ? trim($el->getAttribute($name)) : '';
        $first = fn (string $q) => ($n = $x->query($q)) && $n->length ? $n->item(0) : null;

        $emisor = $first('/c:Comprobante/c:Emisor');
        $receptor = $first('/c:Comprobante/c:Receptor');
        $tfd = $first('/c:Comprobante/c:Complemento/tfd:TimbreFiscalDigital');
        $imp = $first('/c:Comprobante/c:Impuestos');

        $fechaRaw = $a($root, 'Fecha');
        $ts = $fechaRaw !== '' ? strtotime($fechaRaw) : false;
        $tipo = strtoupper($a($root, 'TipoDeComprobante'));
        $serie = $a($root, 'Serie');
        $folio = $a($root, 'Folio');
        $usoCfdi = $a($receptor, 'UsoCFDI');

        $out = [
            'version' => $a($root, 'Version') ?: $a($root, 'version'),
            'uuid' => strtoupper($a($tfd, 'UUID')),
            'serie' => $serie,
            'folio' => $folio,
            'serie_folio' => trim($serie . ($serie !== '' && $folio !== '' ? '-' : '') . $folio),
            'fecha' => $ts ? date('Y-m-d', $ts) : '',
            'fecha_hora' => $ts ? date('Y-m-d H:i:s', $ts) : '',
            'tipo' => $tipo,
            'tipo_label' => self::TIPOS[$tipo] ?? $tipo,
            'moneda' => strtoupper($a($root, 'Moneda')) ?: 'MXN',
            'tipo_cambio' => self::num($a($root, 'TipoCambio')) ?: 1.0,
            'subtotal' => self::num($a($root, 'SubTotal')),
            'descuento' => self::num($a($root, 'Descuento')),
            'total' => self::num($a($root, 'Total')),
            'impuestos_trasladados' => self::num($a($imp, 'TotalImpuestosTrasladados')),
            'metodo_pago' => strtoupper($a($root, 'MetodoPago')),
            'forma_pago' => $a($root, 'FormaPago'),
            'uso_cfdi' => $usoCfdi,
            'lugar_expedicion' => $a($root, 'LugarExpedicion'),
            'emisor' => ['rfc' => strtoupper($a($emisor, 'Rfc')), 'nombre' => $a($emisor, 'Nombre'), 'regimen' => $a($emisor, 'RegimenFiscal')],
            'receptor' => [
                'rfc' => strtoupper($a($receptor, 'Rfc')), 'nombre' => $a($receptor, 'Nombre'),
                'regimen' => $a($receptor, 'RegimenFiscalReceptor'), 'cp' => $a($receptor, 'DomicilioFiscalReceptor'), 'uso' => $usoCfdi,
            ],
            'fecha_timbrado' => ($t = $a($tfd, 'FechaTimbrado')) !== '' && ($tt = strtotime($t)) ? date('Y-m-d H:i:s', $tt) : '',
            'rfc_pac' => $a($tfd, 'RfcProvCertif'),
            'pagos' => [],
        ];

        if ($tipo === 'P') {
            foreach ([['p20', 'Pagos'], ['p10', 'Pagos']] as [$p]) {
                foreach ($x->query('/c:Comprobante/c:Complemento/' . $p . ':Pagos/' . $p . ':Pago') as $pago) {
                    $docs = [];
                    foreach ($x->query($p . ':DoctoRelacionado', $pago) as $d) {
                        $docs[] = [
                            'uuid' => strtoupper($a($d, 'IdDocumento')), 'serie' => $a($d, 'Serie'), 'folio' => $a($d, 'Folio'),
                            'parcialidad' => (int) $a($d, 'NumParcialidad'), 'saldo_anterior' => self::num($a($d, 'ImpSaldoAnt')),
                            'pagado' => self::num($a($d, 'ImpPagado')), 'saldo_insoluto' => self::num($a($d, 'ImpSaldoInsoluto')),
                        ];
                    }
                    $fp = $a($pago, 'FechaPago');
                    $out['pagos'][] = [
                        'fecha' => $fp !== '' && ($tp = strtotime($fp)) ? date('Y-m-d', $tp) : '',
                        'forma' => $a($pago, 'FormaDePagoP'), 'moneda' => $a($pago, 'MonedaP'),
                        'monto' => self::num($a($pago, 'Monto')), 'documentos' => $docs,
                    ];
                }
                if ($out['pagos']) {
                    break;
                }
            }
        }

        if ($out['total'] <= 0 && $tipo !== 'P' && $tipo !== 'T') {
            throw new CfdiXmlException('El CFDI no trae un Total válido.');
        }

        return $out;
    }

    /** Lee un archivo (ruta) y lo interpreta. @throws CfdiXmlException */
    public static function parseFile(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new CfdiXmlException('No se pudo leer el XML.');
        }
        if (filesize($path) > self::MAX_BYTES) {
            throw new CfdiXmlException('El XML pesa más de 5 MB: no parece un CFDI.');
        }

        return self::parse((string) file_get_contents($path));
    }

    public static function totalMatches(array $cfdi, float $total, float $tolerance = self::TOLERANCE): bool
    {
        return abs(round((float) ($cfdi['total'] ?? 0), 2) - round($total, 2)) <= $tolerance + 1e-9;
    }

    /** Aviso para el usuario si el total no coincide, o null. $what = «la cuenta por cobrar», «la cuenta por pagar»… */
    public static function totalWarning(array $cfdi, float $total, string $what = 'el documento'): ?string
    {
        if (self::totalMatches($cfdi, $total)) {
            return null;
        }
        $m = fn ($v) => '$' . number_format((float) $v, 2);

        return 'El total del XML (' . $m($cfdi['total'] ?? 0) . ') no coincide con el total de ' . $what . ' (' . $m($total) . '): diferencia ' . $m(abs((float) ($cfdi['total'] ?? 0) - $total)) . '.';
    }

    /** Campos listos para llenar el formulario de CFDI de un documento (claves de FinanceCfdi). */
    public static function toFields(array $cfdi): array
    {
        return [
            'uuid' => $cfdi['uuid'] ?? '',
            'series' => $cfdi['serie'] ?? '',
            'folio' => $cfdi['folio'] ?? '',
            'issue_date' => $cfdi['fecha'] ?? '',
            'issuer_rfc' => $cfdi['emisor']['rfc'] ?? '',
            'issuer_name' => $cfdi['emisor']['nombre'] ?? '',
            'receiver_rfc' => $cfdi['receptor']['rfc'] ?? '',
            'receiver_name' => $cfdi['receptor']['nombre'] ?? '',
            'cfdi_use' => $cfdi['uso_cfdi'] ?? '',
            'payment_method' => $cfdi['metodo_pago'] ?? '',
            'payment_form' => $cfdi['forma_pago'] ?? '',
            'currency' => $cfdi['moneda'] ?? 'MXN',
            'subtotal' => $cfdi['subtotal'] ?? 0,
            'total' => $cfdi['total'] ?? 0,
            'version' => $cfdi['version'] ?? '',
            'type' => $cfdi['tipo'] ?? '',
        ];
    }

    private static function num(string $v): float
    {
        return $v === '' || ! is_numeric($v) ? 0.0 : round((float) $v, 6);
    }
}
