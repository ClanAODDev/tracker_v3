import { useAuth, useShared } from '@/hooks/use-shared';
import { christmasToday } from '@/lib/christmas';

/**
 * Christmas theme state for the logged-in viewer.
 *
 * The admin switch overrides the date. When it is on:
 * - `active`: the viewer has not opted out this year.
 * - `grinch`: the viewer opted out this year.
 *
 * The opt-out stores the year it was made in, so it stops applying on the next year.
 */
export function useChristmasTheme(): { active: boolean; grinch: boolean } {
    const { user } = useAuth();
    const { christmasThemeEnabled } = useShared();

    if (!christmasThemeEnabled || !user) {
        return { active: false, grinch: false };
    }

    const optedOut = user.settings.christmasThemeOffYear === christmasToday().getFullYear();

    return { active: !optedOut, grinch: optedOut };
}
