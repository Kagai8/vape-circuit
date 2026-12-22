import { SeoHead } from '@/components/seo-head';
import { ProductCard } from '@/components/storefront/product-card';
import { Pagination } from '@/components/ui/pagination';
import StorefrontLayout from '@/layouts/storefront-layout';
import type {
    ActiveCategory,
    Breadcrumb,
    CatalogueFacets,
    CatalogueFilters,
    Paginated,
    ProductCard as ProductCardData,
    SeoPayload,
    SortOption,
} from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import { SlidersHorizontal, X } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';

interface ShopProps {
    products: Paginated<ProductCardData>;
    filters: CatalogueFilters;
    facets: CatalogueFacets;
    sort_options: SortOption[];
    has_active_filters: boolean;
    base_url: string;
    active_category: ActiveCategory | null;
    breadcrumbs: Breadcrumb[];
    seo: SeoPayload;
}

interface FilterState {
    q: string;
    category: string[];
    brand: string[];
    flavour: string[];
    min_price: string;
    max_price: string;
    stock: string;
    sort: string;
    attrs: Record<string, string[]>;
    ranges: Record<string, { min: string; max: string }>;
}

function stateFromFilters(filters: CatalogueFilters): FilterState {
    const attrs: Record<string, string[]> = {};
    const ranges: Record<string, { min: string; max: string }> = {};

    Object.entries(filters.attrs ?? {}).forEach(([slug, value]) => {
        if (Array.isArray(value)) {
            attrs[slug] = value;
        } else if (value && typeof value === 'object') {
            ranges[slug] = {
                min: value.min != null ? String(value.min) : '',
                max: value.max != null ? String(value.max) : '',
            };
        }
    });

    return {
        q: filters.q ?? '',
        category: filters.category ?? [],
        brand: filters.brand ?? [],
        flavour: filters.flavour ?? [],
        min_price: filters.min_price != null ? String(filters.min_price) : '',
        max_price: filters.max_price != null ? String(filters.max_price) : '',
        stock: filters.stock ?? '',
        sort: filters.sort ?? 'newest',
        attrs,
        ranges,
    };
}

function toggleValue(list: string[], value: string): string[] {
    return list.includes(value)
        ? list.filter((item) => item !== value)
        : [...list, value];
}

function buildQuery(state: FilterState, page?: number): string {
    const params = new URLSearchParams();

    if (state.q.trim() !== '') {
        params.set('q', state.q.trim());
    }

    state.category.forEach((value) => params.append('category[]', value));
    state.brand.forEach((value) => params.append('brand[]', value));
    state.flavour.forEach((value) => params.append('flavour[]', value));

    if (state.min_price.trim() !== '') {
        params.set('min_price', state.min_price.trim());
    }

    if (state.max_price.trim() !== '') {
        params.set('max_price', state.max_price.trim());
    }

    if (state.stock !== '') {
        params.set('stock', state.stock);
    }

    Object.entries(state.attrs).forEach(([slug, values]) => {
        values.forEach((value) => params.append(`attrs[${slug}][]`, value));
    });

    Object.entries(state.ranges).forEach(([slug, range]) => {
        if (range.min.trim() !== '') {
            params.set(`attrs[${slug}][min]`, range.min.trim());
        }

        if (range.max.trim() !== '') {
            params.set(`attrs[${slug}][max]`, range.max.trim());
        }
    });

    if (state.sort !== '') {
        params.set('sort', state.sort);
    }

    if (page && page > 1) {
        params.set('page', String(page));
    }

    return params.toString();
}

export default function Shop({
    products,
    filters,
    facets,
    sort_options,
    has_active_filters,
    base_url,
    active_category,
    breadcrumbs,
    seo,
}: ShopProps) {
    const filtersKey = JSON.stringify(filters);
    const [state, setState] = useState<FilterState>(() =>
        stateFromFilters(filters),
    );
    const [filtersOpen, setFiltersOpen] = useState(false);

    useEffect(() => {
        setState(stateFromFilters(filters));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [filtersKey]);

    const navigate = (next: FilterState, page?: number) => {
        setState(next);
        const query = buildQuery(next, page);

        router.get(
            query === '' ? base_url : `${base_url}?${query}`,
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    const clearAll = () => {
        const cleared: FilterState = {
            q: '',
            category: [],
            brand: [],
            flavour: [],
            min_price: '',
            max_price: '',
            stock: '',
            sort: 'newest',
            attrs: {},
            ranges: {},
        };

        navigate(cleared);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setFiltersOpen(false);
        navigate(state);
    };

    const activeChildren = useMemo(() => {
        if (!active_category) {
            return [];
        }

        if (active_category.children.length > 0) {
            return active_category.children;
        }

        if (active_category.parent) {
            const root = facets.categories.find(
                (category) => category.url === active_category.parent?.url,
            );

            return root?.children ?? [];
        }

        return [];
    }, [active_category, facets.categories]);

    const attributeName = (slug: string) =>
        facets.attributes.find((attribute) => attribute.slug === slug)?.name ??
        slug;

    const chips: Array<{ key: string; label: string; remove: () => void }> = [];

    if (state.q.trim() !== '') {
        chips.push({
            key: 'q',
            label: `“${state.q.trim()}”`,
            remove: () => navigate({ ...state, q: '' }),
        });
    }

    state.category.forEach((slug) => {
        chips.push({
            key: `category-${slug}`,
            label: slug,
            remove: () =>
                navigate({
                    ...state,
                    category: state.category.filter((item) => item !== slug),
                }),
        });
    });

    state.brand.forEach((value) => {
        chips.push({
            key: `brand-${value}`,
            label: value,
            remove: () =>
                navigate({
                    ...state,
                    brand: state.brand.filter((item) => item !== value),
                }),
        });
    });

    state.flavour.forEach((value) => {
        chips.push({
            key: `flavour-${value}`,
            label: value,
            remove: () =>
                navigate({
                    ...state,
                    flavour: state.flavour.filter((item) => item !== value),
                }),
        });
    });

    if (state.min_price !== '' || state.max_price !== '') {
        chips.push({
            key: 'price',
            label: `KES ${state.min_price || '0'} – ${state.max_price || '∞'}`,
            remove: () => navigate({ ...state, min_price: '', max_price: '' }),
        });
    }

    if (state.stock !== '') {
        chips.push({
            key: 'stock',
            label: state.stock === 'in_stock' ? 'In stock' : 'Out of stock',
            remove: () => navigate({ ...state, stock: '' }),
        });
    }

    Object.entries(state.attrs).forEach(([slug, values]) => {
        values.forEach((value) => {
            chips.push({
                key: `attr-${slug}-${value}`,
                label: `${attributeName(slug)}: ${value === '1' ? 'Yes' : value === '0' ? 'No' : value}`,
                remove: () =>
                    navigate({
                        ...state,
                        attrs: {
                            ...state.attrs,
                            [slug]: (state.attrs[slug] ?? []).filter(
                                (item) => item !== value,
                            ),
                        },
                    }),
            });
        });
    });

    Object.entries(state.ranges).forEach(([slug, range]) => {
        if (range.min === '' && range.max === '') {
            return;
        }

        chips.push({
            key: `range-${slug}`,
            label: `${attributeName(slug)}: ${range.min || '0'} – ${range.max || '∞'}`,
            remove: () =>
                navigate({
                    ...state,
                    ranges: {
                        ...state.ranges,
                        [slug]: { min: '', max: '' },
                    },
                }),
        });
    });

    const activeFilterCount = chips.length;
    const heading = active_category?.name ?? 'Shop the shelf.';
    const intro =
        active_category?.description ??
        'Devices, e-liquids, starter kits and the bits in between — filtered by what you actually care about.';

    return (
        <StorefrontLayout>
            <SeoHead
                title={seo.title}
                description={seo.description}
                canonical={seo.canonical}
                image={seo.image}
                imageAlt={seo.image_alt}
                type={seo.type}
                noindex={seo.noindex}
                jsonLd={seo.json_ld}
            />

            <div className="vc-surface">
                <section className="vc-cat-hero" id="top">
                    <div className="vc-wrap">
                        <nav aria-label="Breadcrumb" className="vc-cat-crumbs">
                            {breadcrumbs.map((crumb, index) => {
                                const isLast = index === breadcrumbs.length - 1;

                                return (
                                    <span key={crumb.url}>
                                        {index > 0 && (
                                            <i aria-hidden="true">/</i>
                                        )}
                                        {isLast ? (
                                            <span aria-current="page">
                                                {crumb.label}
                                            </span>
                                        ) : (
                                            <Link href={crumb.url}>
                                                {crumb.label}
                                            </Link>
                                        )}
                                    </span>
                                );
                            })}
                        </nav>

                        <span className="vc-mono vc-eyebrow">
                            {active_category?.parent
                                ? `${active_category.parent.name} / ${active_category.name}`
                                : 'The catalogue'}
                        </span>
                        <h1>{heading}</h1>
                        <p className="vc-cat-sub">{intro}</p>

                        <form
                            className="vc-cat-search"
                            role="search"
                            onSubmit={submit}
                        >
                            <label className="sr-only" htmlFor="catalogue-q">
                                Search the catalogue
                            </label>
                            <input
                                id="catalogue-q"
                                type="search"
                                value={state.q}
                                onChange={(event) =>
                                    setState({
                                        ...state,
                                        q: event.target.value,
                                    })
                                }
                                placeholder="Search products, flavours, brands or SKU…"
                                autoComplete="off"
                            />
                            <button type="submit" className="vc-pill">
                                Search
                            </button>
                        </form>

                        <div className="vc-cat-lanes">
                            <Link
                                href="/shop"
                                className={
                                    active_category === null
                                        ? 'vc-cat-lane is-active'
                                        : 'vc-cat-lane'
                                }
                            >
                                All
                            </Link>
                            {facets.categories.map((category) => {
                                const isActive =
                                    active_category?.slug === category.slug ||
                                    active_category?.parent?.url ===
                                        category.url;

                                return (
                                    <Link
                                        key={category.id}
                                        href={category.url}
                                        className={
                                            isActive
                                                ? 'vc-cat-lane is-active'
                                                : 'vc-cat-lane'
                                        }
                                    >
                                        {category.name}
                                    </Link>
                                );
                            })}
                        </div>

                        {activeChildren.length > 0 && (
                            <div className="vc-cat-lanes vc-cat-lanes--sub">
                                {activeChildren.map((child) => {
                                    const isActive =
                                        active_category?.url === child.url;

                                    return (
                                        <Link
                                            key={child.url}
                                            href={child.url}
                                            className={
                                                isActive
                                                    ? 'vc-cat-lane is-active'
                                                    : 'vc-cat-lane'
                                            }
                                        >
                                            {child.name}
                                        </Link>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </section>

                <section className="vc-cat-main vc-wrap">
                    <div className="vc-cat-toolbar">
                        <div className="vc-cat-toolbar-left">
                            <button
                                type="button"
                                className="vc-cat-filter-toggle"
                                aria-expanded={filtersOpen}
                                onClick={() => setFiltersOpen(!filtersOpen)}
                            >
                                <SlidersHorizontal
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Filters
                                {activeFilterCount > 0 && (
                                    <b>{activeFilterCount}</b>
                                )}
                            </button>
                            <p className="vc-cat-count" aria-live="polite">
                                {products.total === 0 ? (
                                    'No products'
                                ) : (
                                    <>
                                        Showing{' '}
                                        <b>
                                            {products.from}–{products.to}
                                        </b>{' '}
                                        of <b>{products.total}</b>
                                    </>
                                )}
                            </p>
                        </div>

                        <label className="vc-cat-sort">
                            <span className="vc-mono">Sort</span>
                            <select
                                value={state.sort}
                                onChange={(event) =>
                                    navigate({
                                        ...state,
                                        sort: event.target.value,
                                    })
                                }
                            >
                                {sort_options.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>

                    {chips.length > 0 && (
                        <div className="vc-cat-chips">
                            {chips.map((chip) => (
                                <button
                                    key={chip.key}
                                    type="button"
                                    className="vc-cat-chip"
                                    onClick={chip.remove}
                                >
                                    {chip.label}
                                    <X aria-hidden="true" className="size-3" />
                                    <span className="sr-only">
                                        Remove filter
                                    </span>
                                </button>
                            ))}
                            <button
                                type="button"
                                className="vc-cat-chip-clear"
                                onClick={clearAll}
                            >
                                Clear all
                            </button>
                        </div>
                    )}

                    <div className="vc-cat-layout">
                        <aside
                            className={`vc-cat-sidebar ${filtersOpen ? 'is-open' : ''}`}
                            aria-label="Catalogue filters"
                        >
                            <form onSubmit={submit}>
                                {/* Category */}
                                <div className="vc-cat-fgroup">
                                    <h2>Category</h2>
                                    <div className="vc-cat-flist">
                                        {facets.categories.map((category) => (
                                            <div key={category.id}>
                                                <label className="vc-cat-check">
                                                    <input
                                                        type="checkbox"
                                                        checked={state.category.includes(
                                                            category.slug,
                                                        )}
                                                        onChange={() =>
                                                            navigate({
                                                                ...state,
                                                                category:
                                                                    toggleValue(
                                                                        state.category,
                                                                        category.slug,
                                                                    ),
                                                            })
                                                        }
                                                    />
                                                    <span>{category.name}</span>
                                                </label>
                                                {category.children.map(
                                                    (child) => (
                                                        <label
                                                            key={child.id}
                                                            className="vc-cat-check vc-cat-check--child"
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                checked={state.category.includes(
                                                                    child.slug,
                                                                )}
                                                                onChange={() =>
                                                                    navigate({
                                                                        ...state,
                                                                        category:
                                                                            toggleValue(
                                                                                state.category,
                                                                                child.slug,
                                                                            ),
                                                                    })
                                                                }
                                                            />
                                                            <span>
                                                                {child.name}
                                                            </span>
                                                        </label>
                                                    ),
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                {facets.brands.length > 0 && (
                                    <div className="vc-cat-fgroup">
                                        <h2>Brand</h2>
                                        <div className="vc-cat-flist">
                                            {facets.brands.map((brand) => (
                                                <label
                                                    key={brand}
                                                    className="vc-cat-check"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={state.brand.includes(
                                                            brand.toLowerCase(),
                                                        )}
                                                        onChange={() =>
                                                            navigate({
                                                                ...state,
                                                                brand: toggleValue(
                                                                    state.brand,
                                                                    brand.toLowerCase(),
                                                                ),
                                                            })
                                                        }
                                                    />
                                                    <span>{brand}</span>
                                                </label>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                {facets.flavours.length > 0 && (
                                    <div className="vc-cat-fgroup">
                                        <h2>Flavour</h2>
                                        <div className="vc-cat-flist">
                                            {facets.flavours.map((flavour) => (
                                                <label
                                                    key={flavour}
                                                    className="vc-cat-check"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={state.flavour.includes(
                                                            flavour.toLowerCase(),
                                                        )}
                                                        onChange={() =>
                                                            navigate({
                                                                ...state,
                                                                flavour:
                                                                    toggleValue(
                                                                        state.flavour,
                                                                        flavour.toLowerCase(),
                                                                    ),
                                                            })
                                                        }
                                                    />
                                                    <span>{flavour}</span>
                                                </label>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                <div className="vc-cat-fgroup">
                                    <h2>Price (KES)</h2>
                                    <div className="vc-cat-range">
                                        <label>
                                            <span className="sr-only">
                                                Minimum price
                                            </span>
                                            <input
                                                type="number"
                                                inputMode="numeric"
                                                min={0}
                                                value={state.min_price}
                                                onChange={(event) =>
                                                    setState({
                                                        ...state,
                                                        min_price:
                                                            event.target.value,
                                                    })
                                                }
                                                placeholder={
                                                    facets.price.min > 0
                                                        ? String(
                                                              Math.floor(
                                                                  facets.price
                                                                      .min,
                                                              ),
                                                          )
                                                        : 'Min'
                                                }
                                            />
                                        </label>
                                        <span aria-hidden="true">–</span>
                                        <label>
                                            <span className="sr-only">
                                                Maximum price
                                            </span>
                                            <input
                                                type="number"
                                                inputMode="numeric"
                                                min={0}
                                                value={state.max_price}
                                                onChange={(event) =>
                                                    setState({
                                                        ...state,
                                                        max_price:
                                                            event.target.value,
                                                    })
                                                }
                                                placeholder={
                                                    facets.price.max > 0
                                                        ? String(
                                                              Math.ceil(
                                                                  facets.price
                                                                      .max,
                                                              ),
                                                          )
                                                        : 'Max'
                                                }
                                            />
                                        </label>
                                    </div>
                                </div>

                                <div className="vc-cat-fgroup">
                                    <h2>Availability</h2>
                                    <div className="vc-cat-flist">
                                        {[
                                            { value: '', label: 'Any' },
                                            {
                                                value: 'in_stock',
                                                label: 'In stock',
                                            },
                                            {
                                                value: 'out_of_stock',
                                                label: 'Out of stock',
                                            },
                                        ].map((option) => (
                                            <label
                                                key={option.value}
                                                className="vc-cat-check vc-cat-check--radio"
                                            >
                                                <input
                                                    type="radio"
                                                    name="stock"
                                                    checked={
                                                        state.stock ===
                                                        option.value
                                                    }
                                                    onChange={() =>
                                                        navigate({
                                                            ...state,
                                                            stock: option.value,
                                                        })
                                                    }
                                                />
                                                <span>{option.label}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>

                                {facets.attributes.map((attribute) => {
                                    if (
                                        attribute.type === 'number' &&
                                        attribute.min != null &&
                                        attribute.max != null
                                    ) {
                                        const range = state.ranges[
                                            attribute.slug
                                        ] ?? { min: '', max: '' };

                                        return (
                                            <div
                                                key={attribute.slug}
                                                className="vc-cat-fgroup"
                                            >
                                                <h2>
                                                    {attribute.name}
                                                    {attribute.unit
                                                        ? ` (${attribute.unit})`
                                                        : ''}
                                                </h2>
                                                <div className="vc-cat-range">
                                                    <label>
                                                        <span className="sr-only">
                                                            Minimum{' '}
                                                            {attribute.name}
                                                        </span>
                                                        <input
                                                            type="number"
                                                            value={range.min}
                                                            onChange={(event) =>
                                                                setState({
                                                                    ...state,
                                                                    ranges: {
                                                                        ...state.ranges,
                                                                        [attribute.slug]:
                                                                            {
                                                                                min: event
                                                                                    .target
                                                                                    .value,
                                                                                max: range.max,
                                                                            },
                                                                    },
                                                                })
                                                            }
                                                            placeholder={String(
                                                                attribute.min,
                                                            )}
                                                        />
                                                    </label>
                                                    <span aria-hidden="true">
                                                        –
                                                    </span>
                                                    <label>
                                                        <span className="sr-only">
                                                            Maximum{' '}
                                                            {attribute.name}
                                                        </span>
                                                        <input
                                                            type="number"
                                                            value={range.max}
                                                            onChange={(event) =>
                                                                setState({
                                                                    ...state,
                                                                    ranges: {
                                                                        ...state.ranges,
                                                                        [attribute.slug]:
                                                                            {
                                                                                min: range.min,
                                                                                max: event
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                    },
                                                                })
                                                            }
                                                            placeholder={String(
                                                                attribute.max,
                                                            )}
                                                        />
                                                    </label>
                                                </div>
                                            </div>
                                        );
                                    }

                                    return (
                                        <div
                                            key={attribute.slug}
                                            className="vc-cat-fgroup"
                                        >
                                            <h2>{attribute.name}</h2>
                                            <div className="vc-cat-flist">
                                                {(attribute.options ?? []).map(
                                                    (option) => (
                                                        <label
                                                            key={option.value}
                                                            className="vc-cat-check"
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                checked={(
                                                                    state.attrs[
                                                                        attribute
                                                                            .slug
                                                                    ] ?? []
                                                                ).includes(
                                                                    option.value,
                                                                )}
                                                                onChange={() =>
                                                                    navigate({
                                                                        ...state,
                                                                        attrs: {
                                                                            ...state.attrs,
                                                                            [attribute.slug]:
                                                                                toggleValue(
                                                                                    state
                                                                                        .attrs[
                                                                                        attribute
                                                                                            .slug
                                                                                    ] ??
                                                                                        [],
                                                                                    option.value,
                                                                                ),
                                                                        },
                                                                    })
                                                                }
                                                            />
                                                            <span>
                                                                {option.label}
                                                            </span>
                                                        </label>
                                                    ),
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}

                                <div className="vc-cat-factions">
                                    <button
                                        type="submit"
                                        className="vc-pill justify-center"
                                    >
                                        Apply filters
                                    </button>
                                    {has_active_filters && (
                                        <button
                                            type="button"
                                            className="vc-cat-clear"
                                            onClick={clearAll}
                                        >
                                            Clear all
                                        </button>
                                    )}
                                </div>
                            </form>
                        </aside>

                        <div className="vc-cat-results">
                            {products.data.length === 0 ? (
                                <div className="vc-cat-empty">
                                    <span className="vc-mono">
                                        Nothing on the shelf
                                    </span>
                                    <h2>
                                        {state.q.trim() !== ''
                                            ? `No matches for “${state.q.trim()}”.`
                                            : 'No products match these filters yet.'}
                                    </h2>
                                    <p>
                                        Try a shorter search term, loosen a
                                        filter, or browse the full shelf.
                                    </p>
                                    <div className="vc-cat-empty-actions">
                                        {activeFilterCount > 0 && (
                                            <button
                                                type="button"
                                                className="vc-pill"
                                                onClick={clearAll}
                                            >
                                                Clear filters
                                            </button>
                                        )}
                                        {active_category !== null && (
                                            <Link
                                                href="/shop"
                                                className="vc-ghost"
                                            >
                                                Browse all products →
                                            </Link>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div className="vc-cat-grid">
                                    {products.data.map((product) => (
                                        <ProductCard
                                            key={product.id}
                                            product={product}
                                        />
                                    ))}
                                </div>
                            )}

                            <Pagination
                                currentPage={products.current_page}
                                lastPage={products.last_page}
                                hrefForPage={(page) => {
                                    const link = products.links[page];

                                    if (link?.url) {
                                        return link.url;
                                    }

                                    const query = buildQuery(state, page);

                                    return query === ''
                                        ? base_url
                                        : `${base_url}?${query}`;
                                }}
                                className="vc-cat-pagination"
                            />
                        </div>
                    </div>
                </section>
            </div>
        </StorefrontLayout>
    );
}
