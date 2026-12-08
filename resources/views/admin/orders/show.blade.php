@php
    use App\Enums\OrderStatus;

    $can = fn (OrderStatus $status) => in_array($status, $allowed, strict: true);

    /*
     * One block of text, so the copy button hands over something that can be
     * pasted straight onto a label rather than five fields to reassemble.
     */
    $addressLines = array_values(array_filter([
        $order->fullName(),
        $order->address_line1,
        $order->address_line2,
        $order->city,
        $order->postcode,
        $order->country,
    ]));
@endphp

<x-admin.layout :title="$order->order_number">
    <x-slot:header>
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-xl font-semibold tracking-tight tabular-nums">{{ $order->order_number }}</h1>

                <x-admin.badge :variant="$order->status->badgeVariant()">
                    {{ $order->status->label() }}
                </x-admin.badge>
            </div>

            <p class="mt-1 text-sm text-admin-muted">
                Placed
                <time datetime="{{ $order->created_at->toIso8601String() }}">
                    {{ $order->created_at->format('j M Y, H:i') }}
                </time>
            </p>
        </div>
    </x-slot:header>

    {{--
        Of the status moves, only the ones that are legal from here. The model
        rejects the rest whatever the screen renders — a state machine guarded
        by which buttons appear is not guarded at all — so that gate is
        convenience, not the rule.

        The row also holds resending the confirmation, which is not a move and
        is therefore always offered; its own comment below says why.
    --}}
    <section class="mb-6">
        <h2 class="sr-only">Actions</h2>

        <div class="flex flex-wrap items-center gap-3">
            @if ($allowed === [])
                <p class="text-sm text-admin-muted">
                    An order that is {{ \Illuminate\Support\Str::lower($order->status->label()) }}
                    is finished: there is no status left to move it to.
                </p>
            @else
                @if ($can(OrderStatus::ReadyToDelivery))
                    <form method="POST" action="{{ route('admin.orders.confirm', $order) }}">
                        @csrf
                        <x-admin.button type="submit">Confirm order</x-admin.button>
                    </form>
                @endif

                @if ($can(OrderStatus::Shipped))
                    <x-admin.confirm
                        tone="neutral"
                        method="POST"
                        :action="route('admin.orders.ship', $order)"
                        :open="$errors->hasAny(['tracking_carrier', 'tracking_number'])"
                        trigger="Mark shipped"
                        title="Mark {{ $order->order_number }} shipped?"
                        message="The carrier and tracking number go to the customer. An order marked shipped with neither is unanswerable when they ask where their parcel is."
                        confirm-label="Mark shipped"
                    >
                        <x-admin.field name="tracking_carrier" label="Carrier" required maxlength="80" />
                        <x-admin.field name="tracking_number" label="Tracking number" required maxlength="120" />
                    </x-admin.confirm>
                @endif

                @if ($can(OrderStatus::Delivered))
                    <x-admin.confirm
                        tone="neutral"
                        method="POST"
                        :action="route('admin.orders.deliver', $order)"
                        trigger="Mark delivered"
                        title="Mark {{ $order->order_number }} delivered?"
                        message="Confirm that the parcel was delivered and payment was collected."
                        confirm-label="Mark delivered"
                    />
                @endif

                @if ($can(OrderStatus::Refunded))
                    <x-admin.confirm
                        method="POST"
                        :action="route('admin.orders.refund', $order)"
                        :open="$errors->hasAny(['amount', 'refund_note'])"
                        trigger="Refund"
                        title="Refund {{ $order->order_number }}?"
                        message="Nothing is restocked: a returned garment may not be resellable, so put it back by hand through a stock adjustment once you have seen it."
                        confirm-label="Refund"
                    >
                        <x-admin.field
                            name="amount"
                            label="Amount"
                            type="number"
                            :value="\App\Support\Money::toDecimal($order->total_minor)"
                            required
                            step="0.01"
                            min="0.01"
                            :help="'At most the order total, '.\App\Support\Money::format($order->total_minor).'.'"
                        />
                        <x-admin.field name="refund_note" label="Note" type="textarea" rows="2" maxlength="500" />
                    </x-admin.confirm>
                @endif

                @if ($can(OrderStatus::Cancelled))
                    <x-admin.confirm
                        method="POST"
                        :action="route('admin.orders.cancel', $order)"
                        :open="$errors->hasAny(['reason', 'cancel_note'])"
                        trigger="Cancel this order"
                        title="Cancel {{ $order->order_number }}?"
                        message="Its units go back into stock, and the reason is the only record of why this happened once the week is over."
                        confirm-label="Cancel the order"
                    >
                        <x-admin.field
                            name="reason"
                            label="Reason"
                            type="select"
                            placeholder="Choose a reason"
                            required
                            :options="$reasons"
                        />
                        <x-admin.field name="cancel_note" label="Note" type="textarea" rows="2" maxlength="500" />
                    </x-admin.confirm>
                @endif
            @endif

            {{-- Outside the transition gate on purpose: resending is not a
                 status change, so a finished order must still offer it. It is
                 the most common thing support is asked for, and a dialog in
                 front of it would be friction on the one action that wants
                 none. --}}
            <form method="POST" action="{{ route('admin.orders.confirmation', $order) }}">
                @csrf
                <x-admin.button variant="quiet" type="submit">Resend order email</x-admin.button>
            </form>

            @if ($order->confirmation_sent_at)
                <p class="text-sm text-admin-muted">
                    Last sent
                    {{-- The full stop sits against the time, or Blade's newline
                         lands between them and reads as a stray gap. --}}
                    <time datetime="{{ $order->confirmation_sent_at->toIso8601String() }}"
                    >{{ $order->confirmation_sent_at->format('j M Y, H:i') }}</time>.
                </p>
            @endif
        </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <section class="min-w-0">
                <h2 class="text-base font-semibold tracking-tight">Items</h2>
                <p class="mt-1 text-sm text-admin-muted">
                    What was charged, as it stood on the day. These are the order’s own
                    rows, not live product data: a price or a name changed since does not
                    change what this customer agreed to pay.
                </p>

                <x-admin.table class="mt-3" caption="The items on this order, as charged">
                    <x-slot:head>
                        <th scope="col" class="px-4 py-2 font-medium">Product</th>
                        <th scope="col" class="px-4 py-2 font-medium">Size</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Unit</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Qty</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Line</th>
                    </x-slot:head>

                    @foreach ($order->items as $item)
                        <tr>
                            <th scope="row" class="px-4 py-2 font-normal">
                                {{ $item->product_name }}
                                <span class="block text-xs text-admin-muted">{{ $item->product_slug }}</span>
                            </th>
                            <td class="px-4 py-2">{{ $item->size }}</td>
                            <td class="px-4 py-2 text-right">
                                <x-admin.money :minor="$item->unit_price_minor" />
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $item->qty }}</td>
                            <td class="px-4 py-2 text-right">
                                <x-admin.money :minor="$item->line_total_minor" />
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>
            </section>

            <section>
                <h2 class="text-base font-semibold tracking-tight">Totals</h2>

                <x-admin.card class="mt-3">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-admin-muted">Subtotal</dt>
                            <dd><x-admin.money :minor="$order->subtotal_minor" /></dd>
                        </div>

                        @if ($order->discount_minor > 0)
                            <div class="flex justify-between gap-4">
                                <dt class="text-admin-muted">
                                    Discount
                                    @if ($order->discount_code)
                                        <span class="font-medium text-admin-ink">{{ $order->discount_code }}</span>
                                    @endif
                                </dt>
                                <dd>−<x-admin.money :minor="$order->discount_minor" /></dd>
                            </div>
                        @endif

                        <div class="flex justify-between gap-4">
                            <dt class="text-admin-muted">Shipping</dt>
                            <dd><x-admin.money :minor="$order->shipping_minor" /></dd>
                        </div>

                        <div class="flex justify-between gap-4">
                            <dt class="text-admin-muted">Tax</dt>
                            <dd><x-admin.money :minor="$order->tax_minor" /></dd>
                        </div>

                        <div class="flex justify-between gap-4 border-t border-admin-border pt-2 font-semibold">
                            <dt>Total</dt>
                            <dd><x-admin.money :minor="$order->total_minor" /></dd>
                        </div>

                        @if ($order->refunded_minor > 0)
                            <div class="flex justify-between gap-4 text-admin-danger">
                                <dt>Refunded</dt>
                                <dd><x-admin.money :minor="$order->refunded_minor" /></dd>
                            </div>
                        @endif
                    </dl>
                </x-admin.card>
            </section>

        </div>

        <div class="min-w-0 space-y-6">
            <section>
                <h2 class="text-base font-semibold tracking-tight">Customer and delivery</h2>

                {{-- The type size sits on a wrapper, not on the card: the
                     card owns its own, and two would leave the winner to
                     whichever Tailwind happened to write later. --}}
                <x-admin.card class="mt-3">
                    <div class="space-y-4 text-sm">
                        <div>
                            <p class="text-xs font-medium text-admin-muted">Email</p>
                            <x-admin.button variant="link" :href="'mailto:'.$order->email">
                                {{ $order->email }}
                            </x-admin.button>
                        </div>

                        @if ($order->phone)
                            <div>
                                <p class="text-xs font-medium text-admin-muted">Phone</p>
                                <x-admin.button variant="link" :href="'tel:'.$order->phone">
                                    {{ $order->phone }}
                                </x-admin.button>
                            </div>
                        @endif

                        {{-- Copied as one block, because the next thing staff do with
                             an address is paste it onto a label. The button says what
                             happened: a copy with no feedback is indistinguishable
                             from a copy that failed. --}}
                        <div x-data="{ copied: false }">
                            <div class="flex items-baseline justify-between gap-3">
                                <p class="text-xs font-medium text-admin-muted">Delivery address</p>

                                <x-admin.button
                                    variant="link"
                                    x-on:click="
                                        navigator.clipboard.writeText($refs.address.innerText.trim())
                                            .then(() => { copied = true; setTimeout(() => copied = false, 2000) })
                                    "
                                >
                                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                                </x-admin.button>
                            </div>

                            <address x-ref="address" class="mt-1 not-italic">
                                @foreach ($addressLines as $line)
                                    <span class="block">{{ $line }}</span>
                                @endforeach
                            </address>
                        </div>

                        @if ($order->customer_note)
                            <div>
                                <p class="text-xs font-medium text-admin-muted">What the customer wrote</p>
                                <p class="mt-1 whitespace-pre-line">{{ $order->customer_note }}</p>
                            </div>
                        @endif
                    </div>
                </x-admin.card>
            </section>

            <section>
                <h2 class="text-base font-semibold tracking-tight">Staff note</h2>
                <p class="mt-1 text-sm text-admin-muted">
                    Never shown to the customer and never sent in any response.
                </p>

                <form method="POST" action="{{ route('admin.orders.note', $order) }}" class="mt-3">
                    @csrf
                    @method('PUT')

                    <x-admin.card class="space-y-3">
                        <x-admin.field
                            name="admin_note"
                            label="Note"
                            hide-label
                            type="textarea"
                            :value="$order->admin_note"
                            rows="4"
                            maxlength="2000"
                            placeholder="What support agreed, what the courier said, why the address changed."
                        />

                        <x-admin.button type="submit">Save note</x-admin.button>
                    </x-admin.card>
                </form>
            </section>

            <section class="min-w-0">
                <h2 class="text-base font-semibold tracking-tight">Other orders from this address</h2>
                <p class="mt-1 text-sm text-admin-muted">
                    With no customer account, this is the whole of the history there is.
                </p>

                @if ($otherOrders->isEmpty())
                    <x-admin.empty-state class="mt-3" message="None — this is their first order." />
                @else
                    <x-admin.table class="mt-3" caption="Other orders from the same email address">
                        <x-slot:head>
                            <th scope="col" class="px-4 py-2 font-medium">Order</th>
                            <th scope="col" class="px-4 py-2 font-medium">Status</th>
                            <th scope="col" class="px-4 py-2 text-right font-medium">Total</th>
                        </x-slot:head>

                        @foreach ($otherOrders as $other)
                            <tr>
                                <th scope="row" class="px-4 py-2 font-normal">
                                    <x-admin.button variant="link" :href="route('admin.orders.show', $other)">
                                        {{ $other->order_number }}
                                    </x-admin.button>
                                    <span class="block text-xs text-admin-muted">
                                        {{ $other->created_at->format('j M Y') }}
                                    </span>
                                </th>
                                <td class="px-4 py-2">
                                    <x-admin.badge :variant="$other->status->badgeVariant()">
                                        {{ $other->status->label() }}
                                    </x-admin.badge>
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <x-admin.money :minor="$other->total_minor" />
                                </td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </section>
        </div>
    </div>

    <section class="mt-6">
        <h2 class="text-base font-semibold tracking-tight">History</h2>
        <p class="mt-1 text-sm text-admin-muted">
            Who moved this order, when, and why. Written on every change and never edited.
        </p>

        @if ($order->statusEvents->isEmpty())
            <x-admin.empty-state class="mt-3" message="Nothing has moved since it was placed." />
        @else
            <x-admin.card class="mt-3">
                <ol class="space-y-4">
                    @foreach ($order->statusEvents as $event)
                        <li class="border-l-2 border-admin-border pl-4 text-sm">
                            <p>
                                <span class="font-medium">
                                    {{ \App\Enums\OrderStatus::historyLabel($event->to_status) }}
                                </span>
                                <span class="text-admin-muted">
                                    from {{ \App\Enums\OrderStatus::historyLabel($event->from_status) }}
                                </span>
                            </p>
                            <p class="text-xs text-admin-muted">
                                <time datetime="{{ $event->created_at->toIso8601String() }}">
                                    {{ $event->created_at->format('j M Y, H:i') }}
                                </time>
                                ·
                                {{-- A change with nobody against it came from the
                                     storefront, not from a person. --}}
                                {{ $event->user?->name ?? ($event->to_status === OrderStatus::ReadyToDelivery->value ? 'Customer via email' : 'the storefront') }}
                            </p>
                            @if ($event->reason)
                                <p class="mt-1 text-xs text-admin-muted">
                                    Reason:
                                    {{ \App\Enums\CancellationReason::tryFrom($event->reason)?->label() ?? $event->reason }}
                                </p>
                            @endif
                            @if ($event->note)
                                <p class="mt-1 text-xs">{{ $event->note }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </x-admin.card>
        @endif
    </section>
</x-admin.layout>
