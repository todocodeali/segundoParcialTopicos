@extends('layouts.app')

@section('title', 'Asistente')

@section('content')
@php
    $prompts = [
        ['Evaluar mi riesgo', 'Estudio 2 horas por semana, no tengo materias reprobadas, 4 faltas, saqué 12 en el primer parcial y 13 en el segundo. ¿Voy a aprobar?'],
        ['Consultar el reglamento', '¿Cuántas recuperaciones puedo dar en una materia?'],
        ['Empezar con pocos datos', 'Saqué 8 en el primer parcial, ¿estoy en riesgo?'],
        ['Hábitos de estudio', '¿Cómo me preparo mejor para el segundo parcial?'],
    ];
@endphp
<div class="chat">
    <aside class="card chat-list" aria-label="Conversaciones">
        <h2>Conversaciones</h2>
        <a class="btn btn-ghost" href="{{ route('chat.index') }}">+ Nueva conversación</a>
        <ul class="convs">
            @forelse ($conversations as $c)
                <li>
                    <a href="{{ route('chat.show', $c) }}" @if ($conversation && $conversation->id === $c->id) aria-current="page" @endif>
                        <span class="t">{{ $c->title ?: 'Sin título' }}</span>
                        <span class="small muted">
                            {{ $c->updated_at?->diffForHumans() }}
                            @if ($c->status->value === 'awaiting_info') · <span style="color:var(--warn)">esperando datos</span> @endif
                        </span>
                    </a>
                </li>
            @empty
                <li class="small muted" style="padding:.5rem">Aún no tienes conversaciones.</li>
            @endforelse
        </ul>
    </aside>

    <section class="card chat-panel" aria-label="Chat">
        @if ($conversation)
            <header class="chat-head">
                <h2>{{ $conversation->title ?: 'Conversación' }}</h2>
                @if ($conversation->status->value === 'awaiting_info')
                    <span class="badge amber">Esperando tus datos</span>
                @endif
            </header>
            <div class="messages" id="messages">
                @foreach ($conversation->messages as $m)
                    @php $isUser = $m->role->value === 'user'; $run = $isUser ? null : $m->producedByRun; @endphp
                    <article class="msg {{ $isUser ? 'user' : 'assistant' }}">
                        <span class="avatar" aria-hidden="true">{{ $isUser ? mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) : 'IA' }}</span>
                        <div class="bubble">
                            <span class="sr-only">{{ $isUser ? 'Tú' : 'Asistente' }}:</span>
                            {!! \App\Support\ChatText::render($m->content) !!}
                            @if ($run)
                                <div class="msg-meta">
                                    <span class="badge {{ \App\Support\Labels::routeTone($run->route) }} plain">{{ \App\Support\Labels::route($run->route) }}</span>
                                    @if ($run->tool_calls_count > 0)<span>{{ $run->tool_calls_count }} {{ $run->tool_calls_count === 1 ? 'herramienta' : 'herramientas' }}</span>@endif
                                    <a href="{{ route('runs.show', $run->id) }}">ver registro</a>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
                <div class="typing" role="status"><span class="avatar" aria-hidden="true">IA</span><span class="dots" aria-hidden="true"><span></span><span></span><span></span></span> El asistente está pensando…</div>
            </div>
            @include('chat.composer', ['action' => route('chat.send', $conversation)])
        @else
            <header class="chat-head"><h2>Nueva conversación</h2></header>
            <div class="messages">
                <div class="welcome">
                    <span class="avatar" aria-hidden="true">IA</span>
                    <div>
                        <h2>¿En qué te ayudo?</h2>
                        <p class="muted" style="margin-top:.4rem">Puedo estimar tu riesgo de reprobar a partir de tus datos o responder dudas del reglamento. Elige un ejemplo o escribe el tuyo.</p>
                    </div>
                    <div class="prompts">
                        @foreach ($prompts as [$title, $text])
                            <a class="prompt" href="{{ route('chat.index', ['prompt' => $text]) }}"><b>{{ $title }}</b>{{ $text }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="typing" role="status"><span class="avatar" aria-hidden="true">IA</span><span class="dots" aria-hidden="true"><span></span><span></span><span></span></span> El asistente está pensando…</div>
            </div>
            @include('chat.composer', ['action' => route('chat.store')])
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var box = document.querySelector('.messages');
        if (box) box.scrollTop = box.scrollHeight;
        var form = document.querySelector('form[data-chat]');
        if (!form) return;
        form.addEventListener('submit', function () {
            document.querySelector('.chat-panel').classList.add('is-busy');
            var button = form.querySelector('button[type=submit]');
            button.disabled = true;
            button.textContent = 'Enviando…';
            if (box) box.scrollTop = box.scrollHeight;
        });
        form.querySelector('textarea').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); }
        });
    })();
</script>
@endpush
