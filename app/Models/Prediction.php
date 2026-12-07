<?php

namespace App\Models;

use App\Enums\PredictionLabel;
use App\Enums\PredictionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ml_model_id', 'student_id', 'agent_run_id', 'input', 'predicted_label',
    'probability', 'status', 'error_message', 'latency_ms',
])]
class Prediction extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'predicted_label' => PredictionLabel::class,
            'probability' => 'decimal:4',
            'status' => PredictionStatus::class,
            'latency_ms' => 'integer',
        ];
    }

    public function mlModel(): BelongsTo
    {
        return $this->belongsTo(MlModel::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }
}
