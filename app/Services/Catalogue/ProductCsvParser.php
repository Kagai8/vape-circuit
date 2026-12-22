<?php

namespace App\Services\Catalogue;

use Illuminate\Support\Str;

class ProductCsvParser
{
    /**
     * @var list<string>
     */
    public const COLUMNS = [
        'product_name',
        'product_slug',
        'short_description',
        'description',
        'category',
        'subcategory',
        'brand',
        'flavour',
        'status',
        'featured',
        'option_1_name',
        'option_1_value',
        'option_2_name',
        'option_2_value',
        'option_3_name',
        'option_3_value',
        'variant_sku',
        'variant_price',
        'variant_compare_at_price',
        'variant_stock',
        'variant_active',
        'image_urls',
        'image_alt',
        'meta_title',
        'meta_description',
    ];

    /**
     * @var list<string>
     */
    private const REQUIRED_COLUMNS = ['product_name', 'category', 'variant_sku', 'variant_price'];

    public function template(): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::COLUMNS, ',', '"', '');
        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents === false ? '' : $contents;
    }

    /**
     * @return array{
     *     errors: list<array{row_number: ?int, column_name: ?string, message: string, severity: string}>,
     *     total_rows: int,
     *     groups: list<array<string, mixed>>
     * }
     */
    public function parse(string $contents): array
    {
        $errors = [];
        $groups = [];

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;

        if (trim($contents) === '') {
            return [
                'errors' => [$this->error(1, null, 'The CSV file is empty.')],
                'total_rows' => 0,
                'groups' => [],
            ];
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $contents);
        rewind($handle);

        $headerRow = fgetcsv($handle, 0, ',', '"', '');

        if (! is_array($headerRow) || $headerRow === []) {
            fclose($handle);

            return [
                'errors' => [$this->error(1, null, 'The CSV file is missing a header row.')],
                'total_rows' => 0,
                'groups' => [],
            ];
        }

        $map = [];

        foreach ($headerRow as $index => $header) {
            $name = strtolower(trim((string) $header));

            if ($name !== '' && ! isset($map[$name])) {
                $map[$name] = $index;
            }
        }

        $missing = array_values(array_filter(self::REQUIRED_COLUMNS, fn (string $column): bool => ! isset($map[$column])));

        if ($missing !== []) {
            fclose($handle);

            return [
                'errors' => [$this->error(1, null, 'Missing required column(s): '.implode(', ', $missing).'.')],
                'total_rows' => 0,
                'groups' => [],
            ];
        }

        $rowNumber = 1;
        $totalRows = 0;
        $lastKey = null;

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rowNumber++;

            if ($row === [null] || $row === []) {
                continue;
            }

            $assoc = [];

            foreach (self::COLUMNS as $column) {
                $index = $map[$column] ?? null;
                $assoc[$column] = $index !== null && array_key_exists($index, $row)
                    ? trim((string) $row[$index])
                    : '';
            }

            $hasContent = false;

            foreach ($assoc as $value) {
                if ($value !== '') {
                    $hasContent = true;
                    break;
                }
            }

            if (! $hasContent) {
                continue;
            }

            $totalRows++;

            $hasIdentity = $assoc['product_name'] !== '' || $assoc['product_slug'] !== '';

            if (! $hasIdentity) {
                if ($lastKey === null) {
                    $errors[] = $this->error($rowNumber, 'product_name', 'Product name is required on the first row.');

                    continue;
                }

                $key = $lastKey;
            } else {
                $slugSource = $assoc['product_slug'] !== '' ? $assoc['product_slug'] : $assoc['product_name'];
                $key = Str::slug($slugSource);

                if ($key === '') {
                    $errors[] = $this->error($rowNumber, 'product_name', 'A product name or slug is required.');

                    continue;
                }
            }

            if (! isset($groups[$key])) {
                if ($assoc['product_name'] === '') {
                    $errors[] = $this->error($rowNumber, 'product_name', 'Product name is required on the first row for this product.');

                    continue;
                }

                $groups[$key] = [
                    'key' => $key,
                    'slug' => $key,
                    'first_row' => $rowNumber,
                    'product_name' => $assoc['product_name'],
                    'short_description' => null,
                    'description' => null,
                    'category' => '',
                    'subcategory' => null,
                    'brand' => null,
                    'flavour' => null,
                    'status' => null,
                    'featured' => null,
                    'meta_title' => null,
                    'meta_description' => null,
                    'image_urls' => [],
                    'image_alt' => null,
                    'option_group_names' => [],
                    'option_group_values' => [],
                    'has_optionless_variants' => false,
                    'variants' => [],
                ];
            } else {
                $existing = $groups[$key];

                if ($assoc['product_name'] !== '' && mb_strtolower($assoc['product_name']) !== mb_strtolower($existing['product_name'])) {
                    $errors[] = $this->error($rowNumber, 'product_name', 'Conflicts with the product name on an earlier row.');
                }
            }

            $lastKey = $key;
            $group = &$groups[$key];

            foreach ([
                'short_description',
                'description',
                'category',
                'subcategory',
                'brand',
                'flavour',
                'meta_title',
                'meta_description',
                'image_alt',
            ] as $field) {
                $value = $assoc[$field];

                if ($value === '') {
                    continue;
                }

                $current = $group[$field];

                if ($current !== null && $current !== '' && mb_strtolower((string) $current) !== mb_strtolower($value)) {
                    $errors[] = $this->error($rowNumber, $field, 'Conflicts with an earlier row for this product.');

                    continue;
                }

                if ($current === null || $current === '') {
                    $group[$field] = $value;
                }
            }

            if ($assoc['status'] !== '') {
                $status = $this->parseStatus($assoc['status']);

                if ($status === null) {
                    $errors[] = $this->error($rowNumber, 'status', 'Status must be draft or published.');
                } elseif ($group['status'] !== null && $group['status'] !== $status) {
                    $errors[] = $this->error($rowNumber, 'status', 'Conflicts with an earlier row for this product.');
                } else {
                    $group['status'] = $status;
                }
            }

            if ($assoc['featured'] !== '') {
                $featured = $this->parseBool($assoc['featured']);

                if ($featured === null) {
                    $errors[] = $this->error($rowNumber, 'featured', 'Featured must be yes or no (1 or 0).');
                } elseif ($group['featured'] !== null && $group['featured'] !== $featured) {
                    $errors[] = $this->error($rowNumber, 'featured', 'Conflicts with an earlier row for this product.');
                } else {
                    $group['featured'] = $featured;
                }
            }

            $rowOptions = [];
            $rowOptionNames = [];
            $optionsValid = true;

            for ($optionIndex = 1; $optionIndex <= 3; $optionIndex++) {
                $name = $assoc["option_{$optionIndex}_name"];
                $value = $assoc["option_{$optionIndex}_value"];

                if ($name === '' && $value === '') {
                    continue;
                }

                if ($name === '' || $value === '') {
                    $errors[] = $this->error($rowNumber, "option_{$optionIndex}_name", 'Both option name and option value are required.');
                    $optionsValid = false;

                    continue;
                }

                $lowerName = mb_strtolower($name);

                if (isset($rowOptionNames[$lowerName])) {
                    $errors[] = $this->error($rowNumber, "option_{$optionIndex}_name", 'Option group names must be unique within a row.');
                    $optionsValid = false;

                    continue;
                }

                $rowOptionNames[$lowerName] = true;
                $rowOptions[] = ['name' => $name, 'value' => $value];
            }

            if ($group['option_group_names'] !== []) {
                if (count($rowOptions) !== count($group['option_group_names'])) {
                    $errors[] = $this->error($rowNumber, 'option_1_name', 'Option fields must be consistent across every variant of this product.');
                    $optionsValid = false;
                } else {
                    foreach ($rowOptions as $index => $option) {
                        if (mb_strtolower($option['name']) !== mb_strtolower($group['option_group_names'][$index])) {
                            $errors[] = $this->error($rowNumber, 'option_1_name', 'Option fields must be consistent across every variant of this product.');
                            $optionsValid = false;
                            break;
                        }
                    }
                }
            } elseif ($rowOptions !== []) {
                if ($group['has_optionless_variants']) {
                    $errors[] = $this->error($rowNumber, 'option_1_name', 'Option fields must be consistent across every variant of this product.');
                    $optionsValid = false;
                } else {
                    $group['option_group_names'] = array_map(fn (array $option): string => $option['name'], $rowOptions);
                    $group['option_group_values'] = array_fill(0, count($rowOptions), []);
                }
            } elseif ($group['option_group_names'] !== []) {
                $errors[] = $this->error($rowNumber, 'option_1_name', 'Option fields are required for every variant of this product.');
                $optionsValid = false;
            }

            $rowOptionValues = [];

            if ($optionsValid && $group['option_group_names'] !== []) {
                foreach ($rowOptions as $index => $option) {
                    if (count($rowOptions) !== count($group['option_group_names'])) {
                        $optionsValid = false;
                        break;
                    }

                    $canonical = null;

                    foreach ($group['option_group_values'][$index] as $existingValue) {
                        if (mb_strtolower($existingValue) === mb_strtolower($option['value'])) {
                            $canonical = $existingValue;
                            break;
                        }
                    }

                    if ($canonical === null) {
                        $canonical = $option['value'];
                        $group['option_group_values'][$index][] = $canonical;
                    }

                    $rowOptionValues[] = $canonical;
                }
            } elseif ($optionsValid) {
                $group['has_optionless_variants'] = true;
            }

            $sku = trim($assoc['variant_sku']);
            $skuValid = $sku !== '';

            if (! $skuValid) {
                $errors[] = $this->error($rowNumber, 'variant_sku', 'SKU is required.');
            }

            $price = null;

            if ($assoc['variant_price'] === '' || ! is_numeric($assoc['variant_price']) || (float) $assoc['variant_price'] < 0) {
                $errors[] = $this->error($rowNumber, 'variant_price', 'Price must be a number of zero or more.');
            } else {
                $price = round((float) $assoc['variant_price'], 2);
            }

            $compareAt = null;
            $compareValid = true;

            if ($assoc['variant_compare_at_price'] !== '') {
                if (! is_numeric($assoc['variant_compare_at_price']) || (float) $assoc['variant_compare_at_price'] < 0) {
                    $errors[] = $this->error($rowNumber, 'variant_compare_at_price', 'Compare-at price must be a number of zero or more.');
                    $compareValid = false;
                } else {
                    $compareAt = round((float) $assoc['variant_compare_at_price'], 2);

                    if ($price !== null && $compareAt <= $price) {
                        $errors[] = $this->error($rowNumber, 'variant_compare_at_price', 'Compare-at price should be higher than the selling price.');
                        $compareValid = false;
                    }
                }
            }

            $stock = 0;
            $stockValid = true;

            if ($assoc['variant_stock'] !== '') {
                if (! preg_match('/^\d+$/', $assoc['variant_stock']) || (int) $assoc['variant_stock'] > 1000000) {
                    $errors[] = $this->error($rowNumber, 'variant_stock', 'Stock must be a whole number of zero or more.');
                    $stockValid = false;
                } else {
                    $stock = (int) $assoc['variant_stock'];
                }
            }

            $active = true;

            if ($assoc['variant_active'] !== '') {
                $parsedActive = $this->parseBool($assoc['variant_active']);

                if ($parsedActive === null) {
                    $errors[] = $this->error($rowNumber, 'variant_active', 'Active must be yes or no (1 or 0).');
                } else {
                    $active = $parsedActive;
                }
            }

            if ($assoc['image_urls'] !== '') {
                $pieces = preg_split('/[\|\r\n]+/', $assoc['image_urls']) ?: [];

                foreach ($pieces as $piece) {
                    $url = trim($piece);

                    if ($url === '') {
                        continue;
                    }

                    if (! preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
                        $errors[] = $this->error($rowNumber, 'image_urls', "Invalid image URL: {$url}");

                        continue;
                    }

                    if (! in_array($url, $group['image_urls'], true)) {
                        if (count($group['image_urls']) >= 20) {
                            $errors[] = $this->error($rowNumber, 'image_urls', 'A product can have at most 20 images.');
                            break;
                        }

                        $group['image_urls'][] = $url;
                    }
                }
            }

            if ($skuValid && $price !== null && $stockValid) {
                $group['variants'][] = [
                    'row_number' => $rowNumber,
                    'sku' => $sku,
                    'price' => $price,
                    'compare_at_price' => $compareValid ? $compareAt : null,
                    'stock' => $stock,
                    'is_active' => $active,
                    'options' => $optionsValid ? $rowOptionValues : [],
                    'options_valid' => $optionsValid,
                ];
            }

            unset($group);
        }

        fclose($handle);

        foreach ($groups as &$group) {
            $this->finalizeGroup($group, $errors);
        }
        unset($group);

        return [
            'errors' => $errors,
            'total_rows' => $totalRows,
            'groups' => array_values($groups),
        ];
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  list<array{row_number: ?int, column_name: ?string, message: string, severity: string}>  $errors
     */
    private function finalizeGroup(array &$group, array &$errors): void
    {
        $firstRow = (int) $group['first_row'];

        if (($group['category'] ?? '') === '') {
            $errors[] = $this->error($firstRow, 'category', 'Category is required.');
        }

        $group['status'] = $group['status'] ?? 'draft';
        $group['featured'] = $group['featured'] ?? false;

        $variants = $group['variants'] ?? [];

        if ($variants === []) {
            $errors[] = $this->error($firstRow, null, 'No valid variant rows were found for this product.');
        }

        $names = $group['option_group_names'] ?? [];

        if ($names === [] && count($variants) > 1) {
            $errors[] = $this->error(
                $firstRow,
                'variant_sku',
                'Multiple variants for one product need option fields (option_1_name and option_1_value).',
            );
        }

        $seenSkus = [];

        foreach ($variants as $variant) {
            $lowerSku = mb_strtolower($variant['sku']);

            if (isset($seenSkus[$lowerSku])) {
                $errors[] = $this->error((int) $variant['row_number'], 'variant_sku', 'This SKU appears more than once for this product.');
            }

            $seenSkus[$lowerSku] = true;
        }

        if ($names !== []) {
            $groupCount = count($names);
            $seenSignatures = [];

            foreach ($variants as $variant) {
                if (count($variant['options']) !== $groupCount) {
                    continue;
                }

                $signature = implode('|', array_map(fn ($value): string => mb_strtolower((string) $value), $variant['options']));

                if (isset($seenSignatures[$signature])) {
                    $errors[] = $this->error((int) $variant['row_number'], 'option_1_value', 'This option combination appears more than once for this product.');
                }

                $seenSignatures[$signature] = true;
            }
        }

        $optionGroups = [];

        foreach ($names as $index => $name) {
            $optionGroups[] = [
                'name' => $name,
                'values' => $group['option_group_values'][$index] ?? [],
            ];
        }

        $group['option_groups'] = $optionGroups;
        $group['variants'] = array_map(function (array $variant): array {
            unset($variant['options_valid']);

            return $variant;
        }, $variants);

        unset($group['option_group_names'], $group['option_group_values'], $group['has_optionless_variants'], $group['key']);
    }

    private function parseStatus(string $value): ?string
    {
        $normalized = strtolower(trim($value));

        return match ($normalized) {
            'draft', '0', 'no', 'false' => 'draft',
            'published', 'publish', 'live', '1', 'yes', 'true' => 'published',
            default => null,
        };
    }

    private function parseBool(string $value): ?bool
    {
        $normalized = strtolower(trim($value));

        return match ($normalized) {
            '1', 'true', 'yes', 'y', 'on' => true,
            '0', 'false', 'no', 'n', 'off' => false,
            default => null,
        };
    }

    /**
     * @return array{row_number: ?int, column_name: ?string, message: string, severity: string}
     */
    private function error(?int $rowNumber, ?string $column, string $message): array
    {
        return [
            'row_number' => $rowNumber,
            'column_name' => $column,
            'message' => $message,
            'severity' => 'error',
        ];
    }
}
