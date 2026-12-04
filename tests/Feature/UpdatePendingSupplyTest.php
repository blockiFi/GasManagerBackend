<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\Supply;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UpdatePendingSupplyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Business, 1: Location, 2: Tank, 3: Supply, 4: User} */
    private function seedPendingSupply(User $owner): array
    {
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

        $tank = Tank::create([
            'business_id' => (string) $business->id,
            'location_id' => (string) $location->id,
            'name' => 'Tank 1',
            'capacity' => '1000',
            'current_level' => '100',
            'prev_level' => '100',
            'empty_sale' => 'false',
            'active' => '1',
        ]);

        $supply = new Supply;
        $supply->business_id = (string) $business->id;
        $supply->location_id = (string) $location->id;
        $supply->tank_id = (string) $tank->id;
        $supply->dispenser_id = null;
        $supply->quantity = '100';
        $supply->amount = '10000';
        $supply->supplier_id = '1';
        $supply->recieved_by = '';
        $supply->purchased_at = '2024-01-01';
        $supply->delivered_at = '';
        $supply->supplied = false;
        $supply->available_quantity = 100;
        $supply->prev_quantity = 0;
        $supply->sold = 0;
        $supply->excess_kg = 0;
        $supply->profit = 0;
        $supply->save();

        return [$business, $location, $tank, $supply, $owner];
    }

    public function test_owner_can_update_pending_supply(): void
    {
        $owner = User::factory()->create();
        [$business, $location, $tank, $supply] = $this->seedPendingSupply($owner);

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/business/supply/update_business_supply', [
            'business_id' => (string) $business->id,
            'supply_id' => $supply->id,
            'location_id' => (string) $location->id,
            'tank_id' => (string) $tank->id,
            'supplier_id' => '2',
            'quantity' => '250',
            'amount' => '27500',
            'purchased_at' => '2024-02-01',
            'note' => 'Updated order',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 200);

        $supply->refresh();
        $this->assertSame('250', $supply->quantity);
        $this->assertSame(250, (int) $supply->available_quantity);
        $this->assertSame('27500', $supply->amount);
        $this->assertSame('2', (string) $supply->supplier_id);
        $this->assertSame('Updated order', $supply->note);
        $this->assertFalse((bool) $supply->supplied);
    }

    public function test_cannot_update_delivered_supply(): void
    {
        $owner = User::factory()->create();
        [$business, $location, $tank, $supply] = $this->seedPendingSupply($owner);
        $supply->supplied = true;
        $supply->delivered_at = '2024-01-02';
        $supply->save();

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/business/supply/update_business_supply', [
            'business_id' => (string) $business->id,
            'supply_id' => $supply->id,
            'location_id' => (string) $location->id,
            'tank_id' => (string) $tank->id,
            'supplier_id' => '1',
            'quantity' => '200',
            'amount' => '20000',
        ]);

        $response->assertStatus(400)
            ->assertJsonPath('errors.0', 'Only pending supplies can be edited.');
    }
}
