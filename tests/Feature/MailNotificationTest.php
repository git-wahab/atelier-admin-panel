<?php

use App\Actions\SendOrderConfirmation;
use App\Enums\CancellationReason;
use App\Mail\ContactMessageReceived;
use App\Mail\NewOrderForStaff;
use App\Mail\OrderCancelled;
use App\Mail\OrderConfirmation;
use App\Mail\OrderConfirmed;
use App\Mail\OrderPaid;
use App\Mail\OrderShipped;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Mail::fake();
});

function orderable(int $stock = 10): Product
{
    $product = Product::factory()->create([
        'slug' => 'whispering-crane-bird',
        'name' => 'Whispering Crane Bird',
        'price_minor' => 12000,
    ]);

    ProductVariant::factory()->for($product)->size('M')->create(['stock' => $stock]);

    return $product;
}

function placeOrderViaApi(array $overrides = []): string
{
    return postJson('/api/v1/orders', [
        'items' => [['slug' => 'whispering-crane-bird', 'size' => 'M', 'qty' => 1]],
        'email' => 'ada@example.com',
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'address1' => '1 Analytical Way',
        'city' => 'London',
        'postcode' => 'W1 1AA',
        'country' => 'United Kingdom',
        ...$overrides,
    ])->assertCreated()->json('data.orderNumber');
}

/** An order with a line on it, for the transition mails. */
function mailableOrder(array $overrides = []): Order
{
    $order = Order::factory()->create(['email' => 'ada@example.com', ...$overrides]);
    OrderItem::factory()->for($order)->create();

    return $order;
}

it('queues a confirmation to the customer when an order is placed', function () {
    orderable();

    $number = placeOrderViaApi();

    Mail::assertQueued(
        OrderConfirmation::class,
        fn (OrderConfirmation $mail) => $mail->hasTo('ada@example.com')
            && $mail->order->order_number === $number,
    );
});

it('queues nothing to staff when every account is deactivated', function () {
    orderable();
    User::factory()->create(['is_active' => false]);

    placeOrderViaApi();

    /* A shop with nobody signed in is a state the panel allows, and a mail
       send must not throw on it. */
    Mail::assertNotQueued(NewOrderForStaff::class);
});

it('tells every active staff member about a new order, and no deactivated one', function () {
    orderable();

    $active = User::factory()->create(['email' => 'grace@shop.test', 'is_active' => true]);
    $gone = User::factory()->create(['email' => 'former@shop.test', 'is_active' => false]);

    placeOrderViaApi();

    Mail::assertQueued(
        NewOrderForStaff::class,
        fn (NewOrderForStaff $mail) => $mail->hasTo($active->email) && ! $mail->hasTo($gone->email),
    );
});

it('does not send a second confirmation when the same order is confirmed again', function () {
    orderable(stock: 10);

    placeOrderViaApi();
    Mail::assertQueuedCount(1);

    /* The guard is on the automatic path: dispatching it again for an order
       already confirmed must not write to the customer twice. */
    app(SendOrderConfirmation::class)->handle(Order::query()->sole());

    Mail::assertQueuedCount(1);
});

it('records when the confirmation was sent', function () {
    orderable();
    placeOrderViaApi();

    expect(Order::query()->sole()->confirmation_sent_at)->not->toBeNull();
});

it('asks the customer to confirm and explains cash on delivery', function () {
    orderable();
    Setting::put('payment_instructions', 'Transfer to 00-00-00 / 12345678.', group: 'commerce');

    placeOrderViaApi();

    Mail::assertQueued(OrderConfirmation::class, function (OrderConfirmation $mail) {
        $rendered = $mail->render();

        return str_contains($rendered, 'Confirm your order')
            && str_contains($rendered, Order::CASH_ON_DELIVERY_INSTRUCTIONS)
            && ! str_contains($rendered, 'Transfer to 00-00-00 / 12345678.');
    });
});

it('renders a plain-text alternative carrying the order number and total', function () {
    orderable();
    $number = placeOrderViaApi();

    Mail::assertQueued(OrderConfirmation::class, function (OrderConfirmation $mail) use ($number) {
        /*
         * Rendered, not merely declared. Confirmations get forwarded, printed
         * and read in clients that strip HTML, and a text part that throws on
         * render is the same as no confirmation at all.
         */
        $content = $mail->content();
        $body = view($content->text, [...$content->with, 'order' => $mail->order])->render();

        return str_contains($body, $number)
            && str_contains($body, '$120.00')
            && str_contains($body, $content->with['confirmationUrl'])
            && str_contains($body, Order::CASH_ON_DELIVERY_INSTRUCTIONS);
    });
});

it('queues the confirmed mail when an order is confirmed', function () {
    $order = mailableOrder();

    $order->confirm();

    Mail::assertQueued(OrderConfirmed::class, fn (OrderConfirmed $mail) => $mail->hasTo('ada@example.com'));
});

it('queues the shipped mail with the tracking number on it', function () {
    $order = mailableOrder(['status' => 'ready_to_delivery']);

    $order->markShipped('Royal Mail', 'RM123456789GB');

    Mail::assertQueued(OrderShipped::class, function (OrderShipped $mail) {
        return str_contains($mail->render(), 'RM123456789GB')
            && str_contains($mail->render(), 'Royal Mail')
            && str_contains($mail->render(), Order::CASH_ON_DELIVERY_INSTRUCTIONS);
    });
});

it('links to the carrier only when a tracking template is set', function () {
    Setting::put('tracking_url_template', 'https://track.example/{number}', group: 'commerce');

    $order = mailableOrder(['status' => 'ready_to_delivery']);
    $order->markShipped('Royal Mail', 'RM123');

    Mail::assertQueued(
        OrderShipped::class,
        fn (OrderShipped $mail) => str_contains($mail->render(), 'https://track.example/RM123'),
    );
});

it('queues the cancelled mail and never repeats a reason that must not be said', function () {
    $order = mailableOrder();

    $order->cancel(CancellationReason::FraudSuspected);

    Mail::assertQueued(OrderCancelled::class, function (OrderCancelled $mail) {
        $rendered = $mail->render();

        /*
         * Accusing a customer of fraud in writing is a liability whether or
         * not the suspicion was right. The internal reason stays on the audit
         * trail.
         */
        return ! str_contains(strtolower($rendered), 'fraud')
            && str_contains($rendered, 'We were not able to complete it.');
    });
});

it('does not write to the customer when an order is refunded', function () {
    $order = mailableOrder(['status' => 'delivered', 'paid_at' => now()]);

    $order->refund(1000);

    /* The money arriving back is the message, and the shop agreed it first. */
    Mail::assertNothingQueued();
});

it('tells staff about a contact message, with the senders address as the reply-to', function () {
    User::factory()->create(['email' => 'grace@shop.test', 'is_active' => true]);

    postJson('/api/v1/contact', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'topic' => 'Sizing',
        'message' => 'Which size should I pick if I am between two?',
    ])->assertCreated();

    Mail::assertQueued(
        ContactMessageReceived::class,
        fn (ContactMessageReceived $mail) => $mail->hasTo('grace@shop.test')
            && $mail->hasReplyTo('ada@example.com'),
    );
});

it('renders every mail, both parts, rather than only addressing them', function () {
    User::factory()->create(['is_active' => true]);
    orderable();
    placeOrderViaApi();

    postJson('/api/v1/contact', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'topic' => 'Sizing',
        'message' => 'Which size should I pick if I am between two?',
    ])->assertCreated();

    $order = Order::query()->sole();
    $order->forceFill(['tracking_carrier' => 'Royal Mail', 'tracking_number' => 'RM1']);

    $mails = [
        new OrderConfirmation($order),
        new NewOrderForStaff($order),
        new OrderConfirmed($order),
        new OrderPaid($order),
        new OrderShipped($order),
        new OrderCancelled($order, CancellationReason::OutOfStock),
        new ContactMessageReceived(ContactMessage::query()->sole()),
    ];

    /*
     * Rendering is the assertion. Laravel injects its own Message object into
     * every mail view as `$message`, so a mailable with a property of that
     * name has it silently shadowed — and nothing addressed-only would ever
     * notice, because the view is not built until something sends it.
     */
    foreach ($mails as $mail) {
        $content = $mail->content();

        expect($mail->render())->toBeString()->not->toBe('')
            ->and(view($content->text, $content->with)->render())->toBeString()->not->toBe('');
    }
});

it('sends nothing at all for a contact message that trips the honeypot', function () {
    User::factory()->create(['is_active' => true]);

    postJson('/api/v1/contact', [
        'name' => 'Bot',
        'email' => 'bot@example.com',
        'topic' => 'Deals',
        'message' => 'Buy my backlinks please.',
        'website' => 'http://spam.example',
    ])->assertCreated();

    Mail::assertNothingQueued();
});

it('resends the confirmation from the order screen, past the once-only guard', function () {
    orderable();
    placeOrderViaApi();

    $order = Order::query()->sole();
    $staff = User::factory()->create(['is_active' => true]);

    actingAs($staff)
        ->post(route('admin.orders.confirmation', $order))
        ->assertRedirect()
        ->assertSessionHas('status', "Order email resent to {$order->email}.");

    /* The original plus the resend: the button's whole purpose is to repeat. */
    Mail::assertQueuedCount(2);
});

it('does not let a signed-out visitor resend somebody elses confirmation', function () {
    $order = mailableOrder();

    post(route('admin.orders.confirmation', $order))->assertRedirect(route('login'));

    Mail::assertNothingQueued();
});
