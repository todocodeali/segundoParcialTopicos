<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Inicio') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="shell">
        <aside class="side">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-mark" aria-hidden="true">RA</span>
                <span class="brand-name">Riesgo Académico<small>Asistente de tutoría</small></span>
            </a>

            <nav class="nav" aria-label="Apartados">
                <p class="nav-title">Apartados</p>
                @php $on = fn (string $pattern) => request()->routeIs($pattern) ? 'page' : 'false'; @endphp
                <a href="{{ route('home') }}" aria-current="{{ $on('home') }}">@include('partials.icon', ['name' => 'home']) Inicio</a>
                <a href="{{ route('chat.index') }}" aria-current="{{ $on('chat.*') }}">@include('partials.icon', ['name' => 'chat']) Asistente</a>
                <a href="{{ route('predictions.index') }}" aria-current="{{ $on('predictions.*') }}">@include('partials.icon', ['name' => 'predict']) Predicción</a>
                <a href="{{ route('runs.index') }}" aria-current="{{ $on('runs.*') }}">@include('partials.icon', ['name' => 'runs']) Registros</a>
            </nav>

            <div class="side-user">
                <div>
                    <strong>{{ auth()->user()->name }}</strong>
                    <span>{{ \App\Support\Labels::role(auth()->user()->role) }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-side">@include('partials.icon', ['name' => 'logout']) Cerrar sesión</button>
                </form>
            </div>
        </aside>

        <main class="main" id="contenido">
            <div class="page">
                @if (session('status'))
                    <div class="alert alert-ok" role="status">{{ session('status') }}</div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>
    @stack('scripts')
</body>
</html>
