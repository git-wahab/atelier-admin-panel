<x-admin.layout title="Sign in" bare>
    <x-admin.card padding="lg">
        <h1 class="text-xl font-semibold tracking-tight">Sign in</h1>
        <p class="mt-1 text-sm text-admin-muted">Staff access only.</p>

        <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
            @csrf

            <x-admin.field name="email" label="Email address" type="email" required />
            <x-admin.field name="password" label="Password" type="password" required />

            <x-admin.field name="remember" label="Remember me" type="checkbox" />

            <x-admin.button type="submit" full>Sign in</x-admin.button>
        </form>

        <p class="mt-4 text-sm">
            <x-admin.button variant="link" :href="route('password.request')">
                Forgot your password?
            </x-admin.button>
        </p>
    </x-admin.card>
</x-admin.layout>
