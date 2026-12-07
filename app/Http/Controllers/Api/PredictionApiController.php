<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ModelNotAvailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PredictRequest;
use App\Services\Ml\PredictionService;
use Illuminate\Http\JsonResponse;

class PredictionApiController extends Controller
{
    public function store(PredictRequest $request, PredictionService $service): JsonResponse
    {
        $data = $request->validated();

        try {
            $prediction = $service->run($request->features(), $data['student_id'] ?? null, $data['agent_run_id'] ?? null);
        } catch (ModelNotAvailableException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json([
            'label' => $prediction->predicted_label->value,
            'probability' => (float) $prediction->probability,
            'model_version' => $prediction->mlModel->version,
            'prediction_id' => $prediction->id,
        ]);
    }
}
