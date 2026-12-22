<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockController extends Controller
{
    public function adjust(Request $request, ProductVariant $variant): RedirectResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($variant, $validated, $request): void {
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            $delta = (int) $validated['delta'];
            $newStock = $locked->stock + $delta;

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'delta' => 'Stock cannot go below zero.',
                ]);
            }

            $locked->update(['stock' => $newStock]);
            StockMovement::record(
                $locked,
                $delta,
                'manual',
                $request->user()?->id,
                isset($validated['note']) && trim($validated['note']) !== '' ? trim($validated['note']) : null,
            );
        });

        return back()->with('success', 'Stock adjusted.');
    }
}
