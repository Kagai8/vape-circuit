import type { ProductImagePayload } from '@/types/catalogue';

interface ProductImageProps {
    image: ProductImagePayload | null;
    className?: string;
    sizes?: string;
    alt?: string;
    fallbackAlt?: string;
    priority?: boolean;
}

export function ProductImage({
    image,
    className,
    sizes = '(max-width: 640px) 92vw, (max-width: 1100px) 45vw, 320px',
    alt,
    fallbackAlt = 'Vape Circuit product',
    priority = false,
}: ProductImageProps) {
    if (!image) {
        return (
            <span
                aria-hidden="true"
                className={`vc-ph-empty ${className ?? ''}`}
            />
        );
    }

    return (
        <picture className={className}>
            <source
                type="image/webp"
                srcSet={image.webp_srcset}
                sizes={sizes}
            />
            <img
                src={image.jpeg}
                srcSet={image.jpeg_srcset}
                sizes={sizes}
                alt={alt ?? image.alt ?? fallbackAlt}
                width={image.width || undefined}
                height={image.height || undefined}
                loading={priority ? 'eager' : 'lazy'}
                decoding="async"
            />
        </picture>
    );
}
