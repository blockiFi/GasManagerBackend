<?php

namespace App\Http\Controllers;

use App\Services\AI\MeterReadingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ImageAnalysisController extends Controller
{
    public function __construct(protected MeterReadingService $meterReading) {}

    public function upload(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($validator->fails()) {
            $response['code'] = 400;
            $response['errors'] = $validator->messages()->all();

            return response()->json($response, 400);
        }
        $imagePath = $request->file('image')->getRealPath();

        try {
            $text = $this->meterReading->analyzeImage($imagePath);
        } catch (\Throwable $e) {
            Log::error('Meter image analysis failed', ['error' => $e->getMessage()]);

            return response()->json([
                'code' => 502,
                'errors' => ['Could not analyze the image right now. Please try again.'],
            ], 502);
        }
        if (Str::contains($text, 'null')) {
            $res['code'] = 400;
            $res['errors'] = ['Image does not contain the required numeric data'];

            return response()->json($res, 400);
        }
        $array = json_decode($text, true);

        return response()->json([
            'code' => 200,
            'message' => 'Image analyzed successfully',
            'data' => $array,
        ], 200);
    }
}
