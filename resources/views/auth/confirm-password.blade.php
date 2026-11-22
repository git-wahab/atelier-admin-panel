<x-admin.layout title="Confirm your password" bare>
    <x-admin.card padding="lg">
        <h1 class="text-xl font-semibold tracking-tight">Confirm your password</h1>
        <p class="mt-1 text-sm text-admin-muted">
            Please confirm your password before continuing.
        </p>

        <form method="POST" action="{{ route('password.confirm') }}" class="mt-6 space-y-4">
            @csrf

            <x-admin.field name="password" label="Password" type="password" required />

            <x-admin.button type="submit" full>Confirm</x-admin.button>
        </form>
    </x-admin.card>
</x-admin.layout>
