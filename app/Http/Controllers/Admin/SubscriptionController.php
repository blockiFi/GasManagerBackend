<?php

namespace App\Http\Controllers\Admin;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SubscriptionController extends AdminBaseController
{
    public function index(Request $request)
    {
        $q = Subscription::query()->with('business');

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        if ($search = trim((string) $request->input('search', ''))) {
            $q->whereHas('business', fn ($b) => $b->where('name', 'like', "%{$search}%"));
        }

        $items = $q->orderByDesc('updated_at')->paginate(min(50, max(10, (int) $request->input('per_page', 20))));

        return response()->json(['code' => 200, 'data' => $items]);
    }

    public function show(int $id)
    {
        $subscription = Subscription::with(['business', 'payments'])->find($id);
        if (! $subscription) {
            return response()->json(['code' => 404, 'errors' => ['Subscription not found.']], 404);
        }

        return response()->json(['code' => 200, 'data' => $subscription]);
    }

    public function payments(Request $request)
    {
        $q = SubscriptionPayment::query()->with(['business', 'subscription']);

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        $items = $q->orderByDesc('created_at')->paginate(min(50, max(10, (int) $request->input('per_page', 20))));

        return response()->json(['code' => 200, 'data' => $items]);
    }

    public function updatePlan(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'plan_key' => 'required|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $plan = Plan::findByKey($request->plan_key) ?? Plan::query()->where('key', $request->plan_key)->first();
        if (! $plan) {
            return response()->json(['code' => 400, 'errors' => ['Invalid plan key.']], 400);
        }

        $subscription = Subscription::find($id);
        if (! $subscription) {
            return response()->json(['code' => 404, 'errors' => ['Subscription not found.']], 404);
        }

        $subscription->plan_key = $plan->key;
        $subscription->save();

        $this->audit($request, 'subscription.update_plan', 'subscription', $subscription->id, [
            'plan_key' => $plan->key,
        ]);

        return response()->json(['code' => 200, 'message' => 'Plan updated.', 'data' => $subscription]);
    }

    public function extendTrial(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'days' => 'required|integer|min:1|max:365',
        ]);
        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $subscription = Subscription::find($id);
        if (! $subscription) {
            return response()->json(['code' => 404, 'errors' => ['Subscription not found.']], 404);
        }

        $base = $subscription->trial_ends_at && Carbon::now()->lt($subscription->trial_ends_at)
            ? $subscription->trial_ends_at
            : Carbon::now();

        $subscription->status = 'trialing';
        $subscription->trial_ends_at = $base->copy()->addDays((int) $request->days);
        $subscription->save();

        $this->audit($request, 'subscription.extend_trial', 'subscription', $subscription->id, [
            'days' => (int) $request->days,
        ]);

        return response()->json(['code' => 200, 'message' => 'Trial extended.', 'data' => $subscription]);
    }

    public function markActive(Request $request, int $id)
    {
        $subscription = Subscription::find($id);
        if (! $subscription) {
            return response()->json(['code' => 404, 'errors' => ['Subscription not found.']], 404);
        }

        $subscription->status = 'active';
        $subscription->current_period_start = Carbon::now();
        $subscription->current_period_end = Carbon::now()->addMonth();
        if (! $subscription->plan_key) {
            $subscription->plan_key = 'solo';
        }
        $subscription->save();

        $this->audit($request, 'subscription.mark_active', 'subscription', $subscription->id);

        return response()->json(['code' => 200, 'message' => 'Subscription marked active.', 'data' => $subscription]);
    }
}
