<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\User;
use App\Services\Checkout\OrderPlacementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AddressController extends Controller
{
    public function index(Request $request): Response
    {
        $addresses = $request->user()
            ->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Address $address): array => $address->toPayload())
            ->values()
            ->all();

        return Inertia::render('account/addresses/index', [
            'addresses' => $addresses,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('account/addresses/form', [
            'address' => null,
            'defaults' => [
                'label' => 'Home',
                'name' => $request->user()->name,
                'phone' => '',
                'address_line1' => '',
                'address_line2' => '',
                'area' => '',
                'city' => 'Nairobi',
                'postal_code' => '',
                'delivery_notes' => '',
                'is_default' => $request->user()->addresses()->count() === 0,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizePhoneInput($request);

        $validated = $this->validateAddress($request);

        /** @var User $user */
        $user = $request->user();
        $isFirst = $user->addresses()->count() === 0;
        $makeDefault = $isFirst || (bool) ($validated['is_default'] ?? false);

        DB::transaction(function () use ($user, $validated, $makeDefault): void {
            if ($makeDefault) {
                $user->addresses()->update(['is_default' => false]);
            }

            $user->addresses()->create([
                'label' => $validated['label'],
                'name' => $validated['name'],
                'phone' => OrderPlacementService::normalizePhone($validated['phone']),
                'address_line1' => $validated['address_line1'],
                'address_line2' => $validated['address_line2'] ?? null,
                'area' => $validated['area'] ?? null,
                'city' => $validated['city'],
                'postal_code' => $validated['postal_code'] ?? null,
                'delivery_notes' => $validated['delivery_notes'] ?? null,
                'is_default' => $makeDefault,
            ]);
        });

        return redirect()
            ->route('account.addresses.index')
            ->with('success', "Address \"{$validated['label']}\" added.");
    }

    public function edit(Request $request, Address $address): Response
    {
        $this->authorizeOwner($request, $address);

        return Inertia::render('account/addresses/form', [
            'address' => $address->toPayload(),
            'defaults' => [
                'label' => $address->label,
                'name' => $address->name,
                'phone' => $address->phone,
                'address_line1' => $address->address_line1,
                'address_line2' => $address->address_line2 ?? '',
                'area' => $address->area ?? '',
                'city' => $address->city,
                'postal_code' => $address->postal_code ?? '',
                'delivery_notes' => $address->delivery_notes ?? '',
                'is_default' => (bool) $address->is_default,
            ],
        ]);
    }

    public function update(Request $request, Address $address): RedirectResponse
    {
        $this->authorizeOwner($request, $address);
        $this->normalizePhoneInput($request);

        $validated = $this->validateAddress($request);

        /** @var User $user */
        $user = $request->user();
        $makeDefault = $address->is_default || (bool) ($validated['is_default'] ?? false);

        DB::transaction(function () use ($address, $user, $validated, $makeDefault): void {
            if ($makeDefault) {
                $user->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
            }

            $address->update([
                'label' => $validated['label'],
                'name' => $validated['name'],
                'phone' => OrderPlacementService::normalizePhone($validated['phone']),
                'address_line1' => $validated['address_line1'],
                'address_line2' => $validated['address_line2'] ?? null,
                'area' => $validated['area'] ?? null,
                'city' => $validated['city'],
                'postal_code' => $validated['postal_code'] ?? null,
                'delivery_notes' => $validated['delivery_notes'] ?? null,
                'is_default' => $makeDefault,
            ]);
        });

        return redirect()
            ->route('account.addresses.index')
            ->with('success', "Address \"{$address->label}\" updated.");
    }

    public function setDefault(Request $request, Address $address): RedirectResponse
    {
        $this->authorizeOwner($request, $address);

        DB::transaction(function () use ($request, $address): void {
            $request->user()->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return back()->with('success', "Default delivery address set to \"{$address->label}\".");
    }

    public function destroy(Request $request, Address $address): RedirectResponse
    {
        $this->authorizeOwner($request, $address);

        $label = $address->label;
        $wasDefault = (bool) $address->is_default;

        DB::transaction(function () use ($request, $address, $wasDefault): void {
            $address->delete();

            if ($wasDefault) {
                $next = $request->user()
                    ->addresses()
                    ->orderByDesc('updated_at')
                    ->orderByDesc('id')
                    ->first();

                if ($next !== null) {
                    $next->update(['is_default' => true]);
                }
            }
        });

        $message = "Address \"{$label}\" deleted.";

        if ($wasDefault) {
            $promoted = $request->user()->addresses()->where('is_default', true)->first();

            if ($promoted !== null) {
                $message .= " \"{$promoted->label}\" is now your default address.";
            }
        }

        return redirect()
            ->route('account.addresses.index')
            ->with('success', $message);
    }

    private function authorizeOwner(Request $request, Address $address): void
    {
        $user = $request->user();

        if ($user === null || (int) $address->user_id !== (int) $user->id) {
            abort(403);
        }
    }

    private function normalizePhoneInput(Request $request): void
    {
        $phone = $request->input('phone');

        if (is_string($phone) || is_int($phone)) {
            $request->merge([
                'phone' => (string) preg_replace('/[\s\-()]+/', '', trim((string) $phone)),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAddress(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^(?:\+?254|0)?[17]\d{8}$/'],
            'address_line1' => ['required', 'string', 'min:3', 'max:160'],
            'address_line2' => ['nullable', 'string', 'max:160'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12', 'regex:/^[0-9]{5}$/'],
            'delivery_notes' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['sometimes', 'boolean'],
        ], [
            'phone.regex' => 'Enter a valid Kenyan mobile number, e.g. 0712 345 678 or +254712345678.',
            'postal_code.regex' => 'Postal code should be 5 digits, e.g. 00100.',
        ]);
    }
}
