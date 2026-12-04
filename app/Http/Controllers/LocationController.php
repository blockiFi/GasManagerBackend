<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Auth;
use Validator;
use App\Models\Business;
use App\Models\Location;
use App\Models\Business_User;
use App\Models\Price;
use App\Models\Subscription;
use App\Services\SubscriptionService;

class LocationController extends Controller
{
    public function getBusinessLocations(Request $request, $withDispenser = '')
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
            return $denied;
        }

        $business = Business::find($request->business_id);

        if ($withDispenser == 'price') {
            $locations = Location::where('business_id', '=', $request->business_id)->get();
            foreach ($locations as $key => $location) {
                $price = Price::where([['location_id', '=', $location->id], ['active', '=', 'true']])->first();
                if ($price) {
                    $locations[$key]['active_price'] = $price->price;
                } else {
                    $locations[$key]['active_price'] = 0;
                }
            }
            $business['locations'] = $locations;
            $response['data'] = $business;

            return response()->json($response, 200);
        }
        if (Auth::user()->id == $business->owner_id) {
            $locations = Location::where('business_id', '=', $business->id)->with(['Manager', 'Dispensers'])->get();
            $allowedIds = app(SubscriptionService::class)->allowedLocationIds($business);
            foreach ($locations as $key => $location) {
                $locations[$key]['locked'] = ! in_array((string) $location->id, $allowedIds, true);
            }
            $business['locations'] = $locations;
            $response['data'] = $business;
        } else {
            $accessibleIds = $this->businessAuth()->userAccessibleLocationIds(Auth::user(), $business->id);
            $query = Location::where('business_id', '=', $business->id)->with(['Manager', 'Dispensers']);
            if ($accessibleIds !== null) {
                $query->whereIn('id', $accessibleIds);
            }
            $business['locations'] = $query->get();
            $response['data'] = $business;
        }

        return response()->json($response, 200);
    }

    public function getBusinessLocationsWithPrice(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
            return $denied;
        }

        $business = Business::find($request->business_id);
        $locations = Location::where('business_id', '=', $request->business_id)->get();
        foreach ($locations as $key => $location) {
            $price = Price::where([['location_id', '=', $location->id], ['active', '=', 'true']])->first();
            if ($price) {
                $locations[$key]['active_price'] = $price->price;
            } else {
                $locations[$key]['active_price'] = 0;
            }
        }
        $business['locations'] = $locations;

        return response()->json(['data' => $business], 200);
    }

    public function addBusinessLocation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'name' => 'required',
            'address' => 'required',
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        $isWithTheBusiness = Business_User::where([['business_id', '=', $request->business_id], ['user_id', '=', $request->user_id]])->first();
        if ($isWithTheBusiness) {
            $business = Business::find($request->business_id);
            $subscription = $business?->subscription;
            if (! $subscription) {
                $subscription = Subscription::query()->where('business_id', '=', $request->business_id)->first();
            }

            $locationCount = Location::where('business_id', '=', $request->business_id)->count();
            $maxLocations = $subscription?->planMaxLocations();

            if ($subscription && $subscription->hasAccess() && $maxLocations !== null && $locationCount >= $maxLocations) {
                return response()->json([
                    'code' => 403,
                    'errors' => ['Your current plan allows a maximum of '.$maxLocations.' location(s). Please upgrade your subscription to add more locations.'],
                ], 403);
            }

            $location = new Location;
            $location->name = $request->name;
            $location->address = $request->address;
            $location->business_id = $request->business_id;
            $location->manager_id = $request->user_id;

            $location->save();

            $response['data'] = $this->getLocations($request->business_id);
            $response['message'] = 'Location Added Successfully';

            return response()->json($response, 200);
        } else {
            $response['code'] = 400;
            $response['errors'] = ['selected user not with the Business'];

            return response()->json($response, 400);
        }
    }

    public function updateBusinessLocation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'id' => 'required|exists:locations',
            'name' => 'required',
            'address' => 'required',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }

        $location = Location::find($request->id);
        if (! $location || (string) $location->business_id !== (string) $request->business_id) {
            return response()->json(['code' => 400, 'errors' => ['Location not found for this business.']], 400);
        }

        $location->name = $request->name;
        $location->address = $request->address;
        $location->save();
        $response['data'] = $location;
        $response['message'] = 'Location Updates Successfully';

        return response()->json($response, 200);
    }

    public function changeManager(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'location_id' => 'required|exists:locations,id',
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }
        $usersBusiness = Business_User::where([['user_id', '=', $request->user_id], ['business_id', '=', $request->business_id]])->get();
        if (count($usersBusiness) > 0) {
            $location = Location::find($request->location_id);
            if (! $location || (string) $location->business_id !== (string) $request->business_id) {
                return response()->json(['code' => 400, 'errors' => ['Location not found for this business.']], 400);
            }
            $location->manager_id = $request->user_id;
            $location->save();
            $response['message'] = 'Manager Changed Successfully';

            return response()->json($response, 200);
        }
        $response['errors'] = ['User does not belong to this business'];

        return response()->json($response, 400);
    }

    public function getLocations($business_id)
    {
        $business = Business::where('id', $business_id)->with(['Locations', 'Locations.Manager'])->first();

        return $business;
    }
}
