@extends('layouts.guest')

@section('title', 'Crear cuenta')

@section('content')
    <div>
        <h1>Crear cuenta</h1>
        <p class="muted">Se crea una cuenta de estudiante.</p>
    </div>

    <form method="POST" action="{{ route('register') }}">
        @csrf
        <div class="field">
            <label for="name">Nombre</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" autocomplete="name" required autofocus>
            @error('name') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="email">Correo</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="password">Contraseña <span class="hint">(mínimo 8 caracteres)</span></label>
            <input id="password" type="password" name="password" autocomplete="new-password" required>
            @error('password') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="password_confirmation">Confirmar contraseña</label>
            <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-block">Crear cuenta</button>
    </form>

    <p class="muted" style="margin:0">¿Ya tienes cuenta? <a href="{{ route('login') }}">Inicia sesión</a></p>
@endsection
