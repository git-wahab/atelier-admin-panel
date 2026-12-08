<?php

use App\Enums\OrderStatus;
use App\Mail\OrderConfirmation;
use App\Mail\OrderConfirmed;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

it('confirms a cash-on-delivery order once from the email link', function () {
    Mail::fake();
    $order = Order::factory()->create();
    $link = (new OrderConfirmation($order))->content()->with['confirmationUrl'];

    $this->get($link)
        ->assertOk()
        ->assertSee('Confirm your order')
        ->assertSee('action="'.e($link).'"', escape: false);

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingConfirmation);

    $this->post($link)->assertOk()->assertSee('Order confirmed')->assertSee('Ready to Delivery');
    $this->post($link)->assertOk()->assertSee('Order confirmed');

    expect($order->fresh()->status)->toBe(OrderStatus::ReadyToDelivery)
        ->and($order->fresh()->paid_at)->toBeNull();

    $event = $order->statusEvents()->sole();
    expect($event->to_status)->toBe(OrderStatus::ReadyToDelivery->value)
        ->and($event->user_id)->toBeNull();
    Mail::assertQueued(OrderConfirmed::class, 1);
});

it('rejects unsigned, altered and expired confirmation links with 403', function () {
    Mail::fake();
    $order = Order::factory()->create();
    $other = Order::factory()->create();
    $params = ['order' => $order->order_number];
    $valid = URL::temporarySignedRoute('orders.confirm', now()->addWeek(), $params);
    $forged = str_replace($order->order_number, $other->order_number, $valid);
    $expired = URL::temporarySignedRoute('orders.confirm', now()->subMinute(), $params);

    $this->post(route('orders.confirm', $params))->assertForbidden();
    $this->post($forged)->assertForbidden();
    $this->post($expired)->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingConfirmation)
        ->and($other->fresh()->status)->toBe(OrderStatus::AwaitingConfirmation);
    Mail::assertNothingQueued();
});

it('keeps a cancelled order cancelled when an earlier confirmation link is submitted', function () {
    Mail::fake();
    $order = Order::factory()->cancelled()->create();
    $link = URL::temporarySignedRoute('orders.confirm', now()->addWeek(), ['order' => $order->order_number]);

    $this->post($link)->assertOk()->assertSee('Order cancelled');

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
    Mail::assertNothingQueued();
});
