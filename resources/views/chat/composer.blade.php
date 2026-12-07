<form method="POST" action="{{ $action }}" class="composer" data-chat>
    @csrf
    <div class="field">
        <label for="message" class="sr-only">Tu mensaje</label>
        <textarea id="message" name="message" rows="2" maxlength="{{ config('agent.max_message_length') }}" placeholder="Escribe tu consulta…" required>{{ old('message', request('prompt')) }}</textarea>
        @error('message') <p class="error">{{ $message }}</p> @enderror
    </div>
    <button type="submit" class="btn">Enviar</button>
    <p class="composer-note">Máximo {{ config('agent.max_message_length') }} caracteres. Ctrl + Enter envía el mensaje. Cada respuesta puede tardar unos segundos.</p>
</form>
