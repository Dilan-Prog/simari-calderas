<?php

namespace Tests\Feature\Sap;

use App\Support\SapDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Capa SAP compartida: fechas DD/MM/AAAA (App\Support\SapDate, @sapDate, <x-sap.date>, flag sapDates). */
class SapDatesTest extends TestCase
{
    public function test_formatea_fecha_y_fecha_con_hora(): void
    {
        $this->assertSame('30/12/2026', SapDate::d('2026-12-30'));
        $this->assertSame('30/12/2026', SapDate::d('2026-12-30 14:30:00'));
        $this->assertSame('30/12/2026 14:30', SapDate::dt('2026-12-30 14:30:59'));
        $this->assertSame('05/01/2026 09:05', SapDate::dt(Carbon::create(2026, 1, 5, 9, 5)));
        $this->assertSame('', SapDate::d(null));
        $this->assertSame('', SapDate::d(''));
        $this->assertSame('', SapDate::d('0000-00-00'));
        $this->assertSame('—', SapDate::d(null, '—'));
    }

    public function test_lee_dd_mm_aaaa_como_dia_mes_y_rechaza_fechas_que_no_existen(): void
    {
        $this->assertSame('2026-02-12', SapDate::parse('12/02/2026'));
        $this->assertSame('2026-02-03', SapDate::parse('3/2/2026'));
        $this->assertSame('2026-12-30', SapDate::parse('30-12-2026'));
        $this->assertSame('2026-12-30', SapDate::parse('2026-12-30'));
        $this->assertNull(SapDate::parse('31/02/2026'));
        $this->assertNull(SapDate::parse('29/02/2027'));
        $this->assertNull(SapDate::parse('30 dic 2026'));
        $this->assertSame('2026-02-12', SapDate::iso('12/02/2026'));
        $this->assertSame('12/02/2026', SapDate::d('12/02/2026'));
    }

    public function test_directivas_blade(): void
    {
        $this->assertSame('30/12/2026 · 30/12/2026 14:30', trim(Blade::render('@sapDate($a) · @sapDateTime($a)', ['a' => '2026-12-30 14:30:00'])));
    }

    public function test_componente_x_sap_date_muestra_dd_mm_aaaa_y_envia_iso(): void
    {
        $html = Blade::render('<x-sap.date name="due_date" title="Vencimiento" value="2026-12-30" required min="today" />');
        $this->assertStringContainsString('data-sap-dp', $html);
        $this->assertStringContainsString('value="30/12/2026"', $html);
        $this->assertStringContainsString('placeholder="DD/MM/AAAA"', $html);
        $this->assertMatchesRegularExpression('/type="hidden" name="due_date" data-dp-value value="2026-12-30"/', $html);
        $this->assertStringContainsString('data-required="1"', $html);
        $this->assertStringContainsString('data-min="today"', $html);
        $this->assertStringNotContainsString(' readonly', $html);
    }

    public function test_flag_sap_dates_solo_donde_la_pagina_lo_pide(): void
    {
        $on = Blade::render('<x-sap.page title="X" :sap-dates="true"></x-sap.page>@stack(\'styles\')@stack(\'scripts\')');
        $this->assertStringContainsString('<meta name="sap-dates" content="1">', $on);
        $this->assertStringContainsString('js/admin/sap/sap-datepicker.js', $on);
    }

    public function test_sin_flag_no_hay_meta(): void
    {
        $off = Blade::render('<x-sap.page title="X"></x-sap.page>@stack(\'styles\')@stack(\'scripts\')');
        $this->assertStringNotContainsString('name="sap-dates"', $off);
        $this->assertStringContainsString('js/admin/sap/sap-datepicker.js', $off);
    }
}
