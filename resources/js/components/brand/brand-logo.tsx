import { cn } from '@/lib/utils';

const V_PATH = 'M26 117 H163 L281 342 L502 33 H557 L274 433 H198 Z';
const SLASH_NAVY = 'M402 33 H468 L285 292 L254 240 Z';
const C_PATH = 'M537 114 H797 L729 215 H580 L500 329 H699 L627 433 H311 Z';
const SLASH_BLUE = 'M733 329 H791 L719 433 H660 Z';

type BrandTone = 'brand' | 'white' | 'navy';

const toneColors: Record<BrandTone, { v: string; c: string }> = {
    brand: { v: '#0B1E35', c: '#0B66FF' },
    white: { v: '#FFFFFF', c: '#FFFFFF' },
    navy: { v: '#0B1E35', c: '#0B1E35' },
};

export function BrandMark({
    className,
    tone = 'brand',
    title,
}: {
    className?: string;
    tone?: BrandTone;
    title?: string;
}) {
    const colors = toneColors[tone];

    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 840 450"
            className={cn('h-8 w-auto', className)}
            role={title ? 'img' : undefined}
            aria-label={title}
            aria-hidden={title ? undefined : true}
        >
            {title && <title>{title}</title>}
            <path d={V_PATH} fill={colors.v} />
            <path d={SLASH_NAVY} fill={colors.v} />
            <path d={C_PATH} fill={colors.c} />
            <path d={SLASH_BLUE} fill={colors.c} />
        </svg>
    );
}

export function BrandLockup({
    className,
    tone = 'brand',
    alt = 'Vape Circuit',
}: {
    className?: string;
    tone?: BrandTone;
    alt?: string;
}) {
    const src =
        tone === 'brand'
            ? '/brand/vape-circuit-lockup.svg'
            : `/brand/vape-circuit-lockup-${tone}.svg`;

    return (
        <img
            src={src}
            alt={alt}
            width={1220}
            height={240}
            draggable={false}
            className={cn('h-8 w-auto select-none', className)}
        />
    );
}
