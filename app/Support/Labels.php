<?php

namespace App\Support;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Enums\StepPattern;
use App\Enums\UserRole;

/** Textos legibles para los valores técnicos que se muestran en pantalla. */
class Labels
{
    public static function route(AgentRoute|string|null $route): string
    {
        return match ($route instanceof AgentRoute ? $route->value : $route) {
            'risk_assessment' => 'Evaluación de riesgo',
            'regulation_query' => 'Consulta de reglamento',
            'ask_info' => 'Pide datos',
            'out_of_scope' => 'Fuera de alcance',
            'service_error' => 'Servicio no disponible',
            default => 'Sin ruta',
        };
    }

    /** Clase CSS (tono) de la ruta. */
    public static function routeTone(AgentRoute|string|null $route): string
    {
        return match ($route instanceof AgentRoute ? $route->value : $route) {
            'risk_assessment' => 'green',
            'regulation_query' => 'blue',
            'ask_info' => 'amber',
            'service_error' => 'red',
            default => 'grey',
        };
    }

    public static function status(AgentRunStatus|string $status): string
    {
        return match ($status instanceof AgentRunStatus ? $status->value : $status) {
            'completed' => 'Completada',
            'failed' => 'Fallida',
            'limit_reached' => 'Límite de herramientas',
            'running' => 'En curso',
            default => (string) $status,
        };
    }

    public static function statusTone(AgentRunStatus|string $status): string
    {
        return match ($status instanceof AgentRunStatus ? $status->value : $status) {
            'completed' => 'green',
            'failed' => 'red',
            'limit_reached' => 'amber',
            'running' => 'blue',
            default => 'grey',
        };
    }

    public static function pattern(StepPattern|string $pattern): string
    {
        return match ($pattern instanceof StepPattern ? $pattern->value : $pattern) {
            'router' => 'Router',
            'prompt_chaining' => 'Prompt chaining',
            'tool_use' => 'Herramienta',
            'validation' => 'Validación',
            default => (string) $pattern,
        };
    }

    public static function role(UserRole|string $role): string
    {
        return match ($role instanceof UserRole ? $role->value : $role) {
            'admin' => 'Administrador',
            'tutor' => 'Tutor',
            default => 'Estudiante',
        };
    }
}
