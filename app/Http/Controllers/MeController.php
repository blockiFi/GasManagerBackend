<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Business_User;
use App\Services\PermissionService;
use Auth;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissionService,
    ) {}

    public function permissions(Request $request)
    {
        $business = $this->resolveBusiness($request);
        if (! $business) {
            return response()->json([
                'code' => 404,
                'errors' => ['Business not found.'],
            ], 404);
        }

        if ($denied = $this->denyUnlessCanAccessBusiness($this->requestWithBusinessId($request, $business))) {
            return $denied;
        }

        $payload = $this->permissionService->forUser(Auth::user(), $business->id);

        return response()->json([
            'code' => 200,
            'data' => $payload,
        ], 200);
    }

    private function resolveBusiness(Request $request): ?Business
    {
        if ($request->filled('business_id')) {
            return Business::find($request->business_id);
        }

        $membership = Business_User::query()
            ->where('user_id', '=', Auth::user()->id)
            ->first();

        if (! $membership) {
            return null;
        }

        return Business::find($membership->business_id);
    }

    private function requestWithBusinessId(Request $request, Business $business): Request
    {
        $request->merge(['business_id' => (string) $business->id]);

        return $request;
    }
}
