<?php

namespace App\Models;

use App\Enums\StepPattern;
use App\Enums\StepStatus;
use App\Enums\StepType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'agent_run_id', 'step_no', 'pattern', 'type', 'name', 'input', 'output', 'status',
    'error_message', 'prediction_id', 'duration_ms', 'tokens_in', 'tokens_out',
])]
class AgentStep extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'step_no' => 'integer',
            'pattern' => StepPattern::class,
            'type' => StepType::class,
            'status' => StepStatus::class,
            'input' => 'array',
            'output' => 'array',
            'duration_ms' => 'integer',
            'tokens_in' => 'integer',
            'tokens_out' => 'integer',
        ];
    }

    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }
}
