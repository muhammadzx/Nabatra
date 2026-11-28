<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Tests\TestCase;

class AdminDashboardApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->artisan('migrate')->assertSuccessful();
        $this->seed(CatalogSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin', 'status' => 'active'])->save();
        return $user;
    }

    public function test_guest_and_tourist_cannot_access_admin_api(): void
    {
        $this->getJson('/api/admin/overview')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/admin/overview')->assertForbidden();
        $this->postJson('/api/admin/manage/categories', [])->assertForbidden();
    }

    public function test_inactive_admin_is_denied(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($admin)->getJson('/api/admin/overview')->assertForbidden();
    }

    public function test_admin_can_read_all_dashboard_sections(): void
    {
        $this->actingAs($this->admin());
        $this->getJson('/api/admin/overview')->assertOk()->assertJsonPath('total_users', User::count());
        foreach (['users','applications','providers','categories','destinations','services','orders','bookings','payments','invoices','refunds','compensation','earnings','settlements','penalties','objections','posts','comments','reviews','notifications'] as $tab) {
            $this->getJson('/api/admin/'.$tab.'?render=1')->assertOk()->assertJsonStructure(['data','meta','html']);
        }
    }

    public function test_admin_can_filter_and_update_users_but_not_self(): void
    {
        $admin = $this->admin();
        $tourist = User::factory()->create();
        $this->actingAs($admin)->getJson('/api/admin/users?q='.urlencode($tourist->email))->assertOk()->assertJsonPath('data.0.id', $tourist->id)->assertJsonMissingPath('data.0.password');
        $this->patchJson('/api/admin/manage/users/'.$tourist->id, ['status'=>'suspended'])->assertOk();
        $this->assertDatabaseHas('users', ['id'=>$tourist->id,'status'=>'suspended']);
        $this->patchJson('/api/admin/manage/users/'.$admin->id, ['status'=>'suspended'])->assertUnprocessable();
        $this->patchJson('/api/admin/manage/users/'.$tourist->id, ['status'=>'invalid'])->assertUnprocessable();
    }
}
