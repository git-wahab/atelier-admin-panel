@props(['title' => null, 'bare' => false])

@php
    /*
     * One line per module. Entries are added as each screen lands, so the nav
     * never links at a route that does not exist yet.
     *
     * `match` is separate from `route` because the link goes to one screen
     * while the module covers several: matching on the index route alone left
     * every create and edit screen with nothing marked as the current page.
     *
     * `hidden` keeps a module out of the nav while its routes and screens stay
     * reachable by URL. Remove the flag to bring the link back.
     */
    $modules = [
        ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'match' => 'admin.dashboard'],
        ['route' => 'admin.products.index', 'label' => 'Products', 'match' => 'admin.products.*'],
        ['route' => 'admin.collections.index', 'label' => 'Collections', 'match' => 'admin.collections.*', 'hidden' => true],
        ['route' => 'admin.orders.index', 'label' => 'Orders', 'match' => 'admin.orders.*'],
        ['route' => 'admin.messages.index', 'label' => 'Messages', 'match' => 'admin.messages.*'],
        ['route' => 'admin.discounts.index', 'label' => 'Discounts', 'match' => 'admin.discounts.*', 'hidden' => true],
        ['route' => 'admin.faqs.index', 'label' => 'FAQ', 'match' => 'admin.faqs.*'],
        ['route' => 'admin.settings.index', 'label' => 'Settings', 'match' => 'admin.settings.*'],
        ['route' => 'admin.staff.index', 'label' => 'Staff', 'match' => 'admin.staff.*'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}{{ \App\Models\Setting::value('brand_name', config('app.name')) }} admin</title>

    {{-- The font the theme names. Vite resolves and self-hosts it, but it is
         this directive that renders the @font-face rules and their preload
         links: without it the build emits the files and no page ever asks for
         one, so `--font-sans` falls through to ui-sans-serif on every screen.
         Before @vite, so the faces are known when the stylesheet arrives. --}}
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-admin-surface font-sans text-admin-ink antialiased">

@if ($bare)
    {{-- Signed out: no nav, because there is nothing to navigate to. --}}
    <main class="flex min-h-full items-center justify-center p-4">
        <div class="w-full max-w-sm">
            <x-admin.flash class="mb-4" />
            {{ $slot }}
        </div>
    </main>
@else
    {{--
        One column on a phone, two from `lg` up: the sidebar becomes a top bar
        whose links scroll sideways, rather than a fixed panel eating most of a
        375px screen. Written as one piece of markup with responsive classes, so
        there is no second copy of the nav to drift and no Alpine toggle whose
        inline `display` would fight the breakpoint.
    --}}
    <div class="flex min-h-full flex-col lg:flex-row">
        <aside class="shrink-0 border-b border-admin-border bg-admin-panel lg:w-56 lg:border-b-0 lg:border-r">
            <div class="px-4 py-4 lg:py-6">
                <a
                    href="{{ route('admin.dashboard') }}"
                    class="rounded-sm text-sm font-semibold tracking-tight
                           focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40"
                >
                    {{ \App\Models\Setting::value('brand_name', config('app.name')) }}
                </a>
            </div>

            <nav aria-label="Admin sections" class="px-2 pb-4 lg:pb-6">
                <ul class="flex gap-1 overflow-x-auto lg:block lg:space-y-1 lg:overflow-visible">
                    @foreach (collect($modules)->reject(fn (array $module) => $module['hidden'] ?? false) as $module)
                        @php $current = request()->routeIs($module['match']); @endphp
                        <li>
                            <a
                                href="{{ route($module['route']) }}"
                                @if ($current) aria-current="page" @endif
                                class="block whitespace-nowrap rounded-md px-3 py-2 text-sm
                                       focus:outline-none focus-visible:ring-2 focus-visible:ring-admin-link/40
                                       {{ $current
                                           ? 'bg-admin-surface font-medium text-admin-ink'
                                           : 'text-admin-muted hover:bg-admin-surface hover:text-admin-ink' }}"
                            >{{ $module['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-admin-border bg-admin-panel px-4 py-4 lg:px-6">
                {{-- The title is already a prop, so a screen that wants nothing
                     more than its name does not write the heading again. --}}
                <div class="min-w-0">
                    @isset($header)
                        {{ $header }}
                    @else
                        <h1 class="text-xl font-semibold tracking-tight">{{ $title }}</h1>
                    @endisset
                </div>

                @auth
                    <div class="flex shrink-0 items-center gap-3">
                        <span class="truncate text-sm text-admin-muted">{{ auth()->user()->name }}</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-admin.button variant="quiet" type="submit">Sign out</x-admin.button>
                        </form>
                    </div>
                @endauth
            </header>

            <main class="min-w-0 flex-1 p-4 lg:p-6">
                <x-admin.flash class="mb-4" />
                {{ $slot }}
            </main>
        </div>
    </div>
@endif

</body>
</html>
