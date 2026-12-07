<?php

namespace App\Http\Controllers;

use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use App\Models\MlModel;
use Illuminate\View\View;

/** Panel de inicio: resumen de la actividad del agente y accesos a cada apartado. */
class HomeController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();
        $runs = fn () => AgentRun::query()->visibleTo($user);

        $total = $runs()->count();

        return view('home', [
            'stats' => [
                'runs' => $total,
                'completed' => $runs()->where('status', AgentRunStatus::Completed)->count(),
                'problems' => $runs()->whereIn('status', [AgentRunStatus::Failed, AgentRunStatus::LimitReached])->count(),
                'avg_tools' => $total > 0 ? round((float) $runs()->avg('tool_calls_count'), 1) : 0,
                'conversations' => $user->conversations()->count(),
            ],
            'recent' => $runs()->with(['message', 'conversation'])->latest('id')->limit(5)->get(),
            'model' => MlModel::where('is_active', true)->first(),
        ]);
    }
}
