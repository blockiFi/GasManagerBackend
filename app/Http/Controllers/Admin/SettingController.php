<?php

namespace App\Http\Controllers\Admin;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SettingController extends AdminBaseController
{
    public function index()
    {
        $settings = Setting::query()->orderBy('name')->get();

        return response()->json(['code' => 200, 'data' => $settings]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100|unique:settings,name',
            'type' => 'required|in:string,number,boolean',
            'default' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $setting = Setting::query()->create($validator->validated());
        $this->audit($request, 'setting.create', 'setting', $setting->id, ['name' => $setting->name]);

        return response()->json(['code' => 201, 'data' => $setting], 201);
    }

    public function update(Request $request, int $id)
    {
        $setting = Setting::find($id);
        if (! $setting) {
            return response()->json(['code' => 404, 'errors' => ['Setting not found.']], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:100|unique:settings,name,'.$setting->id,
            'type' => 'sometimes|in:string,number,boolean',
            'default' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'errors' => $validator->messages()->all()], 400);
        }

        $setting->fill($validator->validated());
        $setting->save();

        $this->audit($request, 'setting.update', 'setting', $setting->id);

        return response()->json(['code' => 200, 'data' => $setting]);
    }

    public function destroy(Request $request, int $id)
    {
        $setting = Setting::find($id);
        if (! $setting) {
            return response()->json(['code' => 404, 'errors' => ['Setting not found.']], 404);
        }

        $setting->delete();
        $this->audit($request, 'setting.delete', 'setting', $id, ['name' => $setting->name]);

        return response()->json(['code' => 200, 'message' => 'Setting deleted.']);
    }
}
