<?php

namespace App\Models;

use App\Enums\CancellationReason;
use App\Enums\OrderStatus;
use App\Enums\StockAdjustmentReason;
use App\Exceptions\IllegalOrderTransition;
use App\Mail\OrderCancelled;
use App\Mail\OrderConfirmed;
use App\Mail\OrderShipped;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

#[Fillable([
    'order_number', 'status', 'email', 'first_name', 'last_name', 'phone',
    'address_line1', 'address_line2', 'city', 'postcode', 'country',
    'subtotal_minor', 'discount_minor', 'shipping_minor', 'tax_minor',
    'total_minor', 'currency', 'discount_code_id', 'discount_code',
    'customer_note', 'admin_note', 'ip_hash', 'user_agent',
])]
#[Hidden(['admin_note', 'ip_hash', 'user_agent'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    public const CASH_ON_DELIVERY_INSTRUCTIONS = 'Pay in cash when your order is delivered.';

    /**
     * Crockford base32 without the ambiguous glyphs, so a number read aloud
     * over the phone does not turn into a different one.
     */
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'shipping_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'refunded_minor' => 'integer',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'refunded_at' => 'datetime',
            'confirmation_sent_at' => 'datetime',
        ];
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderStatusEvent, $this> */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class)->oldest('created_at');
    }

    /** @return BelongsTo<DiscountCode, $this> */
    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    #[Scope]
    protected function status(Builder $query, OrderStatus $status): void
    {
        $query->where('status', $status);
    }

    /**
     * The two things staff have in front of them when they go looking: the
     * number a customer read out, and the address they wrote from.
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';

        $query->where(function (Builder $query) use ($like) {
            $query->where('order_number', 'like', $like)
                ->orWhere('email', 'like', $like);
        });
    }

    /**
     * Other orders from the same address. With no customer account this is the
     * only form of customer history guest checkout allows.
     *
     * @return Builder<self>
     */
    public function otherOrdersFromSameEmail(): Builder
    {
        return static::query()
            ->where('email', $this->email)
            ->whereKeyNot($this->getKey())
            ->latest('created_at');
    }

    /**
     * An unguessable customer-facing number. The order number is half the
     * lookup credential, so it cannot be derived from the primary key.
     *
     * 256 is divisible by 32, so mapping a random byte onto the alphabet
     * carries no modulo bias.
     */
    public static function generateOrderNumber(): string
    {
        do {
            $bytes = random_bytes(6);
            $number = 'AT-';

            for ($i = 0; $i < 6; $i++) {
                $number .= self::ALPHABET[ord($bytes[$i]) % 32];
            }
        } while (static::query()->where('order_number', $number)->exists());

        return $number;
    }

    public function confirm(?User $by = null): OrderStatusEvent
    {
        return $this->transitionTo(OrderStatus::ReadyToDelivery, $by);
    }

    /**
     * A shipped order with no tracking is unanswerable when the customer asks
     * where their parcel is, so both are required before it will save.
     */
    public function markShipped(string $carrier, string $trackingNumber, ?User $by = null): OrderStatusEvent
    {
        if (trim($carrier) === '' || trim($trackingNumber) === '') {
            throw new InvalidArgumentException('Marking an order shipped requires a carrier and a tracking number.');
        }

        return $this->transitionTo(OrderStatus::Shipped, $by, note: null, attributes: [
            'tracking_carrier' => $carrier,
            'tracking_number' => $trackingNumber,
        ]);
    }

    public function markDelivered(User $by): OrderStatusEvent
    {
        return $this->transitionTo(OrderStatus::Delivered, $by);
    }

    /**
     * Cancelling returns the order's units to stock, once, inside the same
     * transaction that sets cancelled_at.
     */
    public function cancel(CancellationReason $reason, ?User $by = null, ?string $note = null): OrderStatusEvent
    {
        return $this->transitionTo(OrderStatus::Cancelled, $by, $reason->value, $note);
    }

    /**
     * Refunding deliberately does not restock: a returned garment may not be
     * resellable, so staff restock by hand through a stock adjustment.
     */
    public function refund(int $amountMinor, ?User $by = null, ?string $note = null): OrderStatusEvent
    {
        if ($amountMinor < 1 || $amountMinor > $this->total_minor) {
            throw new InvalidArgumentException('A refund must be between one cent and the order total.');
        }

        return $this->transitionTo(OrderStatus::Refunded, $by, note: $note, attributes: [
            'refunded_minor' => $amountMinor,
        ]);
    }

    /** @return list<OrderStatus> */
    public function allowedTransitions(): array
    {
        $transitions = $this->status->allowedTransitions();

        if ($this->paid_at !== null && in_array($this->status, [OrderStatus::ReadyToDelivery, OrderStatus::Shipped], strict: true)) {
            $transitions[] = OrderStatus::Refunded;
        }

        return $transitions;
    }

    /**
     * The one path every status change takes. Illegal moves are rejected here
     * rather than merely hidden in the interface, because a state machine
     * guarded only by which buttons render is not guarded at all.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function transitionTo(
        OrderStatus $to,
        ?User $by = null,
        ?string $reason = null,
        ?string $note = null,
        array $attributes = [],
    ): OrderStatusEvent {
        if ($to === OrderStatus::Cancelled && $reason === null) {
            throw new InvalidArgumentException('Cancelling an order requires a reason.');
        }

        if ($to === OrderStatus::Delivered && $by === null) {
            throw new InvalidArgumentException('Staff must record delivery.');
        }

        $event = DB::transaction(function () use ($to, $by, $reason, $note, $attributes) {
            /** @var self $order */
            $order = static::query()->lockForUpdate()->findOrFail($this->getKey());
            $from = $order->status;

            if (! in_array($to, $order->allowedTransitions(), strict: true)) {
                throw new IllegalOrderTransition($from, $to);
            }

            $timestamp = now();
            $timestampColumn = match ($to) {
                OrderStatus::Delivered => 'delivered_at',
                OrderStatus::Shipped => 'shipped_at',
                OrderStatus::Cancelled => 'cancelled_at',
                OrderStatus::Refunded => 'refunded_at',
                OrderStatus::AwaitingConfirmation, OrderStatus::ReadyToDelivery => null,
            };

            $order->forceFill([
                ...$attributes,
                'status' => $to,
                ...($timestampColumn ? [$timestampColumn => $timestamp] : []),
                ...($to === OrderStatus::Delivered ? ['paid_at' => $order->paid_at ?? $timestamp] : []),
            ])->save();

            $skipped = $to === OrderStatus::Cancelled ? $order->restock($by) : [];

            $this->setRawAttributes($order->getAttributes(), sync: true);

            return $order->statusEvents()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'user_id' => $by?->getKey(),
                'reason' => $reason,
                'note' => $this->noteWithSkips($note, $skipped),
            ]);
        });

        $this->tellTheCustomer($to, $reason);

        return $event;
    }

    /**
     * The customer hears about the move, once, after it has committed.
     *
     * Sent from here rather than from each controller because this is the one
     * path every status change takes — a second path added later would
     * otherwise be a silent status change, and the customer's only record of
     * this order is the mail they were sent.
     *
     * Queued inside, so a provider that is down cannot undo a transition that
     * has already happened.
     */
    private function tellTheCustomer(OrderStatus $to, ?string $reason): void
    {
        $mail = match ($to) {
            OrderStatus::ReadyToDelivery => new OrderConfirmed($this->loadMissing('items')),
            OrderStatus::Shipped => new OrderShipped($this->loadMissing('items')),
            OrderStatus::Cancelled => new OrderCancelled(
                $this->loadMissing('items'),
                $reason === null ? null : CancellationReason::tryFrom($reason),
            ),

            OrderStatus::Refunded, OrderStatus::AwaitingConfirmation, OrderStatus::Delivered => null,
        };

        if ($mail !== null) {
            Mail::to($this->email)->queue($mail->afterCommit());
        }
    }

    /**
     * Returns this order's units to stock. Items whose variant has since been
     * deleted are skipped, and the skip is reported so staff can see why a
     * count did not move.
     *
     * @return array<int, string>
     */
    private function restock(?User $by = null): array
    {
        $skipped = [];

        foreach ($this->items as $item) {
            if ($item->product_variant_id === null) {
                $skipped[] = "{$item->product_slug} ({$item->size}) ×{$item->qty}";

                continue;
            }

            $item->productVariant->adjustStock(
                $item->qty,
                StockAdjustmentReason::OrderCancelled,
                $by,
                $this,
            );
        }

        return $skipped;
    }

    /**
     * @param  array<int, string>  $skipped
     */
    private function noteWithSkips(?string $note, array $skipped): ?string
    {
        if ($skipped === []) {
            return $note;
        }

        $line = 'Not restocked, variant no longer exists: '.implode(', ', $skipped).'.';

        return $note === null ? $line : $note."\n".$line;
    }

    /**
     * Whether the customer has already been written to about this order.
     *
     * Asked before the automatic send so a re-dispatched job cannot send a
     * second confirmation; the resend action deliberately ignores it, because
     * sending again is the entire point of pressing it.
     */
    public function hasSentOrderEmail(): bool
    {
        return $this->confirmation_sent_at !== null;
    }

    public function recordConfirmationSent(): void
    {
        $this->forceFill(['confirmation_sent_at' => now()])->save();
    }

    public function itemCount(): int
    {
        return (int) $this->items->sum('qty');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
