@php
    // Opens on the recovery pane when that is the field that failed, so the
    // error is never reported on a pane Alpine is hiding.
    //
    // Computed here and passed as a bound attribute: Blade does not compile
    // directives inside a component's attribute value, so an @js() written
    // there would reach the browser as literal text and Alpine would fail to
    // parse the whole expression.
    $startOnRecovery = $errors->has('recovery_code') ? 'true' : 'false';
@endphp

<x-admin.layout title="Two-factor authentication" bare>
    <x-admin.card padding="lg" :x-data="'{ recovery: '.$startOnRecovery.' }'">
        <h1 class="text-xl font-semibold tracking-tight">Two-factor authentication</h1>

        <form method="POST" action="{{ route('two-factor.login') }}" class="mt-6 space-y-4">
            @csrf

            <div x-show="! recovery">
                <x-admin.field
                    name="code"
                    label="Authentication code"
                    type="text"
                    help="The six-digit code from your authenticator app."
                    autocomplete="one-time-code"
                />
            </div>

            <div x-show="recovery" x-cloak>
                <x-admin.field
                    name="recovery_code"
                    label="Recovery code"
                    type="text"
                    help="One of the codes you saved when you turned two-factor on."
                />
            </div>

            <x-admin.button type="submit" full>Continue</x-admin.button>
        </form>

        <x-admin.button variant="link" type="button" class="mt-4" x-on:click="recovery = ! recovery">
            <span x-show="! recovery">Use a recovery code instead</span>
            <span x-show="recovery" x-cloak>Use an authentication code instead</span>
        </x-admin.button>
    </x-admin.card>
</x-admin.layout>
