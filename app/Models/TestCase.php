<?php

namespace App\Models;

use App\Enums\TestScenario;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'code', 'scenario', 'input', 'expected_route', 'expected_result',
    'observed_result', 'agent_run_id', 'passed', 'executed_at',
])]
class TestCase extends Model
{
    use HasFactory;

    protected $table = 'test_cases';

    protected function casts(): array
    {
        return [
            'scenario' => TestScenario::class,
            'passed' => 'boolean',
            'executed_at' => 'datetime',
        ];
    }

    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }
}
