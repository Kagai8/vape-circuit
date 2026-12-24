<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttributeController extends Controller
{
    public function index(Request $request): Response
    {
        $attributes = Attribute::query()
            ->withCount('values as values_count')
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (Attribute $attribute): array => [
                'id' => $attribute->id,
                'name' => $attribute->name,
                'slug' => $attribute->slug,
                'type' => $attribute->type,
                'unit' => $attribute->unit,
                'is_filterable' => (bool) $attribute->is_filterable,
                'position' => (int) $attribute->position,
                'values_count' => (int) $attribute->values_count,
                'is_product_count' => $attribute->values()->distinct()->count('product_id'),
            ]);

        return Inertia::render('admin/attributes/index', [
            'attributes' => $attributes,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/attributes/form', [
            'attribute' => null,
            'types' => Attribute::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateAttribute($request);
        $max = Attribute::query()->max('position');
        $position = isset($data['position']) ? (int) $data['position'] : ($max === null ? 0 : (int) $max + 1);

        Attribute::create([
            'name' => trim($data['name']),
            'slug' => $this->uniqueSlug($data['slug'] ?? '', $data['name'], null),
            'type' => $data['type'],
            'unit' => $this->nullableTrim($data['unit'] ?? null),
            'is_filterable' => (bool) ($data['is_filterable'] ?? true),
            'position' => $position,
        ]);

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute created.');
    }

    public function edit(Attribute $attribute): Response
    {
        return Inertia::render('admin/attributes/form', [
            'attribute' => [
                'id' => $attribute->id,
                'name' => $attribute->name,
                'slug' => $attribute->slug,
                'type' => $attribute->type,
                'unit' => $attribute->unit,
                'is_filterable' => (bool) $attribute->is_filterable,
                'position' => (int) $attribute->position,
                'values_count' => $attribute->values()->count(),
            ],
            'types' => Attribute::TYPES,
        ]);
    }

    public function update(Request $request, Attribute $attribute): RedirectResponse
    {
        $data = $this->validateAttribute($request, $attribute);

        if ($attribute->type !== $data['type'] && $attribute->values()->exists()) {
            throw ValidationException::withMessages([
                'type' => 'Clear this attribute from products before changing its type.',
            ]);
        }

        $slugInput = trim((string) ($data['slug'] ?? ''));
        $attribute->fill([
            'name' => trim($data['name']),
            'slug' => $slugInput !== '' ? $this->uniqueSlug($slugInput, $data['name'], $attribute->id) : $attribute->slug,
            'type' => $data['type'],
            'unit' => $this->nullableTrim($data['unit'] ?? null),
            'is_filterable' => (bool) ($data['is_filterable'] ?? true),
            'position' => (int) ($data['position'] ?? $attribute->position),
        ]);
        $attribute->save();

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute saved.');
    }

    public function destroy(Attribute $attribute): RedirectResponse
    {
        if ($attribute->values()->exists()) {
            throw ValidationException::withMessages([
                'attribute' => 'Remove this attribute from products before deleting it.',
            ]);
        }

        $attribute->delete();

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAttribute(Request $request, ?Attribute $attribute = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => [
                'nullable',
                'string',
                'max:80',
                'alpha_dash',
                Rule::unique('attributes', 'slug')->ignore($attribute?->id),
            ],
            'type' => ['required', Rule::in(Attribute::TYPES)],
            'unit' => ['nullable', 'string', 'max:20'],
            'is_filterable' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    private function uniqueSlug(string $slugInput, string $name, ?int $ignoreId): string
    {
        $base = trim($slugInput) !== '' ? trim($slugInput) : Str::slug($name);
        $base = Str::limit($base !== '' ? $base : 'attribute', 70, '');
        $slug = $base;
        $counter = 2;

        while (Attribute::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = Str::limit($base, 70 - strlen((string) $counter) - 1, '').'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
