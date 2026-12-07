@extends('layouts.app')

@section('title', 'Inicio')

@section('content')
    @php
        $first = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
        $scope = auth()->user()->role === \App\Enums\UserRole::Student ? 'tus ejecuciones' : 'todas las ejecuciones';
    @endphp

    <div class="page-head">
        <div>
            <h1>Hola, {{ $first }}</h1>
            <p>Este es el resumen de {{ $scope }} del agente y los accesos a cada apartado.</p>
        </div>
        <a class="btn" href="{{ route('chat.index') }}">Nueva conversación</a>
    </div>

    <section aria-label="Resumen" class="stats">
        <div class="stat">
            <div class="stat-label">Ejecuciones del agente</div>
            <div class="stat-value">{{ $stats['runs'] }}</div>
            <div class="stat-note">{{ $stats['conversations'] }} {{ $stats['conversations'] === 1 ? 'conversación tuya' : 'conversaciones tuyas' }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">Completadas</div>
            <div class="stat-value">{{ $stats['runs'] > 0 ? round($stats['completed'] / $stats['runs'] * 100) : 0 }} %</div>
            <div class="stat-note">{{ $stats['completed'] }} de {{ $stats['runs'] }}</div>
        </div>
        <div class="stat {{ $stats['problems'] > 0 ? 'warn' : '' }}">
            <div class="stat-label">Con problemas</div>
            <div class="stat-value">{{ $stats['problems'] }}</div>
            <div class="stat-note">fallidas o con límite de herramientas</div>
        </div>
        <div class="stat">
            <div class="stat-label">Herramientas por ejecución</div>
            <div class="stat-value">{{ $stats['avg_tools'] }}</div>
            <div class="stat-note">tope de {{ config('agent.max_tool_calls') }}</div>
        </div>
    </section>

    <section aria-label="Apartados" class="features">
        <a class="feature f-chat" href="{{ route('chat.index') }}">
            <span class="icon-box">@include('partials.icon', ['name' => 'chat'])</span>
            <h2>Asistente</h2>
            <p>Cuéntale tu situación o pregunta por el reglamento. Responde con una recomendación y cita la sección en la que se apoya.</p>
            <span class="go">Abrir el chat →</span>
        </a>
        <a class="feature f-predict" href="{{ route('predictions.index') }}">
            <span class="icon-box">@include('partials.icon', ['name' => 'predict'])</span>
            <h2>Predicción</h2>
            <p>Completa cinco datos y el modelo estima si apruebas o reprobarás, con su probabilidad. Es el mismo servicio que usa el asistente.</p>
            <span class="go">Calcular mi riesgo →</span>
        </a>
        <a class="feature f-runs" href="{{ route('runs.index') }}">
            <span class="icon-box">@include('partials.icon', ['name' => 'runs'])</span>
            <h2>Registros</h2>
            <p>Revisa paso a paso qué hizo el agente en cada respuesta: ruta, herramientas, tiempos y datos de entrada y salida.</p>
            <span class="go">Ver registros →</span>
        </a>
    </section>

    <div class="two-col">
        <section class="card flush" aria-label="Últimas ejecuciones">
            <div class="card-head" style="padding:1rem 1.25rem 0;margin:0">
                <h2>Últimas ejecuciones</h2>
                <a href="{{ route('runs.index') }}" class="small">Ver todas</a>
            </div>
            @if ($recent->isEmpty())
                <p class="empty">Todavía no hay ejecuciones. <a href="{{ route('chat.index') }}">Haz una consulta al asistente</a>.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Mensaje</th><th>Ruta</th><th>Estado</th></tr></thead>
                        <tbody>
                        @foreach ($recent as $run)
                            <tr>
                                <td class="q"><a href="{{ route('runs.show', $run->id) }}">{{ \Illuminate\Support\Str::limit($run->message?->content, 48) }}</a></td>
                                <td><span class="badge {{ \App\Support\Labels::routeTone($run->route) }} plain">{{ \App\Support\Labels::route($run->route) }}</span></td>
                                <td><span class="badge {{ \App\Support\Labels::statusTone($run->status) }}">{{ \App\Support\Labels::status($run->status) }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="card" aria-label="Modelo de predicción">
            <div class="card-head"><h2>Modelo de predicción</h2></div>
            @if ($model)
                <dl class="model">
                    <div class="model-line"><dt>Algoritmo</dt><dd>{{ $model->algorithm }}</dd></div>
                    <div class="model-line"><dt>Versión activa</dt><dd class="num">{{ $model->version }}</dd></div>
                    <div class="model-line"><dt>Exactitud</dt><dd class="num">{{ number_format(($model->metrics['accuracy'] ?? 0) * 100, 1) }} %</dd></div>
                    <div class="model-line"><dt>F1 (clase «en riesgo»)</dt><dd class="num">{{ number_format(($model->metrics['f1'] ?? 0) * 100, 1) }} %</dd></div>
                    <div class="model-line"><dt>Muestras de prueba</dt><dd class="num">{{ $model->metrics['test_samples'] ?? '—' }}</dd></div>
                </dl>
            @else
                <p class="muted">No hay un modelo activo. Corre <code>php artisan ml:train</code>.</p>
            @endif
        </section>
    </div>
@endsection
