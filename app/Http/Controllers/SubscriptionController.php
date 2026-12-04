<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Business_User;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\PaystackService;
use App\Services\SubscriptionService;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Validator;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly PaystackService $paystackService,
    ) {}

    public function show(Request $request)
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

        $subscription = $this->subscriptionService->ensureForBusiness($business);
        $locationCount = Location::where('business_id', '=', $business->id)->count();

        return response()->json([
            'code' => 200,
            'data' => $this->formatSubscriptionPayload($subscription, $business, $locationCount),
        ], 200);
    }

    public function initialize(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'plan_key' => 'required|in:solo,growth,unlimited',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'errors' => $validator->messages()->all(),
            ], 400);
        }

        $business = Business::find($request->business_id);
        if (! $business || (string) $business->owner_id !== (string) Auth::user()->id) {
            return response()->json([
                'code' => 403,
                'errors' => ['You must be the business owner to manage billing.'],
            ], 403);
        }

        $plan = config('plans.'.$request->plan_key);
        if (! $plan) {
            return response()->json([
                'code' => 400,
                'errors' => ['Invalid plan selected.'],
            ], 400);
        }

        $subscription = $this->subscriptionService->ensureForBusiness($business);
        $reference = $this->subscriptionService->generateReference((string) $business->id, $request->plan_key);

        $payment = new SubscriptionPayment;
        $payment->business_id = (string) $business->id;
        $payment->subscription_id = $subscription->id;
        $payment->plan_key = $request->plan_key;
        $payment->amount = (int) $plan['amount_kobo'];
        $payment->reference = $reference;
        $payment->status = 'pending';
        $payment->save();

        try {
            $init = $this->paystackService->initialize(
                Auth::user()->email,
                (int) $plan['amount_kobo'],
                $reference,
                [
                    'business_id' => (string) $business->id,
                    'plan_key' => $request->plan_key,
                    'payment_id' => $payment->id,
                ]
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 502,
                'errors' => [$e->getMessage()],
            ], 502);
        }

        return response()->json([
            'code' => 200,
            'data' => [
                'authorization_url' => $init['authorization_url'],
                'reference' => $init['reference'],
            ],
        ], 200);
    }

    public function verify(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_id' => 'required|exists:businesses,id',
            'reference' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'errors' => $validator->messages()->all(),
            ], 400);
        }

        if ($denied = $this->denyUnlessCanAccessBusiness($request)) {
            return $denied;
        }

        $payment = SubscriptionPayment::query()
            ->where('reference', '=', $request->reference)
            ->where('business_id', '=', $request->business_id)
            ->first();

        if (! $payment) {
            return response()->json([
                'code' => 404,
                'errors' => ['Payment reference not found.'],
            ], 404);
        }

        if ($payment->status === 'paid') {
            $business = Business::find($request->business_id);
            $subscription = $this->subscriptionService->ensureForBusiness($business);
            $locationCount = Location::where('business_id', '=', $business->id)->count();

            return response()->json([
                'code' => 200,
                'message' => 'Subscription already active.',
                'data' => $this->formatSubscriptionPayload($subscription, $business, $locationCount),
            ], 200);
        }

        try {
            $result = $this->paystackService->verify($request->reference);
        } catch (RuntimeException $e) {
            return response()->json([
                'code' => 502,
                'errors' => [$e->getMessage()],
            ], 502);
        }

        if (($result['data']['status'] ?? '') !== 'success') {
            return response()->json([
                'code' => 400,
                'errors' => ['Payment was not successful.'],
            ], 400);
        }

        $this->activateFromPayment($payment, $result);

        $business = Business::find($request->business_id);
        $subscription = Subscription::where('business_id', '=', $business->id)->first();
        $locationCount = Location::where('business_id', '=', $business->id)->count();

        return response()->json([
            'code' => 200,
            'message' => 'Subscription activated successfully.',
            'data' => $this->formatSubscriptionPayload($subscription, $business, $locationCount),
        ], 200);
    }

    public function webhook(Request $request)
    {
        $signature = $request->header('x-paystack-signature');
        $payload = $request->getContent();

        if (! $this->paystackService->verifyWebhookSignature($payload, $signature)) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $event = $request->input('event');
        $data = $request->input('data', []);

        if ($event !== 'charge.success') {
            return response()->json(['message' => 'Ignored'], 200);
        }

        $reference = $data['reference'] ?? null;
        if (! $reference) {
            return response()->json(['message' => 'No reference'], 400);
        }

        $payment = SubscriptionPayment::query()->where('reference', '=', $reference)->first();
        if (! $payment) {
            return response()->json(['message' => 'Payment not found'], 404);
        }

        $this->activateFromPayment($payment, $request->all());

        return response()->json(['message' => 'OK'], 200);
    }

    private function activateFromPayment(SubscriptionPayment $payment, array $payload): void
    {
        if ($payment->status === 'paid') {
            return;
        }

        DB::transaction(function () use ($payment, $payload) {
            $payment = SubscriptionPayment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (! $payment || $payment->status === 'paid') {
                return;
            }

            $subscription = Subscription::query()
                ->where('business_id', '=', $payment->business_id)
                ->lockForUpdate()
                ->first();

            if (! $subscription) {
                $subscription = new Subscription;
                $subscription->business_id = $payment->business_id;
            }

            $now = Carbon::now();

            $subscription->plan_key = $payment->plan_key;
            $subscription->status = 'active';
            $subscription->current_period_start = $now;
            $subscription->current_period_end = $now->copy()->addMonth();
            $subscription->paystack_last_reference = $payment->reference;
            $subscription->save();

            $payment->subscription_id = $subscription->id;
            $payment->status = 'paid';
            $payment->paid_at = $now;
            $payment->payload = $payload;
            $payment->save();
        });
    }

    private function formatSubscriptionPayload(Subscription $subscription, Business $business, int $locationCount): array
    {
        $plan = Subscription::planConfig($subscription->plan_key);
        $allowedIds = $this->subscriptionService->allowedLocationIds($business);
        $lockedIds = $this->subscriptionService->lockedLocationIds($business);

        return [
            'subscription' => $subscription,
            'status' => $subscription->status,
            'has_access' => $subscription->hasAccess(),
            'on_trial' => $subscription->onTrial(),
            'is_active' => $subscription->isActive(),
            'trial_days_left' => $subscription->trialDaysLeft(),
            'trial_ends_at' => $subscription->trial_ends_at,
            'current_period_end' => $subscription->current_period_end,
            'plan_key' => $subscription->plan_key,
            'plan' => $plan,
            'max_locations' => $subscription->planMaxLocations(),
            'location_count' => $locationCount,
            'allowed_location_ids' => $allowedIds,
            'locked_location_ids' => $lockedIds,
            'plans' => $this->subscriptionService->availablePlans(),
        ];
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
