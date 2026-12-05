<x-mail.layout
    :title="'Your order '.$order->order_number"
    preheader="Keep this email: {{ $order->order_number }} is how you look your order up."
>
    <p style="margin:0 0 16px;font-size:15px;">Thank you, {{ $order->first_name }}.</p>

    {{-- The number is set apart rather than run into a sentence, because this
         is the thing the customer will come back for. There is no account to
         log into: this number and the address below are the only way back to
         the order. --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
           style="border-collapse:collapse;margin:0 0 20px;background:#f6f6f4;border-radius:6px;">
        <tr>
            <td style="padding:16px;text-align:center;">
                <p style="margin:0 0 4px;color:#6b6b6b;font-size:12px;letter-spacing:0.06em;text-transform:uppercase;">
                    Your order number
                </p>
                <p style="margin:0;font-size:22px;font-weight:600;letter-spacing:0.02em;">
                    {{ $order->order_number }}
                </p>
                <p style="margin:8px 0 0;color:#6b6b6b;font-size:13px;">
                    Keep this email. You will need this number and your email address to look the order up.
                </p>
            </td>
        </tr>
    </table>

    @if (trim($paymentInstructions) !== '')
        <p style="margin:0 0 8px;font-size:15px;font-weight:600;">How to pay</p>
        <p style="margin:0 0 20px;font-size:14px;white-space:pre-line;">{{ $paymentInstructions }}</p>
    @endif

    <p style="margin:0 0 8px;font-size:15px;font-weight:600;">What you ordered</p>
    <x-mail.items :order="$order" />

    <p style="margin:0 0 8px;font-size:15px;font-weight:600;">Delivery address</p>
    <p style="margin:0 0 20px;font-size:14px;color:#3d3d3d;">
        {{ $order->fullName() }}<br>
        {{ $order->address_line1 }}<br>
        @if ($order->address_line2){{ $order->address_line2 }}<br>@endif
        {{ $order->city }}<br>
        {{ $order->postcode }}<br>
        {{ $order->country }}
    </p>

    <p style="margin:0;color:#6b6b6b;font-size:13px;">
        If anything here is wrong, reply to this email and we will put it right before it ships.
    </p>
</x-mail.layout>
