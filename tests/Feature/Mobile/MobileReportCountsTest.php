<?php

namespace Tests\Feature\Mobile;

use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/mobile/v1/reportes: meta.counts por estatus (chips de la app) y
 * filtro opcional ?status=.
 */
class MobileReportCountsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/mobile/v1';

    private function tech(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Tecnico'], ['name_role_es' => 'Tecnico']);
        $perm = Permission::firstOrCreate(
            ['code' => 'service-reports.view'],
            ['name' => 'service-reports view', 'module' => 'service-reports', 'action' => 'view']
        );
        $role->permissions()->syncWithoutDetaching([$perm->id]);

        return User::create([
            'first_name' => 'Staff', 'last_name' => 'Movil', 'position' => 'Tecnico', 'phone' => '5555555555',
            'email' => 'staff-' . uniqid() . '@example.com', 'password' => 'secret-123',
            'status' => 'active', 'rfc' => 'XAXX' . random_int(100000, 999999) . 'AB1', 'role_id' => $role->id,
        ]);
    }

    private function headersFor(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('test-device', ['mobile'])->plainTextToken];
    }

    private function report(User $tech, string $status, string $company = 'Norte SA'): ServiceReport
    {
        static $n = 0;
        $n++;

        return ServiceReport::create([
            'report_number' => 'RS-CNT-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT) . substr(uniqid(), -4),
            'created_by_user_id' => $tech->id, 'assigned_user_id' => $tech->id,
            'customer_name' => 'Planta', 'customer_company' => $company,
            'service_type' => 'maintenance_preventive', 'status' => $status,
            'service_date' => now()->toDateString(), 'current_step' => 1,
        ]);
    }

    public function test_counts_cover_all_pages_and_respect_search(): void
    {
        $tech = $this->tech();
        $headers = $this->headersFor($tech);
        foreach (['draft', 'draft', 'in_progress', 'completed', 'signed', 'signed', 'signed'] as $s) {
            $this->report($tech, $s);
        }
        $this->report($tech, 'signed', 'Lunar Hotel');

        // per_page=2: los conteos son del total, no de la página.
        $this->getJson(self::BASE . '/reportes?per_page=2', $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 8)
            ->assertJsonPath('meta.counts', ['all' => 8, 'draft' => 2, 'in_progress' => 1, 'completed' => 1, 'signed' => 4]);

        $this->getJson(self::BASE . '/reportes?search=Lunar', $headers)
            ->assertOk()
            ->assertJsonPath('meta.counts', ['all' => 1, 'draft' => 0, 'in_progress' => 0, 'completed' => 0, 'signed' => 1]);
    }

    public function test_status_filter_paginates_server_side_and_keeps_counts(): void
    {
        $tech = $this->tech();
        $headers = $this->headersFor($tech);
        foreach (['draft', 'signed', 'signed', 'signed'] as $s) {
            $this->report($tech, $s);
        }

        $res = $this->getJson(self::BASE . '/reportes?status=signed&per_page=2', $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.counts.all', 4)
            ->assertJsonPath('meta.counts.signed', 3);
        foreach ($res->json('data') as $row) {
            $this->assertSame('signed', $row['status']);
        }

        $this->getJson(self::BASE . '/reportes?status=otro', $headers)->assertStatus(422);
    }
}
