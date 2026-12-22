/** Lines for the "Hello Grinch" toast shown to viewers who turned the theme off while it is on. */
export const GRINCH_QUOTES = [
    "4:00, wallow in self-pity; 4:30, stare into the abyss; 5:00, solve world hunger, tell no one; 5:30, jazzercize; 6:30, dinner with me—I can't cancel that again.",
    "If I can't find something nice to wear, I'm not going!",
    "Help me... I'm feeling!",
    "Am I just eating because I'm bored?",
    "It's because I'm green, isn't it?",
];

export function randomGrinchQuote(): string {
    return GRINCH_QUOTES[Math.floor(Math.random() * GRINCH_QUOTES.length)];
}

/**
 * Today in the viewer's local browser time. In development only, a date can be
 * faked by setting localStorage `christmas-preview-date` to `YYYY-MM-DD`.
 */
export function christmasToday(): Date {
    if (import.meta.env.DEV) {
        const preview = window.localStorage.getItem('christmas-preview-date');
        if (preview) return new Date(`${preview}T12:00:00`);
    }

    return new Date();
}
