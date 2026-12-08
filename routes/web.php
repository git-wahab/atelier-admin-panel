<?php

use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\CollectionMemberController;
use App\Http\Controllers\Admin\CollectionOrderController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\ContactMessageHandleController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiscountCodeController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\OrderConfirmationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderNoteController;
use App\Http\Controllers\Admin\OrderTransitionController;
use App\Http\Controllers\Admin\ProductBulkController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductFeatureController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\ProductOrderController;
use App\Http\Controllers\Admin\ProductVariantController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StaffActivationController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\CustomerOrderConfirmationController;
use App\Http\Middleware\EnsureStaffIsActive;
use Illuminate\Support\Facades\Route;

/*
 * This host serves the admin panel and the public order confirmation form.
 * Fortify registers staff authentication routes.
 */
Route::redirect('/', '/admin');

Route::match(['get', 'post'], 'orders/{order:order_number}/confirm', CustomerOrderConfirmationController::class)
    ->middleware(['signed', 'throttle:20,1'])
    ->name('orders.confirm');

Route::middleware(['auth', EnsureStaffIsActive::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    /*
     * Reordering, featuring and bulk edits are endpoints of their own rather
     * than modes of `update`: each is a different verb on the catalogue, and
     * folding them into one handler is how a bulk action ends up able to do
     * something a single edit cannot.
     *
     * Declared before the resource so `products/order` and `products/bulk` are
     * never read as `products/{product}`.
     */
    Route::post('products/order', [ProductOrderController::class, 'store'])->name('products.order');
    Route::patch('products/{product}/position', [ProductOrderController::class, 'update'])
        ->name('products.position');
    Route::post('products/bulk', ProductBulkController::class)->name('products.bulk');
    Route::put('products/{product}/variants', ProductVariantController::class)->name('products.variants');
    Route::put('products/{product}/images', ProductImageController::class)->name('products.images');
    Route::post('products/{product}/feature', [ProductFeatureController::class, 'store'])
        ->name('products.feature');
    Route::delete('products/{product}/feature', [ProductFeatureController::class, 'destroy'])
        ->name('products.unfeature');

    Route::resource('products', ProductController::class)->except('show');

    /* Declared before the resource, for the reason the product routes are. */
    Route::post('collections/order', [CollectionOrderController::class, 'store'])->name('collections.order');
    Route::patch('collections/{collection}/position', [CollectionOrderController::class, 'update'])
        ->name('collections.position');
    Route::put('collections/{collection}/members', CollectionMemberController::class)
        ->name('collections.members');

    Route::resource('collections', CollectionController::class)->except('show');

    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');

    /*
     * One endpoint per status change rather than one taking the target: each
     * carries different fields and a different consequence, and the model
     * rejects an illegal move whichever one is called.
     */
    Route::post('orders/{order}/confirm', [OrderTransitionController::class, 'confirm'])->name('orders.confirm');
    Route::post('orders/{order}/ship', [OrderTransitionController::class, 'ship'])->name('orders.ship');
    Route::post('orders/{order}/deliver', [OrderTransitionController::class, 'deliver'])->name('orders.deliver');
    Route::post('orders/{order}/cancel', [OrderTransitionController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{order}/refund', [OrderTransitionController::class, 'refund'])->name('orders.refund');
    Route::put('orders/{order}/note', OrderNoteController::class)->name('orders.note');

    /*
     * Not a status change, which is why it sits outside the block above: an
     * order in any state can have its confirmation sent again, and the screen
     * offers it even where no transition is left.
     */
    Route::post('orders/{order}/confirmation', OrderConfirmationController::class)
        ->name('orders.confirmation');

    /*
     * Read and mark handled, and nothing else: a message is a record of what
     * somebody sent, so there is no edit and no delete.
     */
    Route::get('messages', [ContactMessageController::class, 'index'])->name('messages.index');
    Route::get('messages/{message}', [ContactMessageController::class, 'show'])->name('messages.show');
    Route::post('messages/{message}/handle', ContactMessageHandleController::class)->name('messages.handle');

    Route::resource('discounts', DiscountCodeController::class)->except('show')
        ->parameters(['discounts' => 'discount']);

    /*
     * One screen, read and written whole: a dozen entries whose order is the
     * point, so an index and a separate form would hide what this is for.
     */
    Route::get('faqs', [FaqController::class, 'index'])->name('faqs.index');
    Route::put('faqs', [FaqController::class, 'update'])->name('faqs.update');

    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

    /*
     * Invite, deactivate, reactivate — and no destroy. A staff member's name
     * sits on the records they touched, so the account outlives the job.
     */
    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::post('staff/{user}/deactivate', [StaffActivationController::class, 'deactivate'])
        ->name('staff.deactivate');
    Route::post('staff/{user}/reactivate', [StaffActivationController::class, 'reactivate'])
        ->name('staff.reactivate');
});
