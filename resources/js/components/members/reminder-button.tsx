import { Bell, Check } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const ARM_WINDOW_MS = 3000;

type ReminderButtonProps = {
    date: string | null;
    title: string;
    done: boolean;
    onConfirm: () => Promise<void> | void;
};

export function ReminderButton({ date, title, done, onConfirm }: ReminderButtonProps) {
    const [armed, setArmed] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    function handleClick() {
        if (!armed) {
            setArmed(true);
            timer.current = setTimeout(() => setArmed(false), ARM_WINDOW_MS);
            return;
        }

        clearTimeout(timer.current);
        setArmed(false);
        void onConfirm();
    }

    return (
        <Button
            size="xs"
            variant={done ? 'outline' : 'default'}
            className={cn(armed && 'bg-warning text-background hover:bg-warning/90')}
            disabled={done}
            title={armed ? 'Click again to mark as reminded' : title}
            aria-label={armed ? 'Click again to confirm marking as reminded' : 'Mark as reminded'}
            onClick={handleClick}
        >
            {armed ? <Check /> : <Bell />}
            {!armed && date && <span className="numeric">{date}</span>}
        </Button>
    );
}
