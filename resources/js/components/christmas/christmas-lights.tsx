import { useId, useLayoutEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react';

import { SANTA_FLY_EVENT } from '@/components/christmas/santa-sleigh';
import { cn } from '@/lib/utils';

const BULB_COLORS = ['#e11d2e', '#22c55e', '#facc15', '#3b82f6', '#fb923c'];
const BULB_COUNT = 40;

/** Strings of flashing bulbs that hang along the bottom edge of the header. */
export function ChristmasLights() {
    return (
        <div aria-hidden className="xmas-lights">
            {Array.from({ length: BULB_COUNT }, (_, i) => (
                <span
                    key={i}
                    className="xmas-bulb"
                    style={
                        {
                            '--bulb': BULB_COLORS[i % BULB_COLORS.length],
                            animationDelay: `${((i * 0.37) % 1.8).toFixed(2)}s`,
                        } as CSSProperties
                    }
                />
            ))}
        </div>
    );
}

/** A thick, horizontal red-and-white candy cane resting on the bottom edge of a header. Place it inside a `relative` parent. */
export function ChristmasCandyCane({ className, onClick }: { className?: string; onClick?: () => void }) {
    const stripeId = `candy-${useId().replace(/:/g, '')}`;

    return (
        <button
            type="button"
            aria-label="Send Santa across the screen"
            onClick={() => {
                onClick?.();
                window.dispatchEvent(new Event(SANTA_FLY_EVENT));
            }}
            className={cn(
                'absolute inset-x-0 -bottom-1.5 cursor-pointer rounded-full bg-transparent p-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden',
                className,
            )}
        >
            <svg aria-hidden viewBox="0 0 240 24" className="block h-auto w-full">
                <defs>
                    <pattern id={stripeId} width={4} height={4} patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                        <rect width={4} height={4} fill="#ffffff" />
                        <rect width={2} height={4} fill="#e11d2e" />
                    </pattern>
                </defs>
                <path
                    d="M6 16H210Q232 16 232 10Q232 5 226 5Q220 5 220 9"
                    fill="none"
                    stroke={`url(#${stripeId})`}
                    strokeWidth={8}
                    strokeLinecap="round"
                />
            </svg>
        </button>
    );
}

const LEAF_FILLS = ['#166534', '#15803d', '#22c55e'];
const LEAVES = Array.from({ length: 14 }, (_, i) => ({ angle: (i / 14) * 360, fill: LEAF_FILLS[i % LEAF_FILLS.length] }));

/** A holly wreath ringing a 20px mark. Place it inside a `relative` wrapper around the mark. */
export function ChristmasWreath() {
    return (
        <svg aria-hidden viewBox="0 0 40 40" className="pointer-events-none absolute -top-2.5 -left-2.5 size-10">
            {LEAVES.map(({ angle, fill }) => (
                <ellipse key={angle} cx={20} cy={3.6} rx={3} ry={1.5} fill={fill} transform={`rotate(${angle} 20 20)`} />
            ))}
            <circle cx={20} cy={36.4} r={1.1} fill="#e11d2e" />
            <ellipse cx={17.4} cy={36.6} rx={2.2} ry={1.2} fill="#dc2626" transform="rotate(-30 17.4 36.6)" />
            <ellipse cx={22.6} cy={36.6} rx={2.2} ry={1.2} fill="#dc2626" transform="rotate(30 22.6 36.6)" />
        </svg>
    );
}

const SPRIG_LEAVES = Array.from({ length: 6 }, (_, i) => {
    const t = 0.12 + i * 0.14;
    const x = (1 - t) ** 2 * 12 + 2 * (1 - t) * t * 2 + t * t * 12;
    const y = (1 - t) ** 2 * 38 + 2 * (1 - t) * t * 20 + t * t * 2;
    const side = i % 2 === 0 ? -1 : 1;
    return { cx: x + side * 2.9, cy: y, angle: -side * 25, fill: LEAF_FILLS[i % LEAF_FILLS.length] };
});

/** One holly sprig curving up a side of a title. */
function HollySprig({ mirrored = false }: { mirrored?: boolean }) {
    return (
        <svg aria-hidden viewBox="0 0 24 40" className="pointer-events-none size-full" style={mirrored ? { transform: 'scaleX(-1)' } : undefined}>
            <path d="M12 38Q2 20 12 2" fill="none" stroke="#166534" strokeWidth={1.1} />
            {SPRIG_LEAVES.map(({ cx, cy, angle, fill }, i) => (
                <ellipse key={i} cx={cx} cy={cy} rx={3} ry={1.5} fill={fill} transform={`rotate(${angle} ${cx} ${cy})`} />
            ))}
            <circle cx={12} cy={3.5} r={1.2} fill="#e11d2e" />
            <circle cx={13.6} cy={5.2} r={1.1} fill="#dc2626" />
        </svg>
    );
}

/** Holly sprigs curving around both ends of a title. */
export function ChristmasTitleWreath({ children }: { children: ReactNode }) {
    return (
        <span className="relative inline-flex items-center px-6">
            <span aria-hidden className="absolute top-1/2 left-0 h-10 w-6 -translate-y-1/2">
                <HollySprig />
            </span>
            {children}
            <span aria-hidden className="absolute top-1/2 right-0 h-10 w-6 -translate-y-1/2">
                <HollySprig mirrored />
            </span>
        </span>
    );
}

const CARD_PAD = 16; // room around the card for the ring
const CARD_RING_INSET = 8; // how far the vine sits outside the card edge
const CARD_LEAF_STEP = 13;

/** Points spaced evenly around a rectangle, each with its tangent angle in degrees. */
function perimeterPoints(x0: number, y0: number, x1: number, y1: number, step: number) {
    const edges: [number, number, number, number][] = [
        [x0, y0, x1, y0],
        [x1, y0, x1, y1],
        [x1, y1, x0, y1],
        [x0, y1, x0, y0],
    ];
    return edges.flatMap(([ax, ay, bx, by]) => {
        const n = Math.max(1, Math.round(Math.hypot(bx - ax, by - ay) / step));
        const angle = (Math.atan2(by - ay, bx - ax) * 180) / Math.PI;
        return Array.from({ length: n }, (_, i) => {
            const t = (i + 0.5) / n;
            return { x: ax + (bx - ax) * t, y: ay + (by - ay) * t, angle };
        });
    });
}

function CardRing({ width, height }: { width: number; height: number }) {
    const inset = CARD_PAD - CARD_RING_INSET;
    const x0 = inset;
    const y0 = inset;
    const x1 = width - inset;
    const y1 = height - inset;
    const points = perimeterPoints(x0, y0, x1, y1, CARD_LEAF_STEP);

    return (
        <svg aria-hidden width={width} height={height} viewBox={`0 0 ${width} ${height}`} className="pointer-events-none absolute inset-0">
            <rect x={x0} y={y0} width={x1 - x0} height={y1 - y0} rx={6} fill="none" stroke="#166534" strokeWidth={1.5} />
            {points.map(({ x, y, angle }, i) => (
                <ellipse
                    key={i}
                    cx={x}
                    cy={y}
                    rx={4.5}
                    ry={1.9}
                    fill={LEAF_FILLS[i % LEAF_FILLS.length]}
                    transform={`rotate(${angle + (i % 2 ? 40 : -40)} ${x} ${y})`}
                />
            ))}
            {points.map(({ x, y }, i) => (i % 9 === 4 ? <circle key={`b${i}`} cx={x} cy={y} r={1.5} fill="#e11d2e" /> : null))}
            <g transform={`translate(${width / 2} ${y0})`}>
                <ellipse cx={-4} cy={-1} rx={4} ry={2.2} transform="rotate(-30 -4 -1)" fill="#dc2626" />
                <ellipse cx={4} cy={-1} rx={4} ry={2.2} transform="rotate(30 4 -1)" fill="#dc2626" />
                <circle cx={0} cy={-0.5} r={1.6} fill="#991b1b" />
            </g>
        </svg>
    );
}

/** Wraps a card in a holly-and-evergreen wreath that follows its edges. Renders the card unchanged when disabled. */
export function ChristmasCardWreath({ enabled, children }: { enabled: boolean; children: ReactNode }) {
    const ref = useRef<HTMLDivElement>(null);
    const [box, setBox] = useState<{ width: number; height: number } | null>(null);

    useLayoutEffect(() => {
        const el = ref.current;
        if (!enabled || !el) return;
        const update = () => setBox({ width: el.offsetWidth, height: el.offsetHeight });
        update();
        const observer = new ResizeObserver(update);
        observer.observe(el);
        return () => observer.disconnect();
    }, [enabled]);

    if (!enabled) return <>{children}</>;

    return (
        <div ref={ref} className="relative" style={{ padding: CARD_PAD }}>
            {box && <CardRing width={box.width} height={box.height} />}
            {children}
        </div>
    );
}
