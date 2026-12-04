{{-- Verificacion anti-bots de Cloudflare Turnstile. Solo aparece cuando hay llaves configuradas. --}}
@php($turnstileKey = trim((string) config('services.turnstile.site_key')))
@if ($turnstileKey !== '' && trim((string) config('services.turnstile.secret_key')) !== '')
    {{-- wire:ignore: en formularios Livewire (registro) el re-render no debe borrar el widget. --}}
    <div wire:ignore class="flex flex-col items-center gap-1" data-turnstile>
        <div class="cf-turnstile" data-sitekey="{{ $turnstileKey }}" data-language="es" data-theme="light" data-size="flexible"></div>
        @once
            <script @nonce src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        @endonce
    </div>
    @error('turnstile')
        <p class="text-center text-sm font-semibold text-red-700">{{ $message }}</p>
    @enderror
@endif
