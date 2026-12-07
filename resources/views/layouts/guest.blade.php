<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="auth">
        <section class="auth-brand">
            <a class="brand" href="{{ route('login') }}">
                <span class="brand-mark" aria-hidden="true">RA</span>
                <span class="brand-name">Riesgo Académico<small>Asistente de tutoría</small></span>
            </a>
            <div>
                <h1>Sabe a tiempo si estás en riesgo de reprobar.</h1>
                <p>Cuéntale tu situación al asistente. Calcula el riesgo con un modelo real, consulta el reglamento y te dice qué hacer, citando la sección en la que se apoya.</p>
            </div>
            <ol class="steps-list">
                <li><b>1</b><div><strong>Cuéntale tus datos</strong><span>Horas de estudio, materias reprobadas, faltas y notas de los dos parciales.</span></div></li>
                <li><b>2</b><div><strong>Recibe una estimación verificable</strong><span>El resultado viene del modelo de predicción, no de una suposición.</span></div></li>
                <li><b>3</b><div><strong>Sigue acciones concretas</strong><span>Cada recomendación cita la sección del reglamento que la respalda.</span></div></li>
            </ol>
        </section>
        <section class="auth-form">
            <div class="auth-card">
                @yield('content')
            </div>
        </section>
    </div>
</body>
</html>
