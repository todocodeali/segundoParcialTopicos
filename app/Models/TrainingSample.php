<?php

namespace App\Models;

use App\Enums\DataSplit;
use App\Enums\TrainingSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['source', 'study_time', 'failures', 'absences', 'grade_1', 'grade_2', 'final_grade', 'passed', 'split'])]
class TrainingSample extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'source' => TrainingSource::class,
            'split' => DataSplit::class,
            'study_time' => 'integer',
            'failures' => 'integer',
            'absences' => 'integer',
            'grade_1' => 'decimal:2',
            'grade_2' => 'decimal:2',
            'final_grade' => 'decimal:2',
            'passed' => 'boolean',
        ];
    }
}
