import { usePage } from '@inertiajs/react';
import { XIcon } from 'lucide-react';
import { toast } from 'sonner';
import { type PropsWithChildren, type ReactNode, useEffect, useState } from 'react';

import { AppTopbar } from '@/components/app-topbar';
import { FallingSnow } from '@/components/christmas/falling-snow';
import { SantaSleigh } from '@/components/christmas/santa-sleigh';
import { ChristmasCandyCane } from '@/components/christmas/christmas-lights';
import { FlashToaster } from '@/components/flash-toaster';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { NavSidebar } from '@/components/nav-sidebar';
import { PageHeader, type PageHeaderProps } from '@/components/page-header';
import { TrackerHomeLink } from '@/components/tracker-logo';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Sheet, SheetClose, SheetContent, SheetTitle } from '@/components/ui/sheet';
import { useChristmasTheme } from '@/hooks/use-christmas-theme';
import { randomGrinchQuote } from '@/lib/christmas';
import { LAYOUT_MAX_WIDTH, type LayoutWidth } from '@/lib/layout';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

const WIDTH_CLASS: Record<LayoutWidth, string> = {
    default: cn('mx-auto w-full px-6 py-8', LAYOUT_MAX_WIDTH.default),
    wide: cn('mx-auto w-full px-6 py-8', LAYOUT_MAX_WIDTH.wide),
    full: '',
};

interface AppLayoutProps {
    header?: PageHeaderProps;
    width?: LayoutWidth;
}

let appearanceAppliedFor: number | null | undefined;
/** One "Hello Grinch" toast per page load, not per Inertia navigation. */
let grinchToastShown = false;

export default function AppLayout({ header, width = 'default', children }: PropsWithChildren<AppLayoutProps>) {
    const page = usePage<SharedProps>();
    const nav = page.props.nav;
    const currentUrl = page.url;
    const navSide = page.props.auth.user?.settings.mobileNavSide === 'right' ? 'right' : 'left';
    const reduceAnimations = page.props.auth.user?.settings.reduceAnimations ?? false;
    const theme = page.props.auth.user?.settings.theme === 'light' ? 'light' : 'tron';
    const accent = page.props.auth.user?.settings.accent ?? 'crimson';
    const userId = page.props.auth.user?.id ?? null;
    const [navOpen, setNavOpen] = useState(false);
    const christmas = useChristmasTheme();

    useEffect(() => {
        if (!christmas.grinch || grinchToastShown) return;
        grinchToastShown = true;
        toast('Hello Grinch', { description: randomGrinchQuote(), duration: 8000 });
    }, [christmas.grinch]);

    useEffect(() => {
        if (appearanceAppliedFor === userId) {
            return;
        }
        appearanceAppliedFor = userId;
        document.documentElement.dataset.reduceMotion = reduceAnimations ? 'true' : 'false';
        document.documentElement.dataset.theme = theme;
        document.documentElement.dataset.accent = accent;
    }, [userId, reduceAnimations, theme, accent]);

    const sidebar = <NavSidebar items={nav ?? []} currentUrl={currentUrl} />;

    return (
        <div className="min-h-screen bg-background text-foreground">
            <div className="lg:grid lg:grid-cols-[15rem_1fr]">
                <aside className="fixed inset-y-0 left-0 z-40 hidden w-60 border-r border-border bg-card/30 lg:block">
                    <div className="relative flex h-14 items-center border-b border-border px-5">
                        {christmas.active && <ChristmasCandyCane />}
                        <TrackerHomeLink markClassName="drop-shadow-[0_0_6px_var(--primary-glow)]" />
                    </div>
                    <ScrollArea className="h-[calc(100vh-3.5rem)]">{sidebar}</ScrollArea>
                </aside>

                <div className="lg:col-start-2">
                    <AppTopbar onOpenNav={() => setNavOpen(true)} navSide={navSide} />
                    <ImpersonationBanner />
                    {header && <PageHeader {...header} width={width} christmasWreath={christmas.active && header.christmasWreath} />}
                    <div className="tron-contours min-h-[calc(100vh-3.5rem)]">
                        <main className={WIDTH_CLASS[width]}>{children}</main>
                    </div>
                </div>
            </div>

            <Sheet open={navOpen} onOpenChange={setNavOpen}>
                <SheetContent side={navSide} showCloseButton={false} className="w-72 p-0">
                    <SheetTitle className={cn('relative flex shrink-0 items-center justify-between border-b border-border px-5', christmas.active ? 'h-[4.5rem] pb-5' : 'h-14')}>
                        {/* Closing the sheet first keeps Santa above the overlay, which sits over him otherwise. */}
                        {christmas.active && <ChristmasCandyCane onClick={() => setNavOpen(false)} />}
                        <TrackerHomeLink />
                        <SheetClose className="rounded-xs text-muted-foreground opacity-70 transition-opacity hover:opacity-100 focus:ring-2 focus:ring-ring focus:outline-hidden">
                            <XIcon className="size-4" />
                            <span className="sr-only">Close</span>
                        </SheetClose>
                    </SheetTitle>
                    <ScrollArea
                        className={christmas.active ? 'h-[calc(100vh-4.5rem)]' : 'h-[calc(100vh-3.5rem)]'}
                        onClick={(e) => {
                            if ((e.target as HTMLElement).closest('a')) setNavOpen(false);
                        }}
                    >
                        {sidebar}
                    </ScrollArea>
                </SheetContent>
            </Sheet>

            {christmas.active && <FallingSnow />}
            {christmas.active && <SantaSleigh />}
            <FlashToaster />
        </div>
    );
}

export function renderWithAppLayout(page: ReactNode, props?: AppLayoutProps) {
    return <AppLayout {...props}>{page}</AppLayout>;
}
