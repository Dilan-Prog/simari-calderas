<?php

namespace Tests\Feature\Audiences;

use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\AudienceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AudienceBuilderTest extends TestCase
{
    use RefreshDatabase;
    use AudienceFixtures;

    private AudienceBuilder $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->b = app(AudienceBuilder::class);
    }

    /** Miembros como ["lead:1", "customer:2", ...] ordenados. */
    private function members(string $entity, array $rules, string $match = 'all'): array
    {
        $out = $this->b->rows(['entity' => $entity, 'match' => $match, 'rules' => $rules])
            ->map(fn ($r) => $r['type'] . ':' . $r['id'])->all();
        sort($out);

        return $out;
    }

    private function key(string $type, $model): string
    {
        return $type . ':' . $model->id;
    }

    // ── Etiquetas ───────────────────────────────────────────────────────

    public function test_etiquetas_alguna_todas_ninguna_en_leads(): void
    {
        $vip = $this->tag('VIP');
        $dist = $this->tag('Distribuidor');
        $both = $this->lead([], [$vip, $dist]);
        $onlyVip = $this->lead([], [$vip]);
        $none = $this->lead();

        $any = $this->members('leads', [['field' => 'tags', 'op' => 'any', 'value' => [$vip->id, $dist->id]]]);
        $this->assertEqualsCanonicalizing([$this->key('lead', $both), $this->key('lead', $onlyVip)], $any);

        $all = $this->members('leads', [['field' => 'tags', 'op' => 'all', 'value' => [$vip->id, $dist->id]]]);
        $this->assertSame([$this->key('lead', $both)], $all);

        $noneOf = $this->members('leads', [['field' => 'tags', 'op' => 'none', 'value' => [$dist->id]]]);
        $this->assertEqualsCanonicalizing([$this->key('lead', $onlyVip), $this->key('lead', $none)], $noneOf);
    }

    public function test_etiquetas_en_clientes_y_filas_con_chips(): void
    {
        $vip = $this->tag('VIP', '#16a34a');
        $c = $this->customer(['email' => 'A@Ejemplo.com '], [$vip]);
        $this->customer();

        $rows = $this->b->rows(['entity' => 'customers', 'match' => 'all', 'rules' => [['field' => 'tags', 'op' => 'any', 'value' => [(string) $vip->id]]]])->all();
        $this->assertCount(1, $rows);
        $this->assertSame($c->id, $rows[0]['id']);
        $this->assertSame('a@ejemplo.com', $rows[0]['email']);
        $this->assertSame([['id' => $vip->id, 'name' => 'VIP', 'color' => '#16a34a']], $rows[0]['tags']);
        $this->assertStringContainsString('/clientes/informacion/' . $c->id, $rows[0]['url']);
    }

    // ── Leads ───────────────────────────────────────────────────────────

    public function test_origen_etapa_y_responsable_del_lead(): void
    {
        $p = Pipeline::create(['name' => 'Embudo', 'channel' => Pipeline::CHANNEL_WHATSAPP, 'is_default' => true, 'is_active' => true]);
        $s1 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Nuevo', 'slug' => 'nuevo', 'order' => 1]);
        $s2 = PipelineStage::create(['pipeline_id' => $p->id, 'name' => 'Cotizado', 'slug' => 'cotizado', 'order' => 2]);
        $u = $this->makeUser();

        $wa = $this->lead(['source' => 'whatsapp', 'pipeline_stage_id' => $s2->id, 'assigned_to' => $u->id]);
        $mail = $this->lead(['source' => 'correo', 'pipeline_stage_id' => $s1->id]);
        $noStage = $this->lead(['source' => 'formulario']);

        $this->assertSame([$this->key('lead', $wa)], $this->members('leads', [['field' => 'lead.source', 'op' => 'in', 'value' => ['whatsapp']]]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $mail), $this->key('lead', $noStage)], $this->members('leads', [['field' => 'lead.source', 'op' => 'not_in', 'value' => ['whatsapp']]]));
        $this->assertSame([$this->key('lead', $wa)], $this->members('leads', [['field' => 'lead.stage', 'op' => 'in', 'value' => [$s2->id]]]));
        // "no está en" incluye a los que no tienen etapa guardada
        $this->assertEqualsCanonicalizing([$this->key('lead', $mail), $this->key('lead', $noStage)], $this->members('leads', [['field' => 'lead.stage', 'op' => 'not_in', 'value' => [$s2->id]]]));
        $this->assertSame([$this->key('lead', $wa)], $this->members('leads', [['field' => 'lead.assigned_to', 'op' => 'in', 'value' => [$u->id]]]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $mail), $this->key('lead', $noStage)], $this->members('leads', [['field' => 'lead.assigned_to', 'op' => 'unassigned']]));

        $stages = collect($this->b->options()['stages'])->pluck('label')->all();
        $this->assertSame(['Nuevo', 'Cotizado'], $stages);
    }

    public function test_abierto_cerrado_estado_y_convertido(): void
    {
        $c = $this->customer();
        $open = $this->lead(['status' => 'contactado']);
        $won = $this->lead(['status' => 'convertido', 'customer_id' => $c->id]);
        $lost = $this->lead(['status' => 'descartado']);

        $this->assertSame([$this->key('lead', $open)], $this->members('leads', [['field' => 'lead.state', 'op' => 'is', 'value' => 'open']]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $won), $this->key('lead', $lost)], $this->members('leads', [['field' => 'lead.state', 'op' => 'is', 'value' => 'closed']]));
        $this->assertSame([$this->key('lead', $lost)], $this->members('leads', [['field' => 'lead.status', 'op' => 'in', 'value' => ['descartado']]]));
        $this->assertSame([$this->key('lead', $won)], $this->members('leads', [['field' => 'lead.converted', 'op' => 'yes']]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $open), $this->key('lead', $lost)], $this->members('leads', [['field' => 'lead.converted', 'op' => 'no']]));
    }

    public function test_fechas_de_alta_y_ultima_actividad(): void
    {
        $old = $this->lead(['created_at' => now()->subDays(90), 'last_activity_at' => now()->subDays(60)]);
        $mid = $this->lead(['created_at' => now()->subDays(10), 'last_activity_at' => now()->subDays(2)]);
        $new = $this->lead(['created_at' => now()]); // sin last_activity: cuenta la fecha de alta

        $this->assertSame([$this->key('lead', $mid)], $this->members('leads', [['field' => 'created_at', 'op' => 'between', 'value' => ['from' => now()->subDays(15)->toDateString(), 'to' => now()->subDays(5)->toDateString()]]]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $mid), $this->key('lead', $new)], $this->members('leads', [['field' => 'created_at', 'op' => 'within', 'value' => 30]]));
        $this->assertSame([$this->key('lead', $old)], $this->members('leads', [['field' => 'created_at', 'op' => 'older', 'value' => 60]]));
        $this->assertSame([$this->key('lead', $old)], $this->members('leads', [['field' => 'lead.last_activity', 'op' => 'older', 'value' => 30]]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $mid), $this->key('lead', $new)], $this->members('leads', [['field' => 'lead.last_activity', 'op' => 'within', 'value' => 7]]));
    }

    public function test_tiene_correo_telefono_whatsapp_empresa_y_utm(): void
    {
        $a = $this->lead(['contact_email' => 'a@x.com', 'contact_company' => 'Aguas del Norte', 'utm_campaign' => 'verano-2026', 'utm_source' => 'google']);
        $b = $this->lead(['contact_phone' => '55 1234 5678', 'phone_normalized' => '+525512345678', 'source' => 'whatsapp']);
        $c = $this->lead(['contact_email' => '']);

        $this->assertSame([$this->key('lead', $a)], $this->members('leads', [['field' => 'has_email', 'op' => 'yes']]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $b), $this->key('lead', $c)], $this->members('leads', [['field' => 'has_email', 'op' => 'no']]));
        $this->assertSame([$this->key('lead', $b)], $this->members('leads', [['field' => 'has_phone', 'op' => 'yes']]));
        $this->assertSame([$this->key('lead', $b)], $this->members('leads', [['field' => 'lead.has_whatsapp', 'op' => 'yes']]));
        $this->assertEqualsCanonicalizing([$this->key('lead', $a), $this->key('lead', $c)], $this->members('leads', [['field' => 'lead.has_whatsapp', 'op' => 'no']]));
        $this->assertSame([$this->key('lead', $a)], $this->members('leads', [['field' => 'company', 'op' => 'contains', 'value' => 'norte']]));
        $this->assertSame([$this->key('lead', $a)], $this->members('leads', [['field' => 'lead.utm_campaign', 'op' => 'contains', 'value' => 'verano']]));
        $this->assertSame([$this->key('lead', $a)], $this->members('leads', [['field' => 'lead.utm_source', 'op' => 'contains', 'value' => 'goo']]));
    }

    public function test_coincidir_todas_vs_cualquiera_y_reglas_incompletas(): void
    {
        $vip = $this->tag('VIP');
        $a = $this->lead(['source' => 'whatsapp'], [$vip]);
        $b = $this->lead(['source' => 'whatsapp']);
        $c = $this->lead(['source' => 'correo'], [$vip]);
        $this->lead(['source' => 'correo']);

        $rules = [
            ['field' => 'lead.source', 'op' => 'in', 'value' => ['whatsapp']],
            ['field' => 'tags', 'op' => 'any', 'value' => [$vip->id]],
            ['field' => 'tags', 'op' => 'any', 'value' => []],          // incompleta: se ignora
            ['field' => 'no.existe', 'op' => 'in', 'value' => ['x']],  // desconocida: se ignora
        ];
        $this->assertSame([$this->key('lead', $a)], $this->members('leads', $rules, 'all'));
        $this->assertEqualsCanonicalizing([$this->key('lead', $a), $this->key('lead', $b), $this->key('lead', $c)], $this->members('leads', $rules, 'any'));
        $this->assertCount(2, $this->b->normalizeSpec(['entity' => 'leads', 'rules' => $rules])['rules']);
    }

    // ── Clientes ────────────────────────────────────────────────────────

    public function test_reglas_de_clientes(): void
    {
        $user = $this->makeUser();
        $mail = $this->customer(['source' => 'correo', 'email' => 'm@x.com', 'phone' => '5512345678']);
        $web = $this->customer(['source' => 'web', 'status' => 'inactive']);
        DB::table('customer_addresses')->insert(['customer_id' => $mail->id, 'city' => 'Monterrey', 'state' => 'Nuevo León', 'postal_code' => '64000', 'country' => 'México', 'is_default' => 1, 'address_line1' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([now()->subDays(3), now()->subDays(100)] as $i => $when) {
            DB::table('quotes')->insert(['quote_number' => 'COT-' . $i, 'created_by_user_id' => $user->id, 'customer_id' => $mail->id, 'guest_name' => 'x', 'status' => 'sent', 'created_at' => $when, 'updated_at' => $when]);
        }
        DB::table('quotes')->insert(['quote_number' => 'COT-9', 'created_by_user_id' => $user->id, 'customer_id' => $web->id, 'guest_name' => 'x', 'status' => 'sent', 'created_at' => now()->subDays(200), 'updated_at' => now()]);
        $order = ['contact_name' => 'x', 'contact_email' => 'x@x.com', 'contact_phone' => '1', 'shipping_address_line1' => 'x', 'shipping_city' => 'x', 'shipping_state' => 'x', 'shipping_postal_code' => '1', 'subtotal' => 0, 'tax_total' => 0, 'created_at' => now(), 'updated_at' => now()];
        DB::table('store_orders')->insert($order + ['order_number' => 'P1', 'customer_id' => $mail->id, 'total' => 3000, 'status' => 'pagado']);
        DB::table('store_orders')->insert($order + ['order_number' => 'P2', 'customer_id' => $mail->id, 'total' => 2500, 'status' => 'entregado']);
        DB::table('store_orders')->insert($order + ['order_number' => 'P3', 'customer_id' => $web->id, 'total' => 99999, 'status' => 'cancelado']);

        $k = fn ($c) => $this->key('customer', $c);
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'customer.source', 'op' => 'in', 'value' => ['correo']]]));
        $this->assertSame([$k($web)], $this->members('customers', [['field' => 'customer.status', 'op' => 'in', 'value' => ['inactive']]]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'customer.city', 'op' => 'contains', 'value' => 'monte']]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'customer.state', 'op' => 'contains', 'value' => 'León']]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'customer.quotes_count', 'op' => 'gte', 'value' => 2]]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'customer.quoted_within', 'op' => 'yes', 'value' => 30]]));
        $this->assertSame([$k($web)], $this->members('customers', [['field' => 'customer.quoted_within', 'op' => 'no', 'value' => 30]]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'customer.purchases_total', 'op' => 'gte', 'value' => 5000]]));
        $this->assertSame([$k($web)], $this->members('customers', [['field' => 'customer.purchases_total', 'op' => 'lte', 'value' => 100]]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'has_phone', 'op' => 'yes']]));
        $this->assertSame([$k($mail)], $this->members('customers', [['field' => 'has_email', 'op' => 'yes']]));

        $row = $this->b->rows(['entity' => 'customers', 'rules' => [['field' => 'has_email', 'op' => 'yes']]])->first();
        $this->assertSame('+525512345678', $row['phone']);
        $this->assertSame('MX', $row['country']);
        $this->assertSame('64000', $row['zip']);
    }

    // ── Ambos ───────────────────────────────────────────────────────────

    public function test_ambos_une_sin_repetir_por_correo_telefono_o_cliente_ligado(): void
    {
        $vip = $this->tag('VIP');
        $cust = $this->customer(['email' => 'ana@x.com', 'phone' => '55 1111 2222'], [$vip]);
        $sameEmail = $this->lead(['contact_email' => 'ANA@x.com'], [$vip]);                       // mismo correo que el cliente
        $samePhone = $this->lead(['phone_normalized' => '+525511112222'], [$vip]);                 // mismo teléfono
        $linked = $this->lead(['customer_id' => $cust->id, 'contact_email' => 'otro@x.com'], [$vip]); // ligado al cliente
        $dupA = $this->lead(['contact_email' => 'luis@x.com'], [$vip]);
        $dupB = $this->lead(['contact_email' => 'luis@x.com'], [$vip]);                            // dos leads de la misma persona
        $other = $this->lead(['contact_email' => 'eva@x.com'], [$vip]);
        $noTag = $this->customer(['email' => 'z@x.com']);

        $rows = $this->b->rows(['entity' => 'both', 'match' => 'all', 'rules' => [['field' => 'tags', 'op' => 'any', 'value' => [$vip->id]]]])->all();
        $keys = array_map(fn ($r) => $r['type'] . ':' . $r['id'], $rows);

        $this->assertSame('customer:' . $cust->id, $keys[0], 'Los clientes van primero');
        $this->assertEqualsCanonicalizing(['customer:' . $cust->id, 'lead:' . $dupB->id, 'lead:' . $other->id], $keys);
        $this->assertSame(3, $this->b->count(['entity' => 'both', 'rules' => [['field' => 'tags', 'op' => 'any', 'value' => [$vip->id]]]]));

        // Una regla exclusiva de leads no filtra a los clientes en "todas"; en "cualquiera" no los incluye.
        $all = $this->members('both', [['field' => 'lead.source', 'op' => 'in', 'value' => ['whatsapp']]], 'all');
        $this->assertEqualsCanonicalizing(['customer:' . $cust->id, 'customer:' . $noTag->id], $all);
        $any = $this->members('both', [['field' => 'lead.source', 'op' => 'in', 'value' => ['whatsapp']]], 'any');
        $this->assertSame([], $any);
    }

    // ── Customer Match ──────────────────────────────────────────────────

    public function test_normalizacion_y_hash_customer_match(): void
    {
        $row = ['email' => '  Ana.Perez@Gmail.COM ', 'phone' => '+525512345678', 'first_name' => ' Ana ', 'last_name' => 'Pérez  López', 'country' => 'MX', 'zip' => '64000'];

        $this->assertSame(['ana.perez@gmail.com', '+525512345678', 'Ana', 'Pérez  López', 'MX', '64000'], AudienceBuilder::customerMatchRow($row, false));

        $hashed = AudienceBuilder::customerMatchRow($row, true);
        $this->assertSame(hash('sha256', 'ana.perez@gmail.com'), $hashed[0]);
        $this->assertSame(hash('sha256', '+525512345678'), $hashed[1]);
        $this->assertSame(hash('sha256', 'ana'), $hashed[2]);
        $this->assertSame(hash('sha256', 'pérez lópez'), $hashed[3]);
        $this->assertSame(['MX', '64000'], [$hashed[4], $hashed[5]]);

        $empty = AudienceBuilder::customerMatchRow(['email' => null, 'phone' => null, 'first_name' => '', 'last_name' => ''], true);
        $this->assertSame(['', '', '', '', '', ''], $empty);
    }
}
