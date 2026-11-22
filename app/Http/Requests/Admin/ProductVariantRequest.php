<?php

namespace App\Http\Requests\Admin;

use App\Enums\StockAdjustmentReason;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole set of a product's sizes, submitted as one repeating form.
 *
 * Stock is the one column this request will not simply write. It arrives
 * beside a reason, and the controller puts the pair through
 * ProductVariant::adjustStock() so the change leaves an audit row.
 */
class ProductVariantRequest extends FormRequest
{
    /**
     * Every staff member has the same powers; the route's auth middleware is
     * the whole of the authorisation.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rows ticked for removal are lifted out before any rule runs: a row on its
     * way out has nothing worth validating, and half-filled it would fail rules
     * about the very fields the staff member is deleting.
     *
     * Each kept row stays at the index it was submitted under. Laravel flashes
     * the original request input, not this request's merged bag, so the form
     * re-renders every submitted row at its original index — renumbering here
     * would put each message one row out of step with the field it is about.
     */
    protected function prepareForValidation(): void
    {
        $kept = [];
        $removed = [];

        foreach ((array) $this->input('variants', []) as $index => $row) {
            $row = (array) $row;

            if (filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                if (($row['id'] ?? '') !== '') {
                    $removed[] = (int) $row['id'];
                }

                continue;
            }

            $kept[$index] = $row;
        }

        $this->merge(['variants' => $kept, 'remove' => $removed]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $productId = $this->product()->getKey();
        $ownRow = fn (string $column) => Rule::exists('product_variants', $column)
            ->where('product_id', $productId);

        return [
            'variants' => ['array', 'max:40'],
            'variants.*.id' => ['nullable', 'integer', $ownRow('id')],
            'variants.*.size' => ['required', 'string', 'max:8'],

            // Unique across the catalogue, not just this product: a SKU names
            // one sellable thing. Rows of this product are checked against
            // each other in withValidator, where the message can name the SKU.
            'variants.*.sku' => [
                'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'sku')->where(
                    fn ($query) => $query->whereNot('product_id', $productId),
                ),
            ],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:65535'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'variants.*.is_active' => ['boolean'],
            'variants.*.position' => ['required', 'integer', 'min:0', 'max:32767'],
            'variants.*.reason' => [
                'nullable',
                Rule::in(array_column(StockAdjustmentReason::staffSelectable(), 'value')),
            ],
            'variants.*.note' => ['nullable', 'string', 'max:255'],

            'remove' => ['array'],
            'remove.*' => ['integer', $ownRow('id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'variants.*.size' => 'size',
            'variants.*.sku' => 'SKU',
            'variants.*.stock' => 'stock',
            'variants.*.price' => 'price override',
            'variants.*.position' => 'position',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->checkSizesAreDistinct($validator);
            $this->checkSkusAreDistinct($validator);
            $this->checkStockChangesCarryAReason($validator);
        });
    }

    /**
     * The rows as the controller wants them: the typed decimal already in minor
     * units, the reason already an enum, and no key the model cannot be filled
     * with.
     *
     * @return array<int, array{
     *     id: ?int,
     *     attributes: array<string, mixed>,
     *     stock: int,
     *     reason: ?StockAdjustmentReason,
     *     note: ?string,
     * }>
     */
    public function rows(): array
    {
        return array_map(function (array $row): array {
            $price = $row['price'] ?? null;
            $reason = $row['reason'] ?? null;

            return [
                'id' => ($row['id'] ?? null) === null || $row['id'] === '' ? null : (int) $row['id'],
                'attributes' => [
                    'size' => $row['size'],
                    'sku' => ($row['sku'] ?? '') === '' ? null : $row['sku'],
                    'price_minor' => $price === null || $price === '' ? null : Money::toMinor($price),
                    'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'position' => (int) $row['position'],
                ],
                'stock' => (int) $row['stock'],
                'reason' => $reason === null || $reason === '' ? null : StockAdjustmentReason::from($reason),
                'note' => ($row['note'] ?? '') === '' ? null : $row['note'],
            ];
        }, $this->validated('variants', []));
    }

    /**
     * @return array<int, int>
     */
    public function removedIds(): array
    {
        return array_map('intval', $this->validated('remove', []));
    }

    public function product(): Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : Product::query()->findOrFail($product);
    }

    /**
     * Row numbers are the index plus one, which is the number a person
     * counting down the screen would give: the indices here are the ones the
     * rows were submitted under, and the form renders them in that order.
     */
    private function checkSizesAreDistinct(Validator $validator): void
    {
        $seen = [];

        foreach ((array) $this->input('variants', []) as $index => $row) {
            $size = strtoupper(trim((string) ($row['size'] ?? '')));

            if ($size === '') {
                continue;
            }

            if (isset($seen[$size])) {
                $validator->errors()->add(
                    "variants.{$index}.size",
                    "Size {$size} is already on row ".((int) $seen[$size] + 1).'. One row per size.',
                );

                continue;
            }

            $seen[$size] = $index;
        }
    }

    private function checkSkusAreDistinct(Validator $validator): void
    {
        $seen = [];

        foreach ((array) $this->input('variants', []) as $index => $row) {
            $sku = trim((string) ($row['sku'] ?? ''));

            if ($sku === '') {
                continue;
            }

            if (isset($seen[$sku])) {
                $validator->errors()->add(
                    "variants.{$index}.sku",
                    "SKU {$sku} is already on row ".((int) $seen[$sku] + 1).'.',
                );

                continue;
            }

            $seen[$sku] = $index;
        }
    }

    /**
     * The audit trail is unavoidable rather than optional: the form holds the
     * stock field read-only until a reason is picked, and this is the same rule
     * stated where a request that skipped the form still meets it.
     */
    private function checkStockChangesCarryAReason(Validator $validator): void
    {
        $stored = $this->storedStock();

        foreach ((array) $this->input('variants', []) as $index => $row) {
            $typed = $row['stock'] ?? null;

            if (! is_numeric($typed)) {
                continue;
            }

            $id = ($row['id'] ?? '') === '' ? null : (int) $row['id'];

            // A size that does not exist yet opens at nothing, so its opening
            // count is a change like any other and needs a reason too.
            $before = $id === null ? 0 : ($stored[$id] ?? 0);
            $after = (int) $typed;

            if ($after === $before || ($row['reason'] ?? '') !== '') {
                continue;
            }

            $validator->errors()->add(
                "variants.{$index}.reason",
                "Pick a reason for moving the stock from {$before} to {$after}. "
                .'Every change to a stock count is recorded against one.',
            );
        }
    }

    /**
     * @return array<int, int>
     */
    private function storedStock(): array
    {
        /*
         * The closure matters: Collection::map hands the callback the key as
         * well as the value, so `map('intval')` reads the key as intval's base
         * and quietly returns 0 for every row after the first — which made
         * every untouched row look like a change from zero and demand a reason.
         */
        $ids = Collection::make((array) $this->input('variants', []))
            ->pluck('id')
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id);

        if ($ids->isEmpty()) {
            return [];
        }

        return ProductVariant::query()
            ->whereKey($ids->all())
            ->where('product_id', $this->product()->getKey())
            ->pluck('stock', 'id')
            ->all();
    }
}
