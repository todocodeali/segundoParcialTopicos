<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// `search_vector` es una columna generada por PostgreSQL: nunca se asigna ni se lee desde Eloquent.
#[Fillable(['document_id', 'section', 'position', 'content'])]
class DocumentChunk extends Model
{
    use HasFactory;

    protected $hidden = ['search_vector'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
