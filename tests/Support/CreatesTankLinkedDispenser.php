<?php

namespace Tests\Support;

use App\Models\Dispenser;
use App\Models\Tank;

trait CreatesTankLinkedDispenser
{
    /**
     * @param  array<string, mixed>  $tankOverrides
     */
    protected function linkDispenserToTank(Dispenser $dispenser, array $tankOverrides = []): Tank
    {
        $tank = Tank::create(array_merge([
            'business_id' => (string) $dispenser->business_id,
            'location_id' => (string) $dispenser->location_id,
            'name' => 'Tank 1',
            'capacity' => (string) ($dispenser->capacity ?? '1000'),
            'current_level' => '100',
            'prev_level' => '100',
            'empty_sale' => 'false',
            'active' => '1',
        ], $tankOverrides));

        $dispenser->tank_id = $tank->id;
        $dispenser->save();

        return $tank;
    }
}
