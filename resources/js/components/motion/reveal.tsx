import { EASE_OUT } from '@/lib/motion';
import { motion, useReducedMotion } from 'framer-motion';
import type { ReactNode } from 'react';

interface RevealProps {
    children: ReactNode;
    className?: string;
    delay?: number;
    y?: number;
    once?: boolean;
}

export function Reveal({
    children,
    className,
    delay = 0,
    y = 20,
    once = true,
}: RevealProps) {
    const reduceMotion = useReducedMotion();

    if (reduceMotion) {
        return <div className={className}>{children}</div>;
    }

    return (
        <motion.div
            className={className}
            initial={{ opacity: 0, y }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once, margin: '-70px' }}
            transition={{ duration: 0.58, ease: EASE_OUT, delay }}
        >
            {children}
        </motion.div>
    );
}

interface MarqueeProps {
    children: ReactNode;
    className?: string;
    durationSeconds?: number;
}

export function Marquee({
    children,
    className,
    durationSeconds = 36,
}: MarqueeProps) {
    return (
        <div
            className={`group flex overflow-hidden ${className ?? ''}`}
            aria-hidden="true"
        >
            {[0, 1].map((copy) => (
                <div
                    key={copy}
                    className="flex shrink-0 animate-marquee items-center group-hover:[animation-play-state:paused]"
                    style={{ animationDuration: `${durationSeconds}s` }}
                >
                    {children}
                </div>
            ))}
        </div>
    );
}
