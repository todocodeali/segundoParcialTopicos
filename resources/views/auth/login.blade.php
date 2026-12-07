@extends('layouts.guest')

@section('title', 'Iniciar sesión')

@section('content')
    <div>
        <h1>Iniciar sesión</h1>
        <p class="muted">Entra para hablar con el asistente y ver tus registros.</p>
    </div>

    <form method="POST" action="{{ route('login') }}">
        @csrf
        <div class="field">
            <label for="email">Correo</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="password">Contraseña</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
            @error('password') <p class="error">{{ $message }}</p> @enderror
        </div>
        <label class="check"><input type="checkbox" name="remember" value="1"> Mantener la sesión iniciada</label>
        <button type="submit" class="btn btn-block">Entrar</button>
    </form>

    <p class="muted" style="margin:0">¿No tienes cuenta? <a href="{{ route('register') }}">Regístrate</a></p>

    <div class="demo-box">
        <strong>Cuentas de demostración</strong> (contraseña <code>password</code>):<br>
        estudiante@demo.test · tutor@demo.test · admin@demo.test
    </div>
@endsection
