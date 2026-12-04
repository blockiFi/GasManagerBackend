<?php

namespace App\Http\Controllers\Admin;

use App\Models\Business;
use App\Models\Business_User;
use App\Models\Dispenser;
use App\Models\Location;
use App\Models\Sale;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Supply;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BusinessController extends AdminBaseController
{
    public function index(Request $request)
    {
        $q = Business::query()->with(['Owner', 'subscription']);

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if ($status === 'active') {
                $q->where('is_active', true)->whereNull('suspended_at');
            } elseif ($status === 'suspended') {
                $q->where(function ($query) {
                    $query->where('is_active', false)->orWhereNotNull('suspended_at');
                });
            }
        }

        if ($plan = $request->input('plan_key')) {
            $q->whereHas('subscription', fn ($sub) => $sub->where('plan_key', $plan));
        }

        $businesses = $q->orderByDesc('created_at')->paginate(min(50, max(10, (int) $request->input('per_page', 20))));

        return response()->json(['code' => 200, 'data' => $businesses]);
    }

    public function show(int $id)
    {
        $business = Business::with(['Owner', 'subscription', 'Locations', 'Users.User'])->find($id);
        if (! $business) {
            return response()->json(['code' => 404, 'errors' => ['Business not found.']], 404);
        }

        $businessId = (string) $business->id;

        return response()->json([
            'code' => 200,
            'data' => [
                'business' => $business,
                'stats' => [
                    'locations' => Location::where('business_id', $businessId)->count(),
                    'dispensers' => Dispenser::where('business_id', $businessId)->count(),
                    'suppliers' => Supplier::where('business_id', $businessId)->count(),
                    'supplies' => Supply::where('business_id', $businessId)->count(),
                    'sales_count' => Sale::where('business_id', $businessId)->count(),
                    'sales_amount' => (float) Sale::where('business_id', $businessId)->sum('amount'),
                    'sales_kg' => (float) Sale::where('business_id', $businessId)->sum('kg_quantity'),
                ],
                'members' => Business_User::with('User')->where('business_id', $businessId)->get(),
            ],
        ]);
    }

    public function suspend(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $business = Business::find($id);
        if (! $business) {
            return response()->json(['code' => 404, 'errors' => ['Business not found.']], 404);
        }

        $business->is_active = false;
        $business->suspended_at = Carbon::now();
        $business->suspended_reason = $request->input('reason');
        $business->save();

        $this->audit($request, 'business.suspend', 'business', $business->id, [
            'reason' => $business->suspended_reason,
        ]);

        return response()->json(['code' => 200, 'message' => 'Business suspended.', 'data' => $business]);
    }

    public function activate(Request $request, int $id)
    {
        $business = Business::find($id);
        if (! $business) {
            return response()->json(['code' => 404, 'errors' => ['Business not found.']], 404);
        }

        $business->is_active = true;
        $business->suspended_at = null;
        $business->suspended_reason = null;
        $business->save();

        $this->audit($request, 'business.activate', 'business', $business->id);

        return response()->json(['code' => 200, 'message' => 'Business activated.', 'data' => $business]);
    }
}
