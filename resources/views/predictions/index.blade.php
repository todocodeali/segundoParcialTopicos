@extends('layouts.app')

@section('title', 'Predicción')

@section('content')
    <div class="page-head">
        <div>
            <h1>Predicción de riesgo</h1>
            <p>Completa tus datos y el modelo estima si aprobarás (nota final de 10 o más sobre 20). Es el mismo servicio que consulta el asistente.</p>
        </div>
    </div>

    @error('model') <div class="alert alert-error" role="alert">{{ $message }}</div> @enderror

    <div class="predict">
        <form class="card" method="POST" action="{{ route('predictions.store') }}">
            @csrf
            <fieldset class="fieldset">
                <legend>Hábitos</legend>
                <div class="field">
                    <label for="study_time">Tiempo de estudio semanal</label>
                    <select id="study_time" name="study_time" required>
                        @foreach ([1 => 'Menos de 2 horas', 2 => 'Entre 2 y 5 horas', 3 => 'Entre 5 y 10 horas', 4 => 'Más de 10 horas'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('study_time') == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('study_time') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="fields-2">
                    <div class="field">
                        <label for="absences">Inasistencias <span class="range-tag">0 a 93</span></label>
                        <input id="absences" type="number" name="absences" min="0" max="93" value="{{ old('absences', 0) }}" required>
                        @error('absences') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="failures">Materias reprobadas antes <span class="range-tag">0 a 4</span></label>
                        <input id="failures" type="number" name="failures" min="0" max="4" value="{{ old('failures', 0) }}" required>
                        @error('failures') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            <fieldset class="fieldset">
                <legend>Notas de los parciales</legend>
                <div class="fields-2">
                    <div class="field">
                        <label for="grade_1">Primer parcial <span class="range-tag">0 a 20</span></label>
                        <input id="grade_1" type="number" name="grade_1" min="0" max="20" step="0.5" value="{{ old('grade_1') }}" required>
                        @error('grade_1') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="grade_2">Segundo parcial <span class="range-tag">0 a 20</span></label>
                        <input id="grade_2" type="number" name="grade_2" min="0" max="20" step="0.5" value="{{ old('grade_2') }}" required>
                        @error('grade_2') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            <button type="submit" class="btn btn-block">Predecir</button>
        </form>

        <aside aria-live="polite">
            @if ($prediction)
                @php
                    $passes = $prediction->predicted_label->value === 'pass';
                    $pct = round((float) $prediction->probability * 100, 1);
                    $in = $prediction->input;
                    $prompt = sprintf('Tengo %d materias reprobadas, %d faltas, saqué %s y %s en los parciales. ¿Qué me recomiendas?', $in['failures'] ?? 0, $in['absences'] ?? 0, $in['grade_1'] ?? '?', $in['grade_2'] ?? '?');
                @endphp
                <div class="card result {{ $passes ? 'pass' : 'fail' }}">
                    <div class="gauge-wrap">
                        <div class="gauge" style="--p: {{ $pct }}"></div>
                        <div class="gauge-label"><strong>{{ number_format($pct, 1) }} %</strong><span>{{ $passes ? 'de aprobar' : 'de reprobar' }}</span></div>
                    </div>
                    <div>
                        <div class="verdict">{{ $passes ? 'Aprobarías' : 'Estás en riesgo de reprobar' }}</div>
                        <p class="muted" style="margin:.3rem 0 0">Probabilidad de esta clasificación: <strong class="num">{{ number_format($pct, 1) }} %</strong></p>
                    </div>
                    <p class="small muted" style="margin:0">Modelo {{ $prediction->mlModel->name }} v{{ $prediction->mlModel->version }}. Es una estimación orientativa, no una nota garantizada.</p>
                    <a class="btn btn-ghost btn-block" href="{{ route('chat.index', ['prompt' => $prompt]) }}">Pedir recomendaciones al asistente</a>
                </div>
            @else
                <div class="card result-empty">
                    @include('partials.icon', ['name' => 'predict'])
                    <strong>El resultado aparece aquí</strong>
                    <span class="small">Completa los datos y pulsa «Predecir». Verás la probabilidad y qué clasificación asigna el modelo.</span>
                </div>
            @endif
        </aside>
    </div>
@endsection
