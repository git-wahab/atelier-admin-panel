<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ImageRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductImageRequest;
use App\Models\Product;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A product's images, saved as one set: metadata and order for what is already
 * stored, removals, and at most one new file per role.
 *
 * Order is read back off the hidden position fields the sorter rewrites, so
 * what is on screen after a drag is what gets saved.
 */
class ProductImageController extends Controller
{
    public function __invoke(ProductImageRequest $request, Product $product): RedirectResponse
    {
        /** @var array<int, string> $orphans */
        $orphans = [];
        $removed = 0;
        $added = 0;

        DB::transaction(function () use ($request, $product, &$orphans, &$removed, &$added) {
            foreach ($request->storedRows() as $id => $row) {
                $image = $product->images()->findOrFail($id);

                if ($row['remove']) {
                    $orphans[] = $image->path;
                    $image->delete();
                    $removed++;

                    continue;
                }

                $image->update($row['attributes']);
            }

            foreach ($request->newFiles() as $role => $upload) {
                $orphans = array_merge(
                    $orphans,
                    $this->add($product, ImageRole::from($role), $upload['file'], $upload['attributes']),
                );
                $added++;
            }
        });

        /*
         * Files go only once the rows are committed. Deleting inside the
         * transaction would leave a row pointing at a file that a rollback
         * cannot bring back.
         */
        foreach ($orphans as $path) {
            $this->disk()->delete($path);
        }

        return back()->with('status', $this->report($added, $removed));
    }

    /**
     * Stores the file and its row, and returns any path the insert orphaned.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<int, string>
     */
    private function add(Product $product, ImageRole $role, UploadedFile $file, array $attributes): array
    {
        $replaced = [];

        /*
         * A product carries exactly one hoodie and one pair image, so a second
         * upload for either is a replacement rather than an addition. Saying so
         * is better than refusing: replacing is what the person came to do.
         */
        if ($role->isSingular()) {
            foreach ($product->images()->where('role', $role)->get() as $existing) {
                $replaced[] = $existing->path;
                $existing->delete();
            }
        }

        // Read from the file, never typed: these let the storefront reserve
        // layout space, and a wrong figure shows as the page jumping.
        [$width, $height] = $this->dimensions($file);

        $product->images()->create($attributes + [
            'path' => $file->store("products/{$product->slug}", $this->diskName()),
            'width' => $width,
            'height' => $height,
            'position' => $this->nextPosition($product, $role),
        ]);

        return $replaced;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function dimensions(UploadedFile $file): array
    {
        $size = @getimagesize($file->getRealPath());

        return $size === false
            ? [null, null]
            : [(int) $size[0], (int) $size[1]];
    }

    private function nextPosition(Product $product, ImageRole $role): int
    {
        return (int) $product->images()->where('role', $role)->max('position') + 1;
    }

    private function report(int $added, int $removed): string
    {
        $parts = ['Images saved.'];

        if ($added > 0) {
            $parts[] = $added === 1 ? 'One added.' : "{$added} added.";
        }

        if ($removed > 0) {
            $parts[] = $removed === 1 ? 'One removed.' : "{$removed} removed.";
        }

        return implode(' ', $parts);
    }

    private function diskName(): string
    {
        return (string) config('filesystems.default');
    }

    /**
     * @return Filesystem
     */
    private function disk()
    {
        return Storage::disk($this->diskName());
    }
}
