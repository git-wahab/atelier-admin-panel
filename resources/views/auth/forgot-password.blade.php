<x-admin.layout title="Reset your password" bare>
    <x-admin.card padding="lg">
        <h1 class="text-xl font-semibold tracking-tight">Reset your password</h1>
        <p class="mt-1 text-sm text-admin-muted">
            We will email you a link to choose a new one.
        </p>

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
            @csrf

            <x-admin.field name="email" label="Email address" type="email" required />

            <x-admin.button type="submit" full>Email the link</x-admin.button>
        </form>

        <p class="mt-4 text-sm">
            <x-admin.button variant="link" :href="route('login')">Back to sign in</x-admin.button>
        </p>
    </x-admin.card>
</x-admin.layout>
