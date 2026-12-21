import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

import { completeRows, DiscardPrompt, HandleFields, serverRowErrors, useDiscardGuard, useHandleRows } from '@/components/handles/handle-fields';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ApiError, postJson } from '@/lib/api';

export interface DetailsManagement {
    saveUrl: string;
    canEditHandles: boolean;
    handles: Array<{ id: number; handleId: number; value: string; primary: boolean }>;
    availableHandleTypes: Array<{
        value: number;
        label: string;
        hint: string | null;
        enabled: boolean;
        pattern: { source: string; flags: string } | null;
    }>;
}

export function HandleEditor({
    management,
    open,
    onOpenChange,
}: {
    management: DetailsManagement | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [saving, setSaving] = useState(false);
    const handles = useHandleRows([]);
    const { load } = handles;
    const guard = useDiscardGuard(handles.dirty, () => onOpenChange(false));

    useEffect(() => {
        if (open && management) {
            load(management.handles.map((h) => ({ id: h.id, handleId: h.handleId, value: h.value, primary: h.primary })));
        }
    }, [open, management, load]);

    if (!management || !management.canEditHandles) {
        return null;
    }

    const types = management.availableHandleTypes.map((type) => ({
        id: type.value,
        label: type.label,
        hint: type.hint,
        enabled: type.enabled,
        pattern: type.pattern,
    }));

    const save = async () => {
        if (!handles.validate(types)) {
            toast.error('Finish or remove the highlighted rows.');
            return;
        }
        setSaving(true);
        const kept = completeRows(handles.rows);
        try {
            const payload = {
                handles: kept.map(({ row, index }) => ({
                    id: row.id ?? undefined,
                    handle_id: row.handleId,
                    value: row.value.trim(),
                    primary: handles.primaries[index],
                })),
            };
            await postJson(management.saveUrl, payload);
            toast.success('Handles updated');
            onOpenChange(false);
            router.reload({ only: ['handles', 'detailsManagement'] });
        } catch (e) {
            const errors = e instanceof ApiError ? serverRowErrors(e, kept) : {};
            handles.setErrors(errors);
            toast.error(
                Object.keys(errors).length > 0
                    ? 'One or more handles are not in the expected format.'
                    : e instanceof Error
                      ? e.message
                      : 'Failed to save handles',
            );
        } finally {
            setSaving(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => (next ? onOpenChange(true) : guard.requestClose())}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Edit handles</DialogTitle>
                    <DialogDescription className="sr-only">Manage this member's in-game handles</DialogDescription>
                </DialogHeader>

                <HandleFields state={handles} types={types} />

                {guard.confirming ? (
                    <DiscardPrompt onKeep={guard.keepEditing} onDiscard={guard.discard} />
                ) : (
                    <DialogFooter>
                        <Button variant="outline" onClick={guard.discard}>
                            Cancel
                        </Button>
                        <Button onClick={save} disabled={saving || !handles.dirty}>
                            {saving ? 'Saving...' : 'Save'}
                        </Button>
                    </DialogFooter>
                )}
            </DialogContent>
        </Dialog>
    );
}
