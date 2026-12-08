<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\IllegalOrderTransition;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CustomerOrderConfirmationController extends Controller
{
    public function __invoke(Request $request, Order $order): Response
    {
        if ($request->isMethod('post') && $order->status === OrderStatus::AwaitingConfirmation) {
            try {
                $order->confirm();
            } catch (IllegalOrderTransition) {
                $order->refresh();
            }
        }

        return response()->view('orders.confirm', [
            'orderNumber' => $order->order_number,
            'status' => $order->status,
            'confirmationUrl' => $request->fullUrl(),
        ], headers: [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
