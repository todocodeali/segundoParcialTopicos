<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'version', 'algorithm', 'features', 'metrics', 'file_path', 'is_active', 'trained_at'])]
class MlModel extends Model
{
    use HasFactory;

    protected $table = 'ml_models';

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'metrics' => 'array',
            'is_active' => 'boolean',
            'trained_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }
}
