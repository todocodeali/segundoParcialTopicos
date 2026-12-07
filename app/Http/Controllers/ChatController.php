<?php

namespace App\Http\Controllers;

use App\Enums\ConversationStatus;
use App\Http\Requests\ChatMessageRequest;
use App\Models\Conversation;
use App\Services\Agent\AgentOrchestrator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Chat con el agente. Cada usuario solo ve sus propias conversaciones. */
class ChatController extends Controller
{
    public function index(): View
    {
        return view('chat.index', [
            'conversations' => auth()->user()->conversations()->latest('updated_at')->latest('id')->get(),
            'conversation' => null,
        ]);
    }

    public function show(Conversation $conversation): View
    {
        $this->authorizeOwner($conversation);

        $conversation->load(['messages.agentRun', 'messages.producedByRun']);

        return view('chat.index', [
            'conversations' => auth()->user()->conversations()->latest('updated_at')->latest('id')->get(),
            'conversation' => $conversation,
        ]);
    }

    /** Nueva conversación con su primer mensaje. */
    public function store(ChatMessageRequest $request, AgentOrchestrator $agent): RedirectResponse
    {
        $text = $request->validated('message');

        $conversation = auth()->user()->conversations()->create([
            'title' => Str::limit($text, 60),
            'status' => ConversationStatus::Active,
        ]);

        $agent->ask($conversation, $text);

        return redirect()->route('chat.show', $conversation);
    }

    public function send(ChatMessageRequest $request, Conversation $conversation, AgentOrchestrator $agent): RedirectResponse
    {
        $this->authorizeOwner($conversation);

        $agent->ask($conversation, $request->validated('message'));
        $conversation->touch();

        return redirect()->route('chat.show', $conversation);
    }

    private function authorizeOwner(Conversation $conversation): void
    {
        abort_unless($conversation->user_id === auth()->id(), 404);
    }
}
