import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

import { completeRows, HandleFields, useHandleRows } from '@/components/handles/handle-fields';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ApiError, postJson } from '@/lib/api';

export interface DetailsManagement {
    saveUrl: string;
    canEditHandles: boolean;
    handles: Array<{ id: number; handleId: number; value: string; primary: boolean }>;
    availableHandleTypes: Array<{ value: number; label: string; hint: string | null; enabled: boolean }>;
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

    useEffect(() => {
        if (open && management) {
            load(management.handles.map((h) => ({ id: h.id, handleId: h.handleId, value: h.value, primary: h.primary })));
        }
    }, [open, management, load]);

    if (!management || !management.canEditHandles) {
        return null;
    }

    const types = management.availableHandleTypes.map((type) => ({ id: type.value, label: type.label, hint: type.hint, enabled: type.enabled }));

    const save = async () => {
        if (!handles.validate()) {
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
            const errors = e instanceof ApiError ? rowErrorsFrom(e, kept) : {};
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
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Edit handles</DialogTitle>
                    <DialogDescription className="sr-only">Manage this member's in-game handles</DialogDescription>
                </DialogHeader>

                <HandleFields state={handles} types={types} />

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)}>
                        Cancel
                    </Button>
                    <Button onClick={save} disabled={saving || !handles.dirty}>
                        {saving ? 'Saving...' : 'Save'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function rowErrorsFrom(error: ApiError, kept: Array<{ index: number }>): Record<number, string> {
    const errors = (error.data.errors ?? {}) as Record<string, string[]>;

    return Object.fromEntries(
        Object.entries(errors).flatMap(([key, messages]) => {
            const match = key.match(/^handles\.(\d+)\.value$/);
            const rowIndex = match ? kept[Number(match[1])]?.index : undefined;
            return rowIndex !== undefined && messages[0] ? [[rowIndex, messages[0]]] : [];
        }),
    );
}
