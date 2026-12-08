<x-mail.layout
    :title="$order->order_number.' is on its way'"
    preheader="{{ $order->order_number }} has been dispatched."
>
    <p style="margin:0 0 16px;font-size:15px;">Your order is on its way, {{ $order->first_name }}.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
           style="border-collapse:collapse;margin:0 0 20px;background:#f6f6f4;border-radius:6px;">
        <tr>
            <td style="padding:16px;">
                <p style="margin:0 0 6px;font-size:14px;">
                    <span style="color:#6b6b6b;">Carrier</span><br>{{ $order->tracking_carrier }}
                </p>
                <p style="margin:0;font-size:14px;">
                    <span style="color:#6b6b6b;">Tracking number</span><br>
                    <strong style="letter-spacing:0.02em;">{{ $order->tracking_number }}</strong>
                </p>

                @if ($trackingUrl)
                    <p style="margin:14px 0 0;">
                        <a href="{{ $trackingUrl }}"
                           style="display:inline-block;padding:10px 16px;background:#141414;color:#ffffff;
                                  border-radius:6px;font-size:14px;text-decoration:none;">
                            Track your parcel
                        </a>
                    </p>
                @endif
            </td>
        </tr>
    </table>

    <p style="margin:0 0 20px;font-size:14px;color:#3d3d3d;">
        Going to {{ $order->fullName() }}, {{ $order->address_line1 }}, {{ $order->city }} {{ $order->postcode }}.
    </p>

    @if ($order->paid_at === null)
        <p style="margin:0 0 20px;font-size:14px;">
            {{ \App\Models\Order::CASH_ON_DELIVERY_INSTRUCTIONS }}
        </p>
    @endif

    <p style="margin:0;color:#6b6b6b;font-size:13px;">
        Your order number is {{ $order->order_number }}.
    </p>
</x-mail.layout>
