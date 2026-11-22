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
            'awaitingPayment' => Order::query()->status(OrderStatus::AwaitingPayment)->count(),
            'paidNotShipped' => Order::query()->status(OrderStatus::Paid)->count(),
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
     * Revenue counts an order once money has actually arrived, which is what
     * `paid_at` records — so a shipped order still counts, and an order still
     * awaiting payment never does.
     *
     * The spec says "from `paid` orders only"; read literally as the status
     * that would drop every order the moment staff marked it shipped, which
     * would make the figure fall as fulfilment progressed. Refunded orders are
     * excluded because the money went back.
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
