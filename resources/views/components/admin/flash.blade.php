{{--
    The message after a redirect. Every admin form redirects back rather than
    rendering a result page, so this is the only place a result is reported.
--}}
@php
    $messages = array_filter([
        'status' => session('status'),
        'error' => session('error'),
    ]);
@endphp

@if ($messages !== [])
    <div {{ $attributes->merge(['class' => 'space-y-2']) }}>
        @foreach ($messages as $key => $message)
            <p
                role="status"
                class="rounded-md px-4 py-3 text-sm {{ $key === 'error'
                    ? 'bg-admin-danger/10 text-admin-danger'
                    : 'bg-admin-success/10 text-admin-success' }}"
            >{{ $message }}</p>
        @endforeach
    </div>
@endif
