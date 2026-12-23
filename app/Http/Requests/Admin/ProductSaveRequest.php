<?php

namespace App\Http\Requests\Admin;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->id : null;

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:190', 'alpha_dash', Rule::unique('products', 'slug')->ignore($productId)],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', Rule::in(Product::STATUSES)],
            'is_featured' => ['sometimes', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'stock_note' => ['nullable', 'string', 'max:255'],
            'attributes' => ['nullable', 'array'],
            'option_groups' => ['nullable', 'array', 'max:3'],
            'option_groups.*.name' => ['required', 'string', 'max:80'],
            'option_groups.*.values' => ['required', 'array', 'min:1', 'max:40'],
            'option_groups.*.values.*' => ['required', 'string', 'max:120'],
            'variants' => ['required', 'array', 'min:1', 'max:200'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['nullable', 'string', 'max:120'],
            'variants.*.sku' => ['required', 'string', 'max:80', 'distinct'],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $productRoute = $this->route('product');
            $product = $productRoute instanceof Product ? $productRoute : null;

            $this->validateCategoryLimit($validator, $product);
            $this->validateOptionGroups($validator);
            $this->validateVariants($validator, $product);
            $this->validateAttributes($validator);
        });
    }

    private function validateCategoryLimit(Validator $validator, ?Product $product): void
    {
        if ($validator->errors()->has('category_id')) {
            return;
        }

        $category = Category::query()->find($this->input('category_id'));

        if ($category === null) {
            return;
        }

        $count = Product::query()
            ->where('category_id', $category->id)
            ->when($product !== null, fn ($query) => $query->where('id', '!=', $product->id))
            ->count();

        $limit = (int) config('catalogue.products_per_category_limit', 200);

        if ($count >= $limit) {
            $validator->errors()->add('category_id', "This category already has the maximum of {$limit} products.");
        }
    }

    private function validateOptionGroups(Validator $validator): void
    {
        $groups = $this->input('option_groups', []);

        if (! is_array($groups)) {
            return;
        }

        $groupNames = [];

        foreach (array_values($groups) as $groupIndex => $group) {
            if (! is_array($group)) {
                $validator->errors()->add("option_groups.{$groupIndex}", 'The option group is invalid.');

                continue;
            }

            $name = mb_strtolower(trim((string) ($group['name'] ?? '')));

            if ($name === '') {
                continue;
            }

            if (isset($groupNames[$name])) {
                $validator->errors()->add("option_groups.{$groupIndex}.name", 'Option group names must be unique.');
            }

            $groupNames[$name] = true;

            $values = $group['values'] ?? [];
            $seenValues = [];

            if (is_array($values)) {
                foreach ($values as $valueIndex => $value) {
                    $normalized = mb_strtolower(trim((string) $value));

                    if ($normalized === '') {
                        continue;
                    }

                    if (isset($seenValues[$normalized])) {
                        $validator->errors()->add("option_groups.{$groupIndex}.values.{$valueIndex}", 'Option values must be unique within a group.');
                    }

                    $seenValues[$normalized] = $normalized;
                }
            }
        }
    }

    private function validateVariants(Validator $validator, ?Product $product): void
    {
        $variants = $this->input('variants', []);

        if (! is_array($variants)) {
            return;
        }

        $rawGroups = $this->input('option_groups', []);
        $rawGroups = is_array($rawGroups) ? array_values($rawGroups) : [];
        $groupCount = count($rawGroups);

        if ($groupCount === 0 && count($variants) > 1) {
            $validator->errors()->add('variants', 'Add an option group to create more than one variant.');
        }

        $groupMaps = [];

        foreach ($rawGroups as $groupIndex => $group) {
            $map = [];
            $values = is_array($group) && is_array($group['values'] ?? null) ? $group['values'] : [];

            foreach ($values as $value) {
                $normalized = mb_strtolower(trim((string) $value));

                if ($normalized !== '') {
                    $map[$normalized] = true;
                }
            }

            $groupMaps[$groupIndex] = $map;
        }

        $existingSkus = ProductVariant::query()
            ->when($product !== null, fn ($query) => $query->where('product_id', '!=', $product->id))
            ->pluck('sku')
            ->map(fn (string $sku): string => mb_strtolower($sku))
            ->flip();

        $ownedIds = $product !== null
            ? $product->variants()->pluck('id')->flip()
            : collect();
        $seenSkus = [];
        $seenIds = [];
        $seenSignatures = [];

        foreach (array_values($variants) as $index => $variant) {
            if (! is_array($variant)) {
                $validator->errors()->add("variants.{$index}", 'The variant is invalid.');

                continue;
            }

            $sku = trim((string) ($variant['sku'] ?? ''));
            $skuLower = mb_strtolower($sku);

            if ($skuLower !== '') {
                if (isset($seenSkus[$skuLower])) {
                    $validator->errors()->add("variants.{$index}.sku", 'Each variant needs a unique SKU.');
                } elseif (isset($existingSkus[$skuLower])) {
                    $validator->errors()->add("variants.{$index}.sku", 'This SKU is already used by another product.');
                }

                $seenSkus[$skuLower] = true;
            }

            $variantId = $variant['id'] ?? null;

            if ($variantId !== null && $variantId !== '') {
                if (! $ownedIds->has((int) $variantId)) {
                    $validator->errors()->add("variants.{$index}.id", 'This variant does not belong to this product.');
                }

                if (isset($seenIds[(int) $variantId])) {
                    $validator->errors()->add("variants.{$index}.id", 'Each existing variant may only appear once.');
                }

                $seenIds[(int) $variantId] = true;
            }

            $price = $variant['price'] ?? null;
            $compare = $variant['compare_at_price'] ?? null;

            if ($compare !== null && $compare !== '' && is_numeric($price) && is_numeric($compare) && (float) $compare <= (float) $price) {
                $validator->errors()->add("variants.{$index}.compare_at_price", 'Compare-at price should be higher than the selling price.');
            }

            $options = $variant['options'] ?? [];
            $options = is_array($options) ? $options : [];

            if ($groupCount === 0) {
                if (array_filter($options, fn ($value) => $value !== null && $value !== '') !== []) {
                    $validator->errors()->add("variants.{$index}.options", 'Options were provided without any option groups.');
                }

                continue;
            }

            $signature = [];

            foreach ($rawGroups as $groupIndex => $group) {
                $selected = $options[$groupIndex] ?? $options[(string) $groupIndex] ?? null;
                $normalized = is_scalar($selected) ? mb_strtolower(trim((string) $selected)) : '';

                if ($normalized === '' || ! isset($groupMaps[$groupIndex][$normalized])) {
                    $validator->errors()->add(
                        "variants.{$index}.options",
                        'Choose a valid value for every option group.',
                    );

                    continue 2;
                }

                $signature[] = $normalized;
            }

            if (count($options) > $groupCount) {
                $validator->errors()->add("variants.{$index}.options", 'Too many options were provided.');

                continue;
            }

            $signatureKey = implode('|', $signature);

            if (isset($seenSignatures[$signatureKey])) {
                $validator->errors()->add("variants.{$index}.options", 'Each variant needs a unique combination of options.');
            }

            $seenSignatures[$signatureKey] = true;
        }
    }

    private function validateAttributes(Validator $validator): void
    {
        $values = $this->input('attributes', []);

        if (! is_array($values)) {
            return;
        }

        /** @var Collection<string, Attribute> $attributes */
        $attributes = Attribute::query()->get()->keyBy('slug');

        foreach ($values as $slug => $value) {
            if (! $attributes->has($slug)) {
                $validator->errors()->add("attributes.{$slug}", 'Unknown attribute.');

                continue;
            }

            $attribute = $attributes->get($slug);

            if ($value === null || $value === '') {
                continue;
            }

            if ($attribute->type === Attribute::TYPE_BOOLEAN) {
                if (! in_array($value, [true, false, 1, 0, '1', '0', 'true', 'false', 'yes', 'no'], true)) {
                    $validator->errors()->add("attributes.{$slug}", 'Choose Yes or No.');
                }

                continue;
            }

            if (is_array($value) || is_object($value)) {
                $validator->errors()->add("attributes.{$slug}", 'The attribute value is invalid.');

                continue;
            }

            if ($attribute->type === Attribute::TYPE_NUMBER) {
                if (! is_numeric($value)) {
                    $validator->errors()->add("attributes.{$slug}", 'Enter a number.');
                }

                continue;
            }

            if (mb_strlen(trim((string) $value)) > 255) {
                $validator->errors()->add("attributes.{$slug}", 'The value may not be longer than 255 characters.');
            }
        }
    }
}
