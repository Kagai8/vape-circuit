interface ContentImageProps {
    src: string | null;
    webp?: string | null;
    srcSet?: string | null;
    webpSrcSet?: string | null;
    width?: number | null;
    height?: number | null;
    alt: string;
    sizes?: string;
    priority?: boolean;
}

export function ContentImage({
    src,
    webp,
    srcSet,
    webpSrcSet,
    width,
    height,
    alt,
    sizes,
    priority = false,
}: ContentImageProps) {
    if (!src) {
        return null;
    }

    const hasWebp = Boolean(webp || webpSrcSet);

    return (
        <picture>
            {hasWebp && (
                <source
                    type="image/webp"
                    srcSet={webpSrcSet ?? webp ?? undefined}
                    sizes={sizes}
                />
            )}
            <img
                src={src}
                srcSet={srcSet ?? undefined}
                sizes={sizes}
                alt={alt}
                width={width ?? undefined}
                height={height ?? undefined}
                loading={priority ? 'eager' : 'lazy'}
                decoding="async"
            />
        </picture>
    );
}
