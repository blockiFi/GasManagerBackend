<?php

namespace App\Http\Controllers\Admin;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PlanController extends AdminBaseController
{
    public function index()
    {
        $plans = Plan::query()->orderBy('sort')->get();

        return response()->json(['code' => 200, 'data' => $plans]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'key' => 'required|string|max:50|unique:plans,key',
            'name' => 'required|string|max:100',
            'price_kobo' => 'required|integer|min:0',
            'amount_ngn' => 'required|integer|min:0',
            'max_locations' => 'nullable|integer|min:1',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'sort' => 'integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $plan = Plan::query()->create($validator->validated());
        $this->audit($request, 'plan.create', 'plan', $plan->id, ['key' => $plan->key]);

        return response()->json(['code' => 201, 'data' => $plan], 201);
    }

    public function update(Request $request, int $id)
    {
        $plan = Plan::find($id);
        if (! $plan) {
            return response()->json(['code' => 404, 'errors' => ['Plan not found.']], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:100',
            'price_kobo' => 'sometimes|integer|min:0',
            'amount_ngn' => 'sometimes|integer|min:0',
            'max_locations' => 'nullable|integer|min:1',
            'description' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'sort' => 'integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $plan->fill($validator->validated());
        $plan->save();

        $this->audit($request, 'plan.update', 'plan', $plan->id);

        return response()->json(['code' => 200, 'data' => $plan]);
    }

    public function destroy(Request $request, int $id)
    {
        $plan = Plan::find($id);
        if (! $plan) {
            return response()->json(['code' => 404, 'errors' => ['Plan not found.']], 404);
        }

        $plan->is_active = false;
        $plan->save();

        $this->audit($request, 'plan.deactivate', 'plan', $plan->id);

        return response()->json(['code' => 200, 'message' => 'Plan deactivated.']);
    }
}
