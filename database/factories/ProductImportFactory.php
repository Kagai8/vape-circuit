<?php

namespace Database\Factories;

use App\Models\ProductImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductImport>
 */
class ProductImportFactory extends Factory
{
    protected $model = ProductImport::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'filename' => 'products-'.Str::lower(Str::random(6)).'.csv',
            'disk_path' => 'imports/'.Str::uuid().'.csv',
            'mode' => ProductImport::MODE_CREATE_ONLY,
            'status' => ProductImport::STATUS_PREVIEWED,
            'total_rows' => 0,
            'product_count' => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'failed_count' => 0,
            'errors_count' => 0,
        ];
    }
}
