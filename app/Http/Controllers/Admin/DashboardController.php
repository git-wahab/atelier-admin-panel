<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * The landing screen answers one question: what needs attention today.
 *
 * No charts. Four honest counts and a short list are more useful than a graph
 * of a fortnight's data.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $lowStockThreshold = (int) Setting::value('low_stock_threshold', 3);
        $since = now()->subDays(7);

        return view('admin.dashboard', [
            'awaitingConfirmation' => Order::query()->status(OrderStatus::AwaitingConfirmation)->count(),
            'readyToDelivery' => Order::query()->status(OrderStatus::ReadyToDelivery)->count(),
            'newMessages' => ContactMessage::query()->unhandled()->count(),
            'lowStockCount' => $this->lowStockQuery($lowStockThreshold)->count(),
            'lowStockThreshold' => $lowStockThreshold,
            'lowStockVariants' => $this->lowStockQuery($lowStockThreshold)
                ->with('product')
                ->orderBy('stock')
                ->limit(10)
                ->get(),
            'ordersThisWeek' => Order::query()->where('created_at', '>=', $since)->count(),
            'revenueThisWeek' => $this->revenueSince($since),
            'recentOrders' => Order::query()->latest('created_at')->limit(10)->get(),
        ]);
    }

    /**
     * @return Builder<ProductVariant>
     */
    private function lowStockQuery(int $threshold)
    {
        return ProductVariant::query()
            ->active()
            ->where('stock', '<=', $threshold)
            ->whereHas('product', fn ($query) => $query->where('is_active', true));
    }

    /**
     * Revenue uses the cash collection date recorded when staff mark delivery.
     * Historical payment dates remain valid and refunded orders are excluded.
     */
    private function revenueSince(\DateTimeInterface $since): int
    {
        return (int) Order::query()
            ->whereNotNull('paid_at')
            ->where('status', '!=', OrderStatus::Refunded->value)
            ->where('paid_at', '>=', $since)
            ->sum('total_minor');
    }
}
