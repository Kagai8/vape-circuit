<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'label',
    'name',
    'phone',
    'address_line1',
    'address_line2',
    'area',
    'city',
    'postal_code',
    'delivery_notes',
    'is_default',
])]
class Address extends Model
{
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function formatted(): string
    {
        $parts = array_filter([
            $this->address_line1,
            $this->address_line2,
            $this->area,
            $this->city,
            $this->postal_code,
        ], fn (?string $part): bool => $part !== null && trim($part) !== '');

        return implode(', ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'name' => $this->name,
            'phone' => $this->phone,
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'area' => $this->area,
            'city' => $this->city,
            'postal_code' => $this->postal_code,
            'delivery_notes' => $this->delivery_notes,
            'is_default' => (bool) $this->is_default,
            'formatted' => $this->formatted(),
            'set_default_url' => route('account.addresses.default', ['address' => $this->id]),
            'edit_url' => route('account.addresses.edit', ['address' => $this->id]),
            'update_url' => route('account.addresses.update', ['address' => $this->id]),
            'delete_url' => route('account.addresses.destroy', ['address' => $this->id]),
        ];
    }
}
