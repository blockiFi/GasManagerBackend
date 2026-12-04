<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Business_User;
use App\Models\BusinessUserRole;
use App\Models\Dispenser;
use App\Models\Location;
use App\Models\Price;
use App\Models\Sale;
use App\Models\Supply;
use App\Models\User;
use App\Services\RoleSeederService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesTankLinkedDispenser;
use Tests\TestCase;

class ResetDispenserTest extends TestCase
{
    use CreatesTankLinkedDispenser;
    use RefreshDatabase;

    /**
     * @return array{0: Business, 1: Location, 2: Dispenser, 3: Supply, 4: Price, 5: User}
     */
    private function seedTenantForAddSale(): array
    {
        $owner = User::factory()->create();

        $business = new Business;
        $business->name = 'Test Biz';
        $business->address = 'Addr';
        $business->owner_id = (string) $owner->id;
        $business->is_active = true;
        $business->save();

        $location = new Location;
        $location->name = 'Loc';
        $location->address = 'LAddr';
        $location->business_id = (string) $business->id;
        $location->manager_id = (string) $owner->id;
        $location->save();

        $dispenser = new Dispenser;
        $dispenser->business_id = (string) $business->id;
        $dispenser->location_id = (string) $location->id;
        $dispenser->name = 'D1';
        $dispenser->capacity = '1000';
        $dispenser->empty_sale = 'false';
        $dispenser->save();

        $tank = $this->linkDispenserToTank($dispenser, [
            'current_level' => '40',
            'prev_level' => '50',
        ]);

        $supply = new Supply;
        $supply->business_id = (string) $business->id;
        $supply->location_id = (string) $location->id;
        $supply->tank_id = (string) $tank->id;
        $supply->dispenser_id = (string) $dispenser->id;
        $supply->quantity = '100';
        $supply->amount = '10000';
        $supply->supplier_id = '1';
        $supply->recieved_by = (string) $owner->id;
        $supply->purchased_at = '2024-01-01';
        $supply->delivered_at = '2024-01-02';
        $supply->available_quantity = 100;
        $supply->prev_quantity = 100;
        $supply->sold = 0;
        $supply->excess_kg = 0;
        $supply->profit = 0;
        $supply->save();

        $price = new Price;
        $price->business_id = (string) $business->id;
        $price->location_id = (string) $location->id;
        $price->price = '50';
        $price->active = 'true';
        $price->set_by = (string) $owner->id;
        $price->save();

        return [$business, $location, $dispenser, $supply, $price, $owner];
    }

    private function addSale(
        Business $business,
        Location $location,
        Dispenser $dispenser,
        User $user,
        array $overrides = []
    ): void {
        Sanctum::actingAs($user);

        $payload = array_merge([
            'business_id' => (string) $business->id,
            'location_id' => (string) $location->id,
            'dispenser_id' => (string) $dispenser->id,
            'opening_sales' => '0',
            'closing_sales' => '500',
            'opening_kg' => '0',
            'closing_kg' => '10',
            'sales_date' => '2026-04-20',
        ], $overrides);

        $this->postJson('/api/business/location/add_sales', $payload)->assertOk();
    }

    public function test_second_sale_inherits_previous_closing_when_not_reset(): void
    {
        [$business, $location, $dispenser, , , $owner] = $this->seedTenantForAddSale();

        $this->addSale($business, $location, $dispenser, $owner, [
            'closing_sales' => '500',
            'closing_kg' => '10',
            'sales_date' => '2026-04-20',
        ]);

        $this->addSale($business, $location, $dispenser, $owner, [
            'opening_sales' => '999',
            'opening_kg' => '999',
            'closing_sales' => '750',
            'closing_kg' => '15',
            'sales_date' => '2026-04-21',
        ]);

        $latest = Sale::query()->orderByDesc('id')->first();
        $this->assertSame('500', $latest->opening_sales);
        $this->assertSame('10', $latest->opening_kg);
        $this->assertSame('250', $latest->amount);
        $this->assertSame('5', $latest->kg_quantity);
    }

    public function test_reset_breaks_chain_and_next_sale_uses_provided_opening(): void
    {
        [$business, $location, $dispenser, , , $owner] = $this->seedTenantForAddSale();

        $this->addSale($business, $location, $dispenser, $owner, [
            'closing_sales' => '500',
            'closing_kg' => '10',
            'sales_date' => '2026-04-20',
        ]);

        Sanctum::actingAs($owner);

        $this->postJson('/api/business/dispenser/reset', [
            'business_id' => (string) $business->id,
            'location_id' => (string) $location->id,
            'dispenser_id' => (string) $dispenser->id,
        ])->assertOk()
            ->assertJsonPath('code', 200);

        $dispenser->refresh();
        $this->assertNotNull($dispenser->meter_reset_at);

        $this->assertSame(
            0,
            Sale::query()
                ->where('dispenser_id', $dispenser->id)
                ->where('created_at', '>', $dispenser->meter_reset_at)
                ->count()
        );

        $this->addSale($business, $location, $dispenser, $owner, [
            'opening_sales' => '0',
            'opening_kg' => '0',
            'closing_sales' => '250',
            'closing_kg' => '5',
            'sales_date' => '2026-04-21',
        ]);

        $latest = Sale::query()->orderByDesc('id')->first();
        $this->assertSame('0', $latest->opening_sales);
        $this->assertSame('0', $latest->opening_kg);
        $this->assertSame('250', $latest->amount);
        $this->assertSame('5', $latest->kg_quantity);
    }

    public function test_reset_forbidden_without_capability(): void
    {
        [$business, $location, $dispenser, , , $owner] = $this->seedTenantForAddSale();

        app(RoleSeederService::class)->seedDefaultRoles($business);
        $roles = app(RoleSeederService::class)->seedDefaultRoles($business);
        $staffRole = $roles['Staff'];

        $staff = User::factory()->create();
        $membership = new Business_User;
        $membership->business_id = (string) $business->id;
        $membership->user_id = (string) $staff->id;
        $membership->save();

        BusinessUserRole::query()->create([
            'user_id' => (string) $staff->id,
            'business_id' => (string) $business->id,
            'role_id' => $staffRole->id,
            'location_id' => (string) $location->id,
        ]);

        Sanctum::actingAs($staff);

        $this->postJson('/api/business/dispenser/reset', [
            'business_id' => (string) $business->id,
            'location_id' => (string) $location->id,
            'dispenser_id' => (string) $dispenser->id,
        ])->assertStatus(403);

        $dispenser->refresh();
        $this->assertNull($dispenser->meter_reset_at);
    }
}
