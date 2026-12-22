import { useEffect, useState, type CSSProperties } from 'react';

// Gap between flights, measured from one flight's end to the next's start. The longest
// possible start-to-start gap is MAX_GAP_MS plus the longest flight, which stays under 5 minutes.
const MIN_GAP_MS = 45_000;
const MAX_GAP_MS = 240_000;
const MIN_FLIGHT_MS = 8_000;
const MAX_FLIGHT_MS = 12_000;
// Testing: a candy cane click flies Santa across in this time.
const CLICK_FLIGHT_MS = 1_000;

type Flight = { id: number; top: number; leftToRight: boolean; duration: number };

/** Window event that sends Santa across the screen now, e.g. when the sidebar candy cane is clicked. */
export const SANTA_FLY_EVENT = 'xmas:santa-fly';

const randomBetween = (min: number, max: number) => min + Math.random() * (max - min);

/** Santa in his sleigh, pulled by three reindeer, flying across the screen at random times. Renders nothing when the in-app "reduce animations" setting is on. */
export function SantaSleigh() {
    const [flight, setFlight] = useState<Flight | null>(null);

    useEffect(() => {
        let count = 0;
        let flying = false;
        let startTimer = 0;
        let endTimer = 0;

        const scheduleNext = () => {
            startTimer = window.setTimeout(launch, randomBetween(MIN_GAP_MS, MAX_GAP_MS));
        };

        const launch = (flightMs = randomBetween(MIN_FLIGHT_MS, MAX_FLIGHT_MS) * 1000) => {
            // A flight is already crossing the screen; the schedule resumes when it ends.
            if (flying) return;
            window.clearTimeout(startTimer);
            // Skip flights while the in-app setting is on, but keep the schedule going.
            if (document.documentElement.dataset.reduceMotion === 'true') return scheduleNext();

            flying = true;
            const duration = flightMs;
            setFlight({ id: ++count, top: randomBetween(5, 40), leftToRight: Math.random() < 0.5, duration });
            endTimer = window.setTimeout(() => {
                flying = false;
                setFlight(null);
                scheduleNext();
            }, duration);
        };

        // The sidebar candy cane requests a flight on demand. A click cuts short any flight already crossing the screen.
        const flyNow = () => {
            window.clearTimeout(endTimer);
            flying = false;
            launch(CLICK_FLIGHT_MS);
        };
        window.addEventListener(SANTA_FLY_EVENT, flyNow);
        scheduleNext();

        return () => {
            window.removeEventListener(SANTA_FLY_EVENT, flyNow);
            window.clearTimeout(startTimer);
            window.clearTimeout(endTimer);
        };
    }, []);

    if (!flight || document.documentElement.dataset.reduceMotion === 'true') return null;

    const { top, leftToRight, duration } = flight;
    const style = {
        top: `${top}vh`,
        '--fly': `${duration / 1000}s`,
        '--x0': leftToRight ? '-14rem' : 'calc(100vw + 14rem)',
        '--x1': leftToRight ? 'calc(100vw + 14rem)' : '-14rem',
    } as CSSProperties;

    return (
        <div aria-hidden key={flight.id} className="xmas-santa" style={style}>
            {/* The sprite faces right; flip it when flying left. */}
            <div style={{ transform: leftToRight ? undefined : 'scaleX(-1)' }}>
                <svg viewBox="0 0 310 100" className="xmas-santa-bob" role="presentation">
                    {/* Reins from Santa's hand to each reindeer's head. */}
                    <g stroke="#451a03" strokeWidth="0.8" fill="none">
                        <path d="M172 46 L241 40" />
                        <path d="M172 46 L269 26" />
                        <path d="M172 46 L297 12" />
                    </g>

                    {/* Sleigh */}
                    <path d="M108 52 H196 Q200 52 198 60 Q194 72 180 72 H120 Q108 72 108 60 Z" fill="#b91c1c" />
                    <path d="M108 52 H196" stroke="#facc15" strokeWidth="2" />
                    <path d="M96 80 Q150 90 204 80 Q208 79 206 74" stroke="#facc15" strokeWidth="3" fill="none" strokeLinecap="round" />

                    {/* Santa */}
                    <rect x="134" y="36" width="22" height="18" rx="6" fill="#dc2626" />
                    <path d="M150 42 L172 46" stroke="#dc2626" strokeWidth="5" strokeLinecap="round" />
                    <circle cx="146" cy="30" r="7" fill="#fcd9b6" />
                    <ellipse cx="147" cy="37" rx="6" ry="5" fill="#fff" />
                    <path d="M139 26 Q146 4 160 24 Z" fill="#dc2626" />
                    <rect x="137" y="23" width="20" height="4" rx="2" fill="#fff" />

                    {/* Reindeer, lead first, each with a head, antlers, and legs. */}
                    <Reindeer x={222} y={50} />
                    <Reindeer x={250} y={36} />
                    <Reindeer x={278} y={22} rudolph />
                </svg>
            </div>
        </div>
    );
}

function Reindeer({ x, y, rudolph = false }: { x: number; y: number; rudolph?: boolean }) {
    return (
        <g transform={`translate(${x} ${y})`}>
            <g fill="none" stroke="#78350f" strokeWidth="2" strokeLinecap="round">
                <path d="M6 3 L9 11 M3 4 L5 11 M-6 3 L-9 11 M-3 4 L-5 11" />
            </g>
            <ellipse cx="0" cy="0" rx="10" ry="5" fill="#92400e" />
            <path d="M7 -2 L12 -9" stroke="#92400e" strokeWidth="4" strokeLinecap="round" />
            <ellipse cx="14" cy="-10" rx="4.5" ry="3.2" fill="#92400e" />
            <path d="M12 -13 Q9 -17 6 -18 M13 -13 Q15 -18 19 -19" stroke="#78350f" strokeWidth="1.2" fill="none" strokeLinecap="round" />
            <circle cx="15.5" cy="-11" r="0.7" fill="#111" />
            <circle cx="-10" cy="-2" r="1.5" fill="#fef3c7" />
            {rudolph && <circle cx="19" cy="-10" r="1.6" fill="#ef4444" />}
        </g>
    );
}
