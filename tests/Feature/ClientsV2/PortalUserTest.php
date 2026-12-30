<?php

namespace Tests\Feature\ClientsV2;

use App\Models\CustomerPortalRole;
use App\Models\CustomerPortalUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «+ Nuevo usuario» del portal desde la ficha de Clientes v2. */
class PortalUserTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableClientsV2();
    }

    private function data(array $over = []): array
    {
        return array_merge(['first_name' => 'Ana', 'last_name' => 'López', 'email' => 'Ana@Lacteos.mx', 'phone' => '4771112233',
            'password' => 'secreta123', 'password_confirmation' => 'secreta123'], $over);
    }

    public function test_crea_un_usuario_activo_con_un_rol_del_cliente(): void
    {
        $c = $this->makeCustomer();
        // Sin roles todavía: el diálogo ofrece los predeterminados como «n:{nombre}».
        $roles = array_keys(\App\Services\Portal\PortalRoleDefaults::definitions());
        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.clients-v2.portal-users.store', $c->id), $this->data(['role_id' => 'n:' . $roles[0]]))
            ->assertStatus(201);
        $m = CustomerPortalUser::findOrFail($r->json('id'));
        $this->assertSame('ana@lacteos.mx', $m->email);
        $this->assertSame('active', $m->status);
        $this->assertSame($c->id, (int) $m->customer_id);
        $this->assertSame($roles[0], $m->role->name);
    }

    public function test_correo_repetido_rol_ajeno_y_contrasena_corta(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer(['email' => 'titular@lacteos.mx']);
        $other = $this->makeCustomer();
        \App\Services\Portal\PortalRoleDefaults::ensureFor($c);
        \App\Services\Portal\PortalRoleDefaults::ensureFor($other);
        $mine = CustomerPortalRole::where('customer_id', $c->id)->value('id');
        $foreign = CustomerPortalRole::where('customer_id', $other->id)->value('id');

        $this->actingAs($admin)->postJson(route('admin.clients-v2.portal-users.store', $c->id), $this->data(['email' => 'titular@lacteos.mx', 'role_id' => $mine]))
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'Este correo ya está registrado.');
        $this->actingAs($admin)->postJson(route('admin.clients-v2.portal-users.store', $c->id), $this->data(['role_id' => $foreign]))
            ->assertStatus(422)->assertJsonPath('errors.role_id.0', 'Selecciona un rol válido.');
        $this->actingAs($admin)->postJson(route('admin.clients-v2.portal-users.store', $c->id), $this->data(['role_id' => $mine, 'password' => 'corta', 'password_confirmation' => 'corta']))
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertSame(0, CustomerPortalUser::where('customer_id', $c->id)->count());
    }

    public function test_la_ficha_en_editar_deja_activar_el_portal_y_poner_contrasena(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $ficha = '/admin/clientes-v2/' . $c->id . '?tab=portal';

        $this->actingAs($admin)->get($ficha . '&modo=editar')->assertOk()
            ->assertSee('data-portal-toggle', false)->assertSee('Activar portal')->assertSee('Asignar contraseña');
        $this->actingAs($admin)->get($ficha)->assertOk()->assertDontSee('data-portal-toggle', false);

        $r = $this->actingAs($admin)->patchJson(route('admin.clients.update-portal-access', $c->id), ['enabled' => true])
            ->assertOk()->assertJsonPath('portal_access', true);
        $this->assertSame($c->fresh()->updated_at->toIso8601String(), $r->json('updated_at'));
        $this->assertSame($c->updated_at->toIso8601String(), $r->json('previous_updated_at'));
        \Illuminate\Support\Facades\Notification::assertSentTo($c, \App\Notifications\CustomerPortalAccessGranted::class);

        $this->actingAs($admin)->postJson(route('admin.clients.grant-access', $c->id), ['password' => 'secreta123', 'password_confirmation' => 'secreta123'])
            ->assertOk()->assertJsonStructure(['updated_at', 'previous_updated_at']);
        $this->assertNotEmpty($c->fresh()->password_hash);
        $this->actingAs($admin)->get($ficha . '&modo=editar')->assertSee('Desactivar portal')->assertSee('Cambiar contraseña');
    }

    /** El JS arma estas rutas a mano: si cambian, «Activar» y «Cambiar contraseña» dejan de funcionar. */
    public function test_el_js_usa_las_rutas_reales_de_los_usuarios_del_portal(): void
    {
        $js = file_get_contents(public_path('js/admin/sap/clients-ficha.js'));
        foreach (['toggle' => 'PATCH', 'password' => 'PUT'] as $name => $method) {
            $suffix = \Illuminate\Support\Str::after(route('admin.clients.portal-users.' . $name, [1, 2], false), '/usuarios-portal/2');
            $this->assertStringContainsString("urlBase + '" . $suffix . "', '" . $method . "'", $js);
        }
    }

    public function test_sin_permiso_de_editar_no_crea(): void
    {
        $c = $this->makeCustomer();
        $u = $this->userWith([['clients', 'view'], ['clients-v2', 'view']]);
        $this->assertContains($this->actingAs($u)->postJson(route('admin.clients-v2.portal-users.store', $c->id), $this->data(['role_id' => 'n:x']))->status(), [302, 403]);
        $this->assertSame(0, CustomerPortalUser::count());
    }
}
