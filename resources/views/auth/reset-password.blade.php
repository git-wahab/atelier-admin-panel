<x-admin.layout title="Choose a new password" bare>
    <x-admin.card padding="lg">
        <h1 class="text-xl font-semibold tracking-tight">Choose a new password</h1>

        <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <x-admin.field
                name="email"
                label="Email address"
                type="email"
                :value="$request->email"
                required
            />
            <x-admin.field name="password" label="New password" type="password" required />
            <x-admin.field
                name="password_confirmation"
                label="Confirm new password"
                type="password"
                required
            />

            <x-admin.button type="submit" full>Save the new password</x-admin.button>
        </form>
    </x-admin.card>
</x-admin.layout>
