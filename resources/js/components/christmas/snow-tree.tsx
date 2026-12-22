import { useEffect, useState, type CSSProperties } from 'react';

/** Full snow coverage. */
const FULL_SNOW = 1;
/** Snow rebuilds from bare to full in one minute: 30 ticks of 2 seconds. */
const SNOW_TICK_MS = 2000;
const SNOW_STEP = FULL_SNOW / 30;

const TIERS = [
    { top: 3, points: '20,3 32,22 8,22', fill: '#16a34a' },
    { top: 14, points: '20,14 35,36 5,36', fill: '#15803d' },
    { top: 25, points: '20,25 38,44 2,44', fill: '#166534' },
];

const TREE_LIGHTS = [
    { x: 19, y: 10, color: '#facc15' },
    { x: 24, y: 16, color: '#e11d2e' },
    { x: 14, y: 21, color: '#3b82f6' },
    { x: 26, y: 22, color: '#22c55e' },
    { x: 12, y: 31, color: '#facc15' },
    { x: 28, y: 31, color: '#e11d2e' },
    { x: 20, y: 33, color: '#fb923c' },
    { x: 9, y: 40, color: '#22c55e' },
    { x: 31, y: 40, color: '#facc15' },
    { x: 20, y: 39, color: '#3b82f6' },
];

/** Gift boxes at the tree's base, sitting on the snowy dirt. Ribbons run across the box and over the top. */
const PRESENTS = [
    { x: 3, y: 46, w: 7, h: 6.5, color: '#dc2626', ribbon: '#facc15' },
    { x: 12, y: 47.5, w: 5, h: 5, color: '#16a34a', ribbon: '#f8fafc' },
    { x: 28, y: 45.5, w: 6, h: 7, color: '#2563eb', ribbon: '#f8fafc' },
];

/** A scalloped band of snow, drawn at each tier's top and clipped to the tier's triangle. */
const SNOW_BAND = 'M0 0H40V7Q36 11 32 7T24 7T16 7T8 7T0 7Z';

/**
 * A clickable Christmas tree with snow on its branches, standing in snow-covered dirt.
 * Clicking knocks the snow off; it builds back up to full in one minute.
 */
export function SnowTree() {
    const [snow, setSnow] = useState(FULL_SNOW);
    const [knocks, setKnocks] = useState(0);
    const accumulating = snow < FULL_SNOW;

    useEffect(() => {
        if (!accumulating) return;

        const id = window.setInterval(() => {
            setSnow((current) => Math.min(FULL_SNOW, current + SNOW_STEP));
        }, SNOW_TICK_MS);

        return () => window.clearInterval(id);
    }, [accumulating]);

    const knockSnowOff = () => {
        setSnow(0);
        setKnocks((count) => count + 1);
    };

    return (
        <button
            type="button"
            onClick={knockSnowOff}
            title="Knock the snow off"
            aria-label="Christmas tree. Click to knock the snow off"
            className="cursor-pointer rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-hidden"
        >
            {/* Remounting on each knock restarts the shake animation. */}
            <span key={knocks} className={knocks > 0 ? 'xmas-tree-shake block' : 'block'}>
                <svg aria-hidden viewBox="0 0 40 56" className="h-[8.625rem] w-auto sm:h-[17.25rem]">
                    <defs>
                        {TIERS.map((tier, i) => (
                            <clipPath key={i} id={`xmas-tree-tier-${i}`}>
                                <polygon points={tier.points} />
                            </clipPath>
                        ))}
                    </defs>

                    <rect x={17.5} y={42} width={5} height={10} fill="#7c4a1e" />

                    {TIERS.map((tier, i) => (
                        <polygon key={i} points={tier.points} fill={tier.fill} />
                    ))}

                    {/* Snow-covered dirt the trunk stands in. */}
                    <ellipse cx={20} cy={50} rx={19} ry={3} fill="#5b3a1e" />
                    <path
                        d="M1 49.5Q4 46.4 8 47.6Q11 45.6 15 47.2Q18 45.4 22 47Q26 45.6 30 47.4Q34 46 37 47.8Q39.5 48.6 39 50Q20 52.2 1 50Z"
                        fill="#f8fafc"
                    />

                    {PRESENTS.map((gift) => {
                        const cx = gift.x + gift.w / 2;
                        return (
                            <g key={gift.x}>
                                <rect x={gift.x} y={gift.y} width={gift.w} height={gift.h} fill={gift.color} />
                                <rect x={cx - 0.5} y={gift.y} width={1} height={gift.h} fill={gift.ribbon} />
                                <rect x={gift.x} y={gift.y + gift.h / 2 - 0.5} width={gift.w} height={1} fill={gift.ribbon} />
                                <circle cx={cx - 0.9} cy={gift.y - 0.4} r={0.9} fill={gift.ribbon} />
                                <circle cx={cx + 0.9} cy={gift.y - 0.4} r={0.9} fill={gift.ribbon} />
                            </g>
                        );
                    })}

                    <g className="xmas-tree-snow" style={{ opacity: snow }}>
                        {TIERS.map((tier, i) => (
                            <g key={i} clipPath={`url(#xmas-tree-tier-${i})`}>
                                <path transform={`translate(0 ${tier.top})`} d={SNOW_BAND} fill="#f8fafc" />
                            </g>
                        ))}
                    </g>

                    {TREE_LIGHTS.map((light) => (
                        <circle
                            key={`${light.x}-${light.y}`}
                            cx={light.x}
                            cy={light.y}
                            r={1}
                            className="xmas-tree-light"
                            style={{ '--bulb': light.color } as CSSProperties}
                        />
                    ))}
                </svg>
            </span>
        </button>
    );
}
