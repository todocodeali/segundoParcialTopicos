<?php

namespace App\Http\Controllers;

use App\Exceptions\ModelNotAvailableException;
use App\Http\Requests\PredictRequest;
use App\Services\Ml\PredictionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Formulario web del proyecto raíz: usa el mismo servicio que la API. */
class PredictionController extends Controller
{
    public function index(): View
    {
        return view('predictions.index', ['prediction' => null]);
    }

    public function store(PredictRequest $request, PredictionService $service): View|RedirectResponse
    {
        try {
            $prediction = $service->run($request->features());
        } catch (ModelNotAvailableException $e) {
            return back()->withInput()->withErrors(['model' => $e->getMessage()]);
        }

        return view('predictions.index', ['prediction' => $prediction->load('mlModel')]);
    }
}
