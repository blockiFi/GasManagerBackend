<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Business;
use App\Models\Business_User;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPlatformTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $role = AdminUser::ROLE_SUPERADMIN): AdminUser
    {
        return AdminUser::query()->create([
            'name' => 'Platform Admin',
            'email' => 'admin@test.local',
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function seedBusinessWithOwner(): array
    {
        $owner = User::factory()->create();
        $business = new Business;
        $business->name = 'Test Biz';
        $business->address = 'Addr';
        $business->owner_id = (string) $owner->id;
        $business->is_active = true;
        $business->save();

        $membership = new Business_User;
        $membership->business_id = (string) $business->id;
        $membership->user_id = (string) $owner->id;
        $membership->save();

        return [$owner, $business];
    }

    public function test_admin_can_login_and_access_dashboard(): void
    {
        $this->createAdmin();

        $login = $this->postJson('/api/admin/login', [
            'email' => 'admin@test.local',
            'password' => 'password123',
        ]);

        $login->assertOk()->assertJsonPath('code', 200);
        $token = $login->json('token');
        $this->assertNotEmpty($token);

        $dashboard = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/dashboard');

        $dashboard->assertOk()->assertJsonPath('code', 200);
    }

    public function test_tenant_token_cannot_access_admin_routes(): void
    {
        [$owner] = $this->seedBusinessWithOwner();
        $tenantToken = $owner->createToken('tenant')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$tenantToken)
            ->getJson('/api/admin/dashboard')
            ->assertUnauthorized();
    }

    public function test_admin_can_suspend_and_activate_business(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, [], 'admin');

        [, $business] = $this->seedBusinessWithOwner();

        $this->postJson("/api/admin/businesses/{$business->id}/suspend", ['reason' => 'Test'])
            ->assertOk();

        $business->refresh();
        $this->assertFalse($business->is_active);
        $this->assertNotNull($business->suspended_at);

        $this->postJson("/api/admin/businesses/{$business->id}/activate")
            ->assertOk();

        $business->refresh();
        $this->assertTrue($business->is_active);
        $this->assertNull($business->suspended_at);
    }

    public function test_admin_can_update_subscription_plan(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, [], 'admin');

        [, $business] = $this->seedBusinessWithOwner();

        $subscription = new Subscription;
        $subscription->business_id = (string) $business->id;
        $subscription->status = 'trialing';
        $subscription->save();

        $this->postJson("/api/admin/subscriptions/{$subscription->id}/plan", [
            'plan_key' => 'growth',
        ])->assertOk();

        $subscription->refresh();
        $this->assertSame('growth', $subscription->plan_key);
    }

    public function test_admin_can_impersonate_business_owner(): void
    {
        $admin = $this->createAdmin(AdminUser::ROLE_SUPPORT);
        Sanctum::actingAs($admin, [], 'admin');

        [$owner, $business] = $this->seedBusinessWithOwner();

        $response = $this->postJson('/api/admin/impersonate', [
            'business_id' => $business->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 200)
            ->assertJsonStructure(['token', 'redirect_url']);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'impersonation.start',
            'target_type' => 'user',
            'target_id' => (string) $owner->id,
        ]);
    }

    public function test_impersonation_token_bypasses_business_suspension(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, [], 'admin');

        [$owner, $business] = $this->seedBusinessWithOwner();
        $business->is_active = false;
        $business->suspended_at = now();
        $business->save();

        $impersonation = $this->postJson('/api/admin/impersonate', [
            'business_id' => $business->id,
        ])->assertOk();

        $token = $impersonation->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/business/supply/get_business_supplies', [
                'business_id' => (string) $business->id,
            ])
            ->assertOk();
    }

    public function test_analyst_cannot_suspend_business(): void
    {
        $admin = $this->createAdmin(AdminUser::ROLE_ANALYST);
        Sanctum::actingAs($admin, [], 'admin');

        [, $business] = $this->seedBusinessWithOwner();

        $this->postJson("/api/admin/businesses/{$business->id}/suspend", ['reason' => 'Test'])
            ->assertForbidden();
    }

    public function test_suspended_business_blocked_on_tenant_routes(): void
    {
        [$owner, $business] = $this->seedBusinessWithOwner();
        $business->is_active = false;
        $business->suspended_at = now();
        $business->save();

        Sanctum::actingAs($owner);

        $this->postJson('/api/business/supply/get_business_supplies', [
            'business_id' => (string) $business->id,
        ])->assertStatus(423);
    }
}
