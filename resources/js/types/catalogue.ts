export interface ImageDerivatives {
    jpeg: string;
    webp: string;
    jpeg_srcset: string;
    webp_srcset: string;
}

export interface ProductImagePayload extends ImageDerivatives {
    id: number;
    alt: string;
    width: number;
    height: number;
    is_primary: boolean;
    position: number;
}

export interface SeoPayload {
    title: string;
    description: string;
    canonical: string;
    image: string;
    image_alt?: string;
    type: 'website' | 'article' | 'product';
    noindex: boolean;
    json_ld: Array<Record<string, unknown>>;
}

export interface Breadcrumb {
    label: string;
    url: string;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface ProductCard {
    id: number;
    name: string;
    slug: string;
    url: string;
    category: { name: string; url: string } | null;
    short_description: string | null;
    price: {
        min: number;
        max: number;
        is_range: boolean;
        label: string;
    };
    stock_state: 'in_stock' | 'low_stock' | 'out_of_stock';
    in_stock: boolean;
    total_stock: number;
    variant_count: number;
    quick_add_variants?: Array<{
        id: number;
        name: string | null;
        sku: string | null;
        price: number;
        price_label: string;
        stock: number;
        in_stock: boolean;
    }>;
    is_featured: boolean;
    image: ProductImagePayload | null;
    brand: string | null;
    flavour: string | null;
}

export interface FacetCategory {
    id: number;
    name: string;
    slug: string;
    url: string;
    children: Array<{ id: number; name: string; slug: string; url: string }>;
}

export interface FacetOption {
    value: string;
    label: string;
}

export interface FacetAttribute {
    slug: string;
    name: string;
    type: 'text' | 'number' | 'boolean';
    unit?: string | null;
    min?: number;
    max?: number;
    options?: FacetOption[];
}

export interface CatalogueFacets {
    categories: FacetCategory[];
    brands: string[];
    flavours: string[];
    attributes: FacetAttribute[];
    price: { min: number; max: number };
}

export interface CatalogueFilters {
    q: string;
    category: string[];
    brand: string[];
    flavour: string[];
    min_price: number | null;
    max_price: number | null;
    stock: 'in_stock' | 'out_of_stock' | null;
    attrs: Record<string, string[] | { min?: number; max?: number }>;
    sort: string;
}

export interface SortOption {
    value: string;
    label: string;
}

export interface ActiveCategory {
    id: number;
    name: string;
    slug: string;
    url: string;
    description: string | null;
    image: ProductImagePayload | null;
    parent: { name: string; url: string } | null;
    children: Array<{ name: string; url: string }>;
}

export interface ProductAttributeRow {
    name: string;
    slug: string;
    type: string;
    value: string;
}

export interface ProductOptionGroup {
    id: number;
    name: string;
    values: Array<{ id: number; value: string }>;
}

export interface ProductVariantPayload {
    id: number;
    name: string | null;
    sku: string;
    price: number;
    price_label: string;
    compare_at_price: number | null;
    compare_at_label: string | null;
    stock: number;
    is_active: boolean;
    in_stock: boolean;
    options: Record<string, number>;
}

export interface ProductDetail {
    id: number;
    name: string;
    slug: string;
    url: string;
    short_description: string | null;
    description: string | null;
    is_featured: boolean;
    category: {
        id: number;
        name: string;
        url: string;
        parent: { name: string; url: string } | null;
    };
    breadcrumbs: Breadcrumb[];
    images: ProductImagePayload[];
    attributes: ProductAttributeRow[];
    option_groups: ProductOptionGroup[];
    variants: ProductVariantPayload[];
    default_variant_id: number | null;
    price_range: {
        min: number;
        max: number;
        is_range: boolean;
        label: string;
    };
    in_stock: boolean;
    image: ProductImagePayload | null;
}
