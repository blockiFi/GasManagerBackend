<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Business;
use App\Models\Location;
use App\Models\Dispenser;
use App\Models\Sale;
use App\Models\Tank;
use App\Support\TankInventoryResolver;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Validator;
use Auth;
class DispenserController extends Controller
{
    //
    public function updateDispenserSaleSettings(Request $request){
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'dispenser_id' => 'required|exists:dispensers,id',
        ]);

      if ($validator->fails()) {

           
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();
            return response()->json($response ,400);
      }
        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }

      $dispenser = Dispenser::find($request->dispenser_id);
      if($dispenser->business_id == $request->business_id && $dispenser->location_id == $request->location_id){
        if($dispenser->empty_sale == "true"){
            $dispenser->empty_sale = "false";
        }else{
            $dispenser->empty_sale = "true";
        }
        $dispenser->save();
        $response['message'] = 'Dispenser Sales Setting Updated Successfully';
        return response()->json($response ,200);
      }
      $response['errors'] = ['Dispenser does not belong to this business'];
      return response()->json($response ,400);
    }
    public function AddDispenser(Request $request){
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'name' => 'required|string|max:255',
            'tank_id' => 'required|exists:tanks,id',
        ]);

      if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();
            return response()->json($response ,400);
      }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }

      $business = Auth::user()->Business()->with('Business')->first()['Business'];
      $location = Location::find($request->location_id);
      $tank = Tank::find($request->tank_id);

      if (! $tank
          || (string) $tank->business_id !== (string) $business->id
          || (string) $tank->location_id !== (string) $request->location_id) {
            $response['code'] = 400;
            $response['errors'] = ['Selected tank is not available at this location.'];
            return response()->json($response ,400);
      }

      if($location->business_id == $business->id){
        $dispenser = new Dispenser;
        $dispenser->name = trim((string) $request->name);
        $dispenser->business_id = $business->id;
        $dispenser->location_id = $request->location_id;
        $dispenser->tank_id = $tank->id;
        $dispenser->capacity = $tank->capacity;
        $dispenser->empty_sale = $tank->empty_sale ?? 'false';
        $dispenser->active = '1';
        $dispenser->save();
        $response['data'] = $this->getDispensers($request->location_id);
        $response['message'] = "Dispenser Added Successfully";
        return response()->json($response ,200); 
      }else{
            $response['code'] = 400;
            $response['errors'] = ['location selected not under this business'];
            return response()->json($response ,400);
      }
    }
    public function getLocationDispensers(Request $request){
        $validator = Validator::make($request->all(), [
            "business_id" => "required|exists:businesses,id",
            "location_id" => "required|exists:locations,id"
      ]);

      if ($validator->fails()) {

           
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();
            return response()->json($response ,400);
      }
        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }
        $response['data'] = $this->getDispensers($request->location_id);
        return response()->json($response ,200); 
    }
    public function getDispensers($location_id){
        return Dispenser::where([['location_id' , '=' , $location_id ] , ['active' , '=' , '1']])->with(['Tank', 'Sales' ,'Sales.Price'])->get();
    }
    public function setDispenserActive(Request $request){
        $validator = Validator::make($request->all(), [
            "dispenser_id" => "required|exists:dispensers,id",
            "business_id" => "required|exists:businesses,id",
            "active" => "required|in:0,1",
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();
            return response()->json($response, 400);
        }

        $business = Auth::user()->Business()->with('Business')->first()['Business'];
        if ((string) $business->id !== (string) $request->business_id) {
            $response['errors'] = ['Business mismatch'];
            return response()->json($response, 403);
        }

        $dispenser = Dispenser::find($request->dispenser_id);
        if (!$dispenser || (string) $dispenser->business_id !== (string) $business->id) {
            $response['errors'] = ['Dispenser not business dispenser'];
            return response()->json($response, 400);
        }

        $dispenser->active = $request->active == 1 || $request->active === '1' ? '1' : '0';
        $dispenser->save();
        $response['message'] = $dispenser->active === '1' ? 'Dispenser activated' : 'Dispenser deactivated';
        return response()->json($response, 200);
    }

    public function resetDispenser(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'dispenser_id' => 'required|exists:dispensers,id',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }
        if ($denied = $this->denyUnlessHasCapability($request, 'sales.reset_dispenser')) {
            return $denied;
        }

        $dispenser = Dispenser::query()
            ->where('id', $request->dispenser_id)
            ->where('business_id', $request->business_id)
            ->where('location_id', $request->location_id)
            ->first();

        if (! $dispenser) {
            return response()->json([
                'code' => 404,
                'errors' => ['Dispenser not found for this location.'],
            ], 404);
        }

        $latestSaleCreatedAt = Sale::query()
            ->where('dispenser_id', $dispenser->id)
            ->max('created_at');

        $dispenser->meter_reset_at = $latestSaleCreatedAt
            ? Carbon::parse($latestSaleCreatedAt)
            : Carbon::now();
        $dispenser->save();

        Log::info('Dispenser meter reset', [
            'dispenser_id' => $dispenser->id,
            'business_id' => $dispenser->business_id,
            'location_id' => $dispenser->location_id,
            'user_id' => Auth::user()?->id,
            'meter_reset_at' => $dispenser->meter_reset_at,
        ]);

        return response()->json([
            'code' => 200,
            'message' => 'Dispenser meter reset. The next sale will require fresh opening and closing readings.',
            'data' => $dispenser->fresh(),
        ], 200);
    }

    public function UpdateDispenser(Request $request){
        $validator = Validator::make($request->all(), [
            "dispenser_id" => "required|exists:dispensers,id",
            'name' => 'required'
      ]);

      if ($validator->fails()) {

           
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();
            return response()->json($response ,400);
      }
        $business = Auth::user()->Business()->with('Business')->first()['Business'];
        $dispenser = Dispenser::find($request->dispenser_id);
        if($dispenser->business_id == $business->id) {
            $dispenser->name = $request->name;
            $dispenser->save();
            $response['message'] = 'Dispenser Updated Successfully';
            return response()->json($response ,200);
        }
        $response['errors'] = ['Dispenser not business dispenser'];
        return response()->json($response ,400);
    }

    public function updateTank(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'tank_id' => 'nullable|exists:tanks,id',
            'dispenser_id' => 'nullable|exists:dispensers,id',
            'tank_name' => 'nullable|string|max:255',
            'name' => 'nullable|string|max:255',
            'capacity' => 'nullable|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }

        $tank = null;
        if ($request->filled('tank_id')) {
            $tank = Tank::find($request->tank_id);
        } elseif ($request->filled('dispenser_id')) {
            $dispenser = Dispenser::with('Tank')->find($request->dispenser_id);
            $tank = $dispenser?->Tank;
        }

        if (! $tank
            || (string) $tank->business_id !== (string) $request->business_id
            || (string) $tank->location_id !== (string) $request->location_id) {
            return response()->json([
                'code' => 400,
                'errors' => ['Tank not found for this location.'],
            ], 400);
        }

        $newName = $request->filled('name')
            ? trim((string) $request->name)
            : ($request->filled('tank_name') ? trim((string) $request->tank_name) : null);

        if ($newName !== null && $newName !== '') {
            $tank->name = $newName;
        }

        if ($request->filled('capacity')) {
            $newCapacity = (float) $request->capacity;
            $currentLevel = (float) $tank->current_level;
            if ($newCapacity < $currentLevel) {
                return response()->json([
                    'code' => 400,
                    'errors' => ['Capacity cannot be less than the current tank level ('.$currentLevel.' kg).'],
                ], 400);
            }
            $tank->capacity = (string) $newCapacity;
        }

        $tank->save();

        Dispenser::query()
            ->where('tank_id', $tank->id)
            ->update([
                'capacity' => $tank->capacity,
            ]);

        return response()->json([
            'code' => 200,
            'message' => 'Tank updated successfully.',
            'data' => $tank->fresh(),
        ], 200);
    }

    public function updateTankSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'tank_id' => 'nullable|exists:tanks,id',
            'dispenser_id' => 'nullable|exists:dispensers,id',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusinessAndLocation($request)) {
            return $denied;
        }

        $tank = null;
        if ($request->filled('tank_id')) {
            $tank = Tank::find($request->tank_id);
        } elseif ($request->filled('dispenser_id')) {
            $dispenser = Dispenser::with('Tank')->find($request->dispenser_id);
            $tank = $dispenser?->Tank;
        }

        if (! $tank
            || (string) $tank->business_id !== (string) $request->business_id
            || (string) $tank->location_id !== (string) $request->location_id) {
            return response()->json([
                'code' => 400,
                'errors' => ['Tank not found for this location.'],
            ], 400);
        }

        $tank->empty_sale = $tank->empty_sale === 'true' ? 'false' : 'true';
        $tank->save();

        Dispenser::query()
            ->where('tank_id', $tank->id)
            ->update(['empty_sale' => $tank->empty_sale]);

        return response()->json([
            'code' => 200,
            'message' => 'Tank settings updated successfully.',
            'data' => $tank->fresh(),
        ], 200);
    }

    public function getAllBusinessDispensers(){
        $business = Auth::user()->Business()->with('Business')->first()['Business'];
        $dispensers = Dispenser::where('business_id' , '=' , $business->id)->with(['Location', 'Tank', 'Sales' ,'Sales.Price'])->get();
        $response['data'] = $dispensers;
        return response()->json($response ,200); 
    }
}
