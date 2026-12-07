@extends('layouts.app')

@section('title', 'Ejecución #'.$run->id)

@section('content')
    @php
        $stepsMs = $run->steps->sum('duration_ms');
        $max = (int) config('agent.max_tool_calls');
    @endphp
    <div>
        <p class="crumbs"><a href="{{ route('runs.index') }}">Registros</a> / Ejecución #{{ $run->id }}
            @if ($run->conversation) · <a href="{{ route('chat.show', $run->conversation_id) }}">ver conversación</a> @endif</p>
        <div class="page-head">
            <h1>Ejecución #{{ $run->id }}</h1>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <span class="badge {{ \App\Support\Labels::routeTone($run->route) }} plain">{{ \App\Support\Labels::route($run->route) }}</span>
                <span class="badge {{ \App\Support\Labels::statusTone($run->status) }}">{{ \App\Support\Labels::status($run->status) }}</span>
            </div>
        </div>
    </div>

    <section class="stats" aria-label="Resumen de la ejecución">
        <div class="stat"><div class="stat-label">Ruta final</div><div class="stat-value mono" style="font-size:1.05rem;padding-top:.5rem">{{ $run->route?->value ?? '—' }}</div></div>
        <div class="stat"><div class="stat-label">Herramientas usadas</div><div class="stat-value">{{ $run->tool_calls_count }}<span class="muted" style="font-size:1rem"> / {{ $max }}</span></div></div>
        <div class="stat"><div class="stat-label">Tokens</div><div class="stat-value">{{ $run->total_tokens ? number_format($run->total_tokens, 0, ',', '.') : '—' }}</div></div>
        <div class="stat"><div class="stat-label">Tiempo en los pasos</div><div class="stat-value">{{ $stepsMs ? number_format($stepsMs / 1000, 1, ',', '') : '0' }} s</div><div class="stat-note">{{ $run->llm_provider }} / {{ $run->llm_model }}</div></div>
    </section>

    @if ($run->error_message)
        <div class="alert alert-error" role="alert"><div><strong>Error registrado:</strong> {{ $run->error_message }}</div></div>
    @endif

    <section class="card qa" aria-label="Mensaje y respuesta">
        <blockquote>
            <small>Mensaje del usuario</small>
            {!! nl2br(e($run->message?->content)) !!}
        </blockquote>
        <blockquote class="a">
            <small>Respuesta del agente</small>
            @if ($run->responseMessage)
                {!! \App\Support\ChatText::render($run->responseMessage->content) !!}
            @else
                <span class="muted">Sin respuesta registrada.</span>
            @endif
        </blockquote>
    </section>

    <section class="card" aria-label="Pasos">
        <div class="card-head">
            <h2>Pasos del agente</h2>
            <div class="legend-patterns">
                <span style="--c:var(--step-router)">Router</span>
                <span style="--c:var(--step-chain)">Prompt chaining</span>
                <span style="--c:var(--step-tool)">Herramienta</span>
                <span style="--c:var(--step-validation)">Validación</span>
            </div>
        </div>
        <ol class="timeline">
            @foreach ($run->steps as $step)
                <li class="step {{ $step->pattern->value }} {{ $step->status->value === 'error' ? 'is-error' : '' }}" data-no="{{ $step->step_no }}">
                    <details @if ($step->status->value === 'error') open @endif>
                        <summary>
                            <span class="step-name">{{ $step->name }}</span>
                            <span class="badge plain">{{ \App\Support\Labels::pattern($step->pattern) }}</span>
                            <span class="badge {{ $step->status->value === 'ok' ? 'green' : ($step->status->value === 'error' ? 'red' : '') }}">{{ $step->status->value }}</span>
                            @if ($step->duration_ms !== null)<span class="small muted num">{{ $step->duration_ms }} ms</span>@endif
                            @if ($step->tokens_in || $step->tokens_out)<span class="small muted num">{{ $step->tokens_in }}→{{ $step->tokens_out }} tokens</span>@endif
                        </summary>
                        <div class="step-body">
                            @if ($step->error_message)<p class="error">{{ $step->error_message }}</p>@endif
                            @if ($step->prediction)
                                <p style="margin:0">Predicción #{{ $step->prediction->id }}: <strong>{{ $step->prediction->predicted_label?->value }}</strong> ({{ round((float) $step->prediction->probability * 100, 1) }} %)</p>
                            @endif
                            <div class="io">
                                <div><h4>Entrada</h4><pre>{{ json_encode($step->input, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
                                <div><h4>Salida</h4><pre>{{ json_encode($step->output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
                            </div>
                        </div>
                    </details>
                </li>
            @endforeach
        </ol>
    </section>
@endsection
