<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Dispenser;
use App\Models\Location;
use App\Models\Price;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesTankLinkedDispenser;
use Tests\TestCase;

class UnlimitedSupplyTest extends TestCase
{
    use CreatesTankLinkedDispenser;
    use RefreshDatabase;

    /**
     * @return array{0: Business, 1: Location, 2: Dispenser, 3: Supply, 4: Price, 5: User, 6: Tank}
     */
    private function seedUnlimitedSupply(): array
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
        $supply->unlimited = true;
        $supply->unit_cost = '40';
        $supply->quantity = '0';
        $supply->amount = '0';
        $supply->supplier_id = '1';
        $supply->recieved_by = (string) $owner->id;
        $supply->purchased_at = '2024-01-01';
        $supply->delivered_at = '2024-01-02';
        $supply->available_quantity = 0;
        $supply->prev_quantity = 0;
        $supply->supplied = true;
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

        return [$business, $location, $dispenser, $supply, $price, $owner, $tank];
    }

    public function test_unlimited_supply_stays_open_after_sale(): void
    {
        [$business, $location, $dispenser, $supply, , $owner, $tank] = $this->seedUnlimitedSupply();

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/business/location/add_sales', [
            'business_id' => (string) $business->id,
            'location_id' => (string) $location->id,
            'dispenser_id' => (string) $dispenser->id,
            'opening_sales' => '0',
            'closing_sales' => '500',
            'opening_kg' => '0',
            'closing_kg' => '10',
            'sales_date' => '2026-04-20',
        ]);

        $response->assertOk();

        $supply->refresh();
        $this->assertSame(0, (int) $supply->sold);
        $this->assertSame(0, (int) $supply->available_quantity);
        $this->assertSame(100.0, (float) $supply->profit);

        $tank->refresh();
        $this->assertSame('30', $tank->current_level);
    }

    public function test_unlimited_supply_closes_only_when_user_closes(): void
    {
        [$business, $location, $dispenser, $supply, , $owner] = $this->seedUnlimitedSupply();

        Sanctum::actingAs($owner);

        $this->postJson('/api/business/location/add_sales', [
            'business_id' => (string) $business->id,
            'location_id' => (string) $location->id,
            'dispenser_id' => (string) $dispenser->id,
            'opening_sales' => '0',
            'closing_sales' => '500',
            'opening_kg' => '0',
            'closing_kg' => '10',
            'sales_date' => '2026-04-20',
        ])->assertOk();

        $close = $this->postJson('/api/business/supply/close_business_supply', [
            'business_id' => (string) $business->id,
            'supply_id' => (string) $supply->id,
            'location_id' => (string) $location->id,
        ]);

        $close->assertOk();

        $supply->refresh();
        $this->assertSame(1, (int) $supply->sold);
        $this->assertSame('10', $supply->quantity);
        $this->assertSame('400', $supply->amount);
        $this->assertSame(100.0, (float) $supply->profit);
    }
}
