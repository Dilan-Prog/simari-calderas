<?php

namespace Tests\Feature\ServicePagesV2;

use App\Models\Role;
use App\Models\ServicePage;
use App\Models\ServicePageReview;
use App\Models\ServiceRating;
use App\Models\ServiceSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait ServicePagesFixtures
{
    private User $admin;

    private function login(string $role = 'Administrador'): User
    {
        $r = Role::firstOrCreate(['name_role' => $role], ['name_role_es' => $role]);
        $u = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => $role, 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => $r->name_role === 'Administrador' ? 'XAXX010101000' : 'XEXX010101000', 'role_id' => $r->id,
        ]);
        $this->actingAs($u);

        return $u;
    }

    private function page(string $slug, array $over = []): ServicePage
    {
        return ServicePage::create($over + ['name' => ucfirst($slug), 'slug' => $slug, 'page_type' => 'service', 'is_active' => true, 'currency' => 'MXN', 'show_price' => false, 'sort_order' => 1])->fresh();
    }

    private function review(?ServicePage $p, array $over = []): ServicePageReview
    {
        return ServicePageReview::create($over + ['service_page_id' => $p?->id, 'customer_name' => 'Ana', 'rating' => 5, 'comment' => 'Bien', 'is_visible' => true, 'is_verified' => true, 'sort_order' => 0, 'source' => 'manual', 'review_date' => '2026-12-01']);
    }

    private function rating(?ServicePage $p, array $over = []): ServiceRating
    {
        $u = auth()->id() ?? $this->login()->id;
        $report = DB::table('service_reports')->insertGetId([
            'report_number' => 'SR-' . uniqid(), 'created_by_user_id' => $u, 'assigned_user_id' => $u, 'customer_name' => 'C', 'service_type' => 'cleaning',
            'service_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ServiceRating::create($over + ['service_report_id' => $report, 'service_page_id' => $p?->id, 'customer_name' => 'Luis', 'rating' => 4, 'card_label' => 'Bueno', 'comment' => 'Puntuales', 'status' => 'submitted', 'submitted_at' => now()]);
    }

    private function block(ServicePage $p, array $config = [], string $view = 'frontend.shop.home.sections.rating-reviews'): string
    {
        $s = new ServiceSection(['type' => 'rating_reviews', 'title' => null, 'config' => $config, 'is_active' => true]);
        $s->id = 1;

        return view($view, ['section' => $s, 'servicePage' => $p->fresh(), 'previewMode' => false])->render();
    }

    private function body(array $over = []): array
    {
        return $over + ['name' => 'Limpieza', 'slug' => 'limpieza', 'page_type' => 'service', 'parent_id' => '', 'sort_order' => '1', 'currency' => 'MXN', 'price' => '', 'show_price' => '0', 'is_active' => '1', 'rating_source' => 'auto'];
    }
}
