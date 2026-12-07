<?php

namespace App\Models;

use App\Enums\MessageRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['conversation_id', 'role', 'content'])]
class Message extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['role' => MessageRole::class];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** Ejecución del agente que originó este mensaje (si es del usuario). */
    public function agentRun(): HasOne
    {
        return $this->hasOne(AgentRun::class, 'message_id');
    }

    /** Ejecución del agente que produjo este mensaje (si es del asistente). */
    public function producedByRun(): HasOne
    {
        return $this->hasOne(AgentRun::class, 'response_message_id');
    }
}
