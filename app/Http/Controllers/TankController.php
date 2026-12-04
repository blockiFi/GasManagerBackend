<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Tank;
use Auth;
use Illuminate\Http\Request;
use Validator;

class TankController extends Controller
{
    public function addTank(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'name' => 'required|string|max:255',
            'capacity' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'errors' => $validator->messages()->all(),
            ], 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }

        $location = Location::find($request->location_id);
        if ((string) $location->business_id !== (string) $request->business_id) {
            return response()->json([
                'code' => 400,
                'errors' => ['Location selected is not under this business.'],
            ], 400);
        }

        $tank = Tank::create([
            'business_id' => $request->business_id,
            'location_id' => $request->location_id,
            'name' => trim((string) $request->name),
            'capacity' => (string) $request->capacity,
            'current_level' => '0',
            'prev_level' => '0',
            'empty_sale' => 'false',
            'active' => '1',
        ]);

        return response()->json([
            'code' => 200,
            'message' => 'Tank added successfully.',
            'data' => $tank,
        ], 200);
    }

    public function getLocationTanks(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'errors' => $validator->messages()->all(),
            ], 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }

        $tanks = Tank::query()
            ->where('business_id', $request->business_id)
            ->where('location_id', $request->location_id)
            ->where('active', '1')
            ->with(['Dispensers'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'code' => 200,
            'data' => $tanks,
        ], 200);
    }
}
