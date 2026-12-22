import { useState, type CSSProperties } from 'react';

const FLAKE_COUNT = 40;

/** Gentle falling snow over the whole page. Renders nothing when the in-app "reduce animations" setting is on. */
export function FallingSnow() {
    const [flakes] = useState(() =>
        Array.from({ length: FLAKE_COUNT }, () => ({
            left: Math.random() * 100,
            size: 3 + Math.random() * 4,
            duration: 9 + Math.random() * 12,
            // Negative delays start each flake partway down, so the screen is not empty at first.
            delay: -Math.random() * 20,
        })),
    );

    if (document.documentElement.dataset.reduceMotion === 'true') return null;

    return (
        <div aria-hidden className="xmas-snowfall">
            {flakes.map((flake, i) => (
                <span
                    key={i}
                    className="xmas-flake"
                    style={
                        {
                            left: `${flake.left}%`,
                            '--size': `${flake.size}px`,
                            '--duration': `${flake.duration}s`,
                            '--delay': `${flake.delay}s`,
                        } as CSSProperties
                    }
                />
            ))}
        </div>
    );
}
