@extends('layouts.app')

@section('title', 'Registros')

@section('content')
    <div class="page-head">
        <div>
            <h1>Registros del agente</h1>
            <p>Cada fila es una respuesta del agente. Abre una para ver, paso a paso, qué decidió y qué herramientas usó.</p>
        </div>
    </div>

    <section class="stats" aria-label="Resumen">
        <div class="stat"><div class="stat-label">Ejecuciones</div><div class="stat-value">{{ $counts['all'] }}</div></div>
        <div class="stat"><div class="stat-label">Completadas</div><div class="stat-value">{{ $counts['completed'] }}</div></div>
        <div class="stat {{ $counts['problems'] > 0 ? 'warn' : '' }}"><div class="stat-label">Con problemas</div><div class="stat-value">{{ $counts['problems'] }}</div><div class="stat-note">fallidas o con límite de herramientas</div></div>
    </section>

    <section class="card flush" aria-label="Ejecuciones">
        <form class="filters" method="GET" action="{{ route('runs.index') }}">
            <div class="field">
                <label for="route">Ruta</label>
                <select id="route" name="route">
                    <option value="">Todas</option>
                    @foreach ($routes as $r)
                        <option value="{{ $r->value }}" @selected(($filters['route'] ?? null) === $r->value)>{{ \App\Support\Labels::route($r) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="status">Estado</label>
                <select id="status" name="status">
                    <option value="">Todos</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}" @selected(($filters['status'] ?? null) === $s->value)>{{ \App\Support\Labels::status($s) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn">Filtrar</button>
            @if ($filters)
                <a class="btn btn-ghost" href="{{ route('runs.index') }}">Quitar filtros</a>
            @endif
        </form>

        @if ($runs->isEmpty())
            <p class="empty">No hay ejecuciones con estos filtros.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>#</th><th>Mensaje</th><th>Ruta</th><th>Estado</th><th>Herramientas</th><th>Tokens</th><th>Fecha</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($runs as $run)
                        <tr>
                            <td class="num"><a href="{{ route('runs.show', $run->id) }}">{{ $run->id }}</a></td>
                            <td class="q" title="{{ $run->message?->content }}">{{ \Illuminate\Support\Str::limit($run->message?->content, 60) }}</td>
                            <td>
                                <span class="badge {{ \App\Support\Labels::routeTone($run->route) }} plain">{{ \App\Support\Labels::route($run->route) }}</span>
                                <div class="mono muted">{{ $run->route?->value ?? '—' }}</div>
                            </td>
                            <td><span class="badge {{ \App\Support\Labels::statusTone($run->status) }}">{{ \App\Support\Labels::status($run->status) }}</span></td>
                            <td>
                                <span class="tools-bar" role="img" aria-label="{{ $run->tool_calls_count }} de {{ config('agent.max_tool_calls') }}">
                                    @for ($i = 1; $i <= (int) config('agent.max_tool_calls'); $i++)<i class="{{ $i <= $run->tool_calls_count ? 'on' : '' }}"></i>@endfor
                                </span>
                                <span class="small muted num">{{ $run->tool_calls_count }}/{{ config('agent.max_tool_calls') }}</span>
                            </td>
                            <td class="num">{{ $run->total_tokens ? number_format($run->total_tokens, 0, ',', '.') : '—' }}</td>
                            <td class="small muted num" style="white-space:nowrap">{{ $run->started_at?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pager', ['paginator' => $runs])
        @endif
    </section>
@endsection
