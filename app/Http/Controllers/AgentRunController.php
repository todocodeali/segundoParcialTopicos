<?php

namespace App\Http\Controllers;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Models\AgentRun;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Registro de ejecuciones del agente (vista para la defensa). Admin y tutor ven todas;
 * el estudiante solo las de sus conversaciones.
 */
class AgentRunController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'route' => ['nullable', Rule::enum(AgentRoute::class)],
            'status' => ['nullable', Rule::enum(AgentRunStatus::class)],
        ]);

        $base = AgentRun::query()->visibleTo(auth()->user());

        $runs = (clone $base)
            ->with(['message', 'conversation'])
            ->when($filters['route'] ?? null, fn ($q, $route) => $q->where('route', $route))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('runs.index', [
            'runs' => $runs,
            'filters' => $filters,
            'routes' => AgentRoute::cases(),
            'statuses' => AgentRunStatus::cases(),
            'counts' => [
                'all' => (clone $base)->count(),
                'completed' => (clone $base)->where('status', AgentRunStatus::Completed)->count(),
                'problems' => (clone $base)->whereIn('status', [AgentRunStatus::Failed, AgentRunStatus::LimitReached])->count(),
            ],
        ]);
    }

    public function show(int $run): View
    {
        $run = AgentRun::query()->visibleTo(auth()->user())
            ->with(['steps.prediction', 'message', 'responseMessage', 'conversation'])
            ->findOrFail($run);

        return view('runs.show', ['run' => $run]);
    }
}
