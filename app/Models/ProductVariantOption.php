<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable(['product_variant_id', 'product_option_group_id', 'product_option_value_id'])]
class ProductVariantOption extends Pivot
{
    public $timestamps = false;
}
