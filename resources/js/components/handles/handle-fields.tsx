import { Check, Info, Plus, Trash2, X } from 'lucide-react';
import { useCallback, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export interface HandleType {
    id: number;
    label: string;
    hint: string | null;
    enabled: boolean;
}

export interface HandleRow {
    id: number | null;
    handleId: number | null;
    value: string;
    primary: boolean;
}

const blankRow = (handleId: number): HandleRow => ({ id: null, handleId, value: '', primary: false });

const isComplete = (row: HandleRow) => row.handleId !== null && row.value.trim() !== '';

export function completeRows(rows: HandleRow[]) {
    return rows.map((row, index) => ({ row, index })).filter(({ row }) => isComplete(row));
}

export function resolvePrimaries(rows: HandleRow[]): boolean[] {
    const primaries = rows.map(() => false);
    const groups = new Map<number, number[]>();

    completeRows(rows).forEach(({ row, index }) => {
        groups.set(row.handleId!, [...(groups.get(row.handleId!) ?? []), index]);
    });

    groups.forEach((indexes) => {
        const marked = indexes.find((index) => rows[index].primary);
        primaries[marked ?? indexes[0]] = true;
    });

    return primaries;
}

function incompleteErrors(rows: HandleRow[]): Record<number, string> {
    return Object.fromEntries(
        rows.flatMap((row, index) => {
            const hasValue = row.value.trim() !== '';
            if (row.handleId === null && hasValue) return [[index, 'Choose a platform for this handle.']];
            if (row.handleId !== null && !hasValue) return [[index, 'Enter a username, or remove this row.']];
            return [];
        }),
    );
}

function snapshot(rows: HandleRow[]) {
    const primaries = resolvePrimaries(rows);

    return JSON.stringify(
        completeRows(rows).map(({ row, index }) => ({ id: row.id, handleId: row.handleId, value: row.value.trim(), primary: primaries[index] })),
    );
}

export function useHandleRows(initial: HandleRow[]) {
    const [base, setBase] = useState(initial);
    const [rows, setRows] = useState(initial);
    const [errors, setErrors] = useState<Record<number, string>>({});
    const [lastAdded, setLastAdded] = useState<number | null>(null);

    const primaries = resolvePrimaries(rows);

    const load = useCallback((next: HandleRow[]) => {
        setBase(next);
        setRows(next);
        setErrors({});
    }, []);

    const discard = () => {
        setRows(base);
        setErrors({});
    };

    const commit = () => {
        const saved = completeRows(rows).map(({ row, index }) => ({ ...row, value: row.value.trim(), primary: primaries[index] }));
        setBase(saved);
        setRows(saved);
        setErrors({});
    };

    const validate = () => {
        const found = incompleteErrors(rows);
        setErrors(found);
        return Object.keys(found).length === 0;
    };

    const update = (index: number, patch: Partial<HandleRow>) => {
        setRows((prev) => prev.map((row, i) => (i === index ? { ...row, ...patch } : row)));
        setErrors(({ [index]: _cleared, ...rest }) => rest);
    };

    const choosePrimary = (index: number) => {
        setRows((prev) =>
            prev.map((row, i) => (row.handleId !== null && row.handleId === prev[index].handleId ? { ...row, primary: i === index } : row)),
        );
    };

    const addRow = (handleId: number) => {
        setLastAdded(rows.length);
        setRows((prev) => [...prev, blankRow(handleId)]);
    };

    const remove = (index: number) => {
        setRows((prev) => prev.filter((_, i) => i !== index));
        setErrors({});
        setLastAdded(null);
    };

    return {
        rows,
        errors,
        primaries,
        lastAdded,
        dirty: snapshot(rows) !== snapshot(base) || Object.keys(incompleteErrors(rows)).length > 0,
        setErrors,
        load,
        discard,
        commit,
        validate,
        update,
        choosePrimary,
        addRow,
        remove,
    };
}

export type HandleRowsState = ReturnType<typeof useHandleRows>;

function DisabledBadge() {
    return <span className="rounded bg-muted px-1 py-px text-[10px] tracking-wide text-muted-foreground uppercase">disabled</span>;
}

function PlatformPicker({
    types,
    used,
    onPick,
    onClose,
}: {
    types: HandleType[];
    used: Set<number>;
    onPick: (type: HandleType) => void;
    onClose: () => void;
}) {
    return (
        <div className="rounded-md border border-border">
            <div className="flex items-center justify-between border-b border-border px-3 py-1.5">
                <p className="text-sm font-medium">Choose a platform</p>
                <Button size="icon" variant="ghost" className="size-6" aria-label="Close platform list" onClick={onClose}>
                    <X className="size-4" />
                </Button>
            </div>
            <div className="max-h-56 overflow-y-auto p-1">
                {types.map((type) => (
                    <button
                        key={type.id}
                        type="button"
                        onClick={() => onPick(type)}
                        className="flex w-full flex-col items-start gap-0.5 rounded px-2 py-1.5 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                    >
                        <span className="flex w-full items-center gap-2 text-sm">
                            {type.label}
                            {!type.enabled && <DisabledBadge />}
                            {used.has(type.id) && <span className="ml-auto text-xs text-muted-foreground">added</span>}
                        </span>
                        {type.hint && <span className="text-xs text-muted-foreground">{type.hint}</span>}
                    </button>
                ))}
            </div>
        </div>
    );
}

export function HandleFields({ state, types }: { state: HandleRowsState; types: HandleType[] }) {
    const { rows, errors, primaries, lastAdded } = state;
    const [picking, setPicking] = useState(false);

    const groups = new Map<number, number[]>();
    rows.forEach((row, index) => {
        if (row.handleId !== null) groups.set(row.handleId, [...(groups.get(row.handleId) ?? []), index]);
    });

    const hasShared = [...groups.values()].some((indexes) => indexes.filter((index) => isComplete(rows[index])).length > 1);

    const pick = (type: HandleType) => {
        state.addRow(type.id);
        setPicking(false);
    };

    return (
        <>
            {hasShared && <p className="text-xs text-muted-foreground">With more than one handle for a platform, the top one is primary.</p>}
            <div className="max-h-[min(50vh,28rem)] space-y-3 overflow-y-auto pr-1">
                {groups.size === 0 && <p className="text-sm text-muted-foreground">No handles added.</p>}
                {[...groups.entries()].map(([handleId, indexes]) => {
                    const type = types.find((candidate) => candidate.id === handleId);
                    const completeCount = indexes.filter((index) => isComplete(rows[index])).length;
                    const ordered = [...indexes].sort((a, b) => Number(primaries[b]) - Number(primaries[a]));

                    return (
                        <section key={handleId} className="space-y-2 rounded-md border border-border/60 p-3">
                            <div className="space-y-0.5">
                                <h3 className="flex items-center gap-2 text-sm font-medium">
                                    {type?.label ?? 'Unknown platform'}
                                    {type && !type.enabled && <DisabledBadge />}
                                </h3>
                                {type?.hint && (
                                    <p className="flex items-start gap-1.5 text-xs text-muted-foreground">
                                        <Info className="mt-0.5 size-3 shrink-0" />
                                        {type.hint}
                                    </p>
                                )}
                            </div>
                            {ordered.map((i) => {
                                const row = rows[i];

                                return (
                                    <div key={i} className="space-y-1">
                                        <div className="flex items-center gap-2">
                                            <Input
                                                value={row.value}
                                                onChange={(e) => state.update(i, { value: e.target.value })}
                                                placeholder="Username"
                                                aria-label={`${type?.label ?? 'Platform'} username`}
                                                autoFocus={i === lastAdded}
                                                className="h-9 min-w-0 flex-1"
                                                aria-invalid={!!errors[i]}
                                            />
                                            {indexes.length > 1 && (
                                                <div className="flex w-28 shrink-0 justify-end">
                                                    {isComplete(row) &&
                                                        completeCount > 1 &&
                                                        (primaries[i] ? (
                                                            <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                                <Check className="size-3" /> Primary
                                                            </span>
                                                        ) : (
                                                            <Button size="xs" variant="ghost" onClick={() => state.choosePrimary(i)}>
                                                                Make primary
                                                            </Button>
                                                        ))}
                                                </div>
                                            )}
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="size-8 shrink-0 text-destructive"
                                                aria-label="Remove handle"
                                                onClick={() => state.remove(i)}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        {errors[i] && <p className="text-xs text-destructive">{errors[i]}</p>}
                                    </div>
                                );
                            })}
                            <Button size="xs" variant="ghost" className="w-fit" onClick={() => state.addRow(handleId)}>
                                <Plus /> Add another
                            </Button>
                        </section>
                    );
                })}
            </div>
            {picking ? (
                <PlatformPicker types={types} used={new Set(groups.keys())} onPick={pick} onClose={() => setPicking(false)} />
            ) : (
                <Button size="sm" variant="outline" className="w-fit" onClick={() => setPicking(true)}>
                    <Plus /> Add handle
                </Button>
            )}
        </>
    );
}
