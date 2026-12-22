import { ProductImage } from '@/components/storefront/product-image';
import type { ProductCard as ProductCardData } from '@/types/catalogue';
import { Link } from '@inertiajs/react';

export function ProductCard({ product }: { product: ProductCardData }) {
    return (
        <article className="vc-cat-card">
            <Link
                href={product.url}
                className="vc-cat-card-link"
                aria-label={product.name}
            >
                <div className="vc-ph">
                    {product.is_featured && (
                        <span className="vc-tag">Featured</span>
                    )}
                    {!product.in_stock && (
                        <span className="vc-tag vc-tag--muted">
                            Out of stock
                        </span>
                    )}
                    <ProductImage
                        image={product.image}
                        sizes="(max-width: 640px) 92vw, (max-width: 1100px) 44vw, 300px"
                        fallbackAlt={product.name}
                    />
                </div>
                <div className="vc-cat-card-body">
                    <div className="vc-cat-card-meta">
                        <span className="vc-mono">
                            {product.category?.name ?? 'Catalogue'}
                        </span>
                        {product.variant_count > 1 && (
                            <span className="vc-cat-card-count">
                                {product.variant_count} options
                            </span>
                        )}
                    </div>
                    <h3>{product.name}</h3>
                    {product.short_description && (
                        <p>{product.short_description}</p>
                    )}
                    <div className="vc-cat-card-foot">
                        <span className="vc-cat-card-price">
                            {product.price.label}
                        </span>
                        <span className="vc-go" aria-hidden="true">
                            →
                        </span>
                    </div>
                </div>
            </Link>
        </article>
    );
}
