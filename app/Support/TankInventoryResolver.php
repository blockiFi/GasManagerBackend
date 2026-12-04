<?php

namespace App\Support;

use App\Models\Dispenser;
use App\Models\Tank;

class TankInventoryResolver
{
    public static function tankForDispenser(Dispenser $dispenser): ?Tank
    {
        if ($dispenser->relationLoaded('Tank') || $dispenser->tank_id) {
            $dispenser->loadMissing('Tank');
        }

        return $dispenser->Tank;
    }

    public static function addLevelToTank(Tank $tank, float $kgQuantity): void
    {
        $tank->current_level = (string) ((float) $tank->current_level + $kgQuantity);
        $tank->save();
        self::syncDispenserTankMetadata($tank);
    }

    public static function deductLevelFromTank(Tank $tank, float $kgQuantity): void
    {
        $tank->prev_level = $tank->current_level;
        $current = (float) $tank->current_level;

        if ($kgQuantity > $current) {
            $tank->current_level = '0';
        } else {
            $tank->current_level = (string) ($current - $kgQuantity);
        }

        $tank->save();
        self::syncDispenserTankMetadata($tank);
    }

    public static function addLevelForDispenser(Dispenser $dispenser, float $kgQuantity): void
    {
        $tank = self::tankForDispenser($dispenser);
        if (! $tank) {
            return;
        }

        self::addLevelToTank($tank, $kgQuantity);
    }

    public static function deductLevelForDispenser(Dispenser $dispenser, float $kgQuantity): void
    {
        $tank = self::tankForDispenser($dispenser);
        if (! $tank) {
            return;
        }

        self::deductLevelFromTank($tank, $kgQuantity);
    }

    /**
     * Copy non-level tank metadata onto linked dispensers (capacity, empty_sale).
     */
    public static function syncDispenserTankMetadata(Tank $tank): void
    {
        Dispenser::query()
            ->where('tank_id', $tank->id)
            ->update([
                'capacity' => $tank->capacity,
                'empty_sale' => $tank->empty_sale,
            ]);
    }

    public static function emptySaleEnabled(Dispenser $dispenser): bool
    {
        $tank = self::tankForDispenser($dispenser);
        if ($tank) {
            return (string) $tank->empty_sale === 'true';
        }

        return (string) ($dispenser->empty_sale ?? 'false') === 'true';
    }
}
