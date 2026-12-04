<?php

use App\Models\Dispenser;
use App\Models\Tank;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dispensers', 'tank_id')) {
            Schema::table('dispensers', function (Blueprint $table) {
                $table->unsignedBigInteger('tank_id')->nullable()->after('location_id');
            });
        }

        Dispenser::query()
            ->whereNull('tank_id')
            ->orderBy('id')
            ->each(function (Dispenser $dispenser) {
                $name = $dispenser->tank_name;
                if (! is_string($name) || trim($name) === '') {
                    $name = $dispenser->name;
                }

                $tank = Tank::create([
                    'business_id' => $dispenser->business_id,
                    'location_id' => $dispenser->location_id,
                    'name' => trim((string) $name),
                    'capacity' => $dispenser->capacity,
                    'current_level' => $dispenser->current_level ?? '0',
                    'prev_level' => $dispenser->prev_level ?? '0',
                    'empty_sale' => $dispenser->empty_sale ?? 'false',
                    'active' => $dispenser->active ?? '1',
                ]);

                $dispenser->tank_id = $tank->id;
                $dispenser->save();
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('dispensers', 'tank_id')) {
            Schema::table('dispensers', function (Blueprint $table) {
                $table->dropColumn('tank_id');
            });
        }
    }
};
