import { ArrowLeftRight, Check, Info, Plus, Trash2, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { ApiError } from '@/lib/api';

export interface HandleType {
    id: number;
    label: string;
    hint: string | null;
    enabled: boolean;
    pattern: { source: string; flags: string } | null;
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

export function formatError(row: HandleRow, type: HandleType | undefined): string | null {
    if (!type?.pattern || !isComplete(row)) return null;

    try {
        return new RegExp(type.pattern.source, type.pattern.flags).test(row.value.trim())
            ? null
            : (type.hint ?? `The ${type.label} handle format is invalid.`);
    } catch {
        return null;
    }
}

export function serverRowErrors(error: ApiError, kept: Array<{ index: number }>): Record<number, string> {
    const errors = (error.data.errors ?? {}) as Record<string, string[]>;

    return Object.fromEntries(
        Object.entries(errors).flatMap(([key, messages]) => {
            const match = key.match(/^handles\.(\d+)\.value$/);
            const rowIndex = match ? kept[Number(match[1])]?.index : undefined;
            return rowIndex !== undefined && messages[0] ? [[rowIndex, messages[0]]] : [];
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

    const validate = (types: HandleType[]) => {
        const found = incompleteErrors(rows);
        rows.forEach((row, index) => {
            const problem = found[index]
                ? null
                : formatError(
                      row,
                      types.find((type) => type.id === row.handleId),
                  );
            if (problem) found[index] = problem;
        });
        setErrors(found);
        return Object.keys(found).length === 0;
    };

    const checkFormat = (index: number, types: HandleType[]) => {
        const problem = formatError(
            rows[index],
            types.find((type) => type.id === rows[index].handleId),
        );
        setErrors(({ [index]: _cleared, ...rest }) => (problem ? { ...rest, [index]: problem } : rest));
    };

    const changePlatform = (from: number, to: number) => {
        setRows((prev) => prev.map((row) => (row.handleId === from ? { ...row, handleId: to } : row)));
        setErrors({});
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
        checkFormat,
        changePlatform,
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

export function useDiscardGuard(dirty: boolean, discardAndClose: () => void) {
    const [confirming, setConfirming] = useState(false);

    return {
        confirming,
        requestClose: () => (dirty ? setConfirming(true) : discardAndClose()),
        keepEditing: () => setConfirming(false),
        discard: () => {
            setConfirming(false);
            discardAndClose();
        },
    };
}

export function DiscardPrompt({ onKeep, onDiscard }: { onKeep: () => void; onDiscard: () => void }) {
    return (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border bg-muted/40 px-3 py-2">
            <p className="text-sm">Discard your unsaved changes?</p>
            <div className="flex gap-2">
                <Button size="sm" variant="outline" onClick={onKeep}>
                    Keep editing
                </Button>
                <Button size="sm" variant="destructive" onClick={onDiscard}>
                    Discard
                </Button>
            </div>
        </div>
    );
}

function PlatformPicker({
    title,
    types,
    used,
    blockUsed,
    onPick,
    onClose,
}: {
    title: string;
    types: HandleType[];
    used: Set<number>;
    blockUsed: boolean;
    onPick: (type: HandleType) => void;
    onClose: () => void;
}) {
    const list = useRef<HTMLDivElement>(null);

    useEffect(() => {
        list.current?.querySelector<HTMLButtonElement>('button:not(:disabled)')?.focus();
    }, []);

    const move = (event: React.KeyboardEvent, step: number) => {
        const items = [...(list.current?.querySelectorAll<HTMLButtonElement>('button:not(:disabled)') ?? [])];
        const next = items[items.indexOf(document.activeElement as HTMLButtonElement) + step];
        if (next) {
            event.preventDefault();
            next.focus();
        }
    };

    return (
        <div className="rounded-md border border-border">
            <div className="flex items-center justify-between border-b border-border px-3 py-1.5">
                <p className="text-sm font-medium">{title}</p>
                <Button size="icon" variant="ghost" className="size-6" aria-label="Close platform list" onClick={onClose}>
                    <X className="size-4" />
                </Button>
            </div>
            <div
                ref={list}
                role="list"
                className="max-h-[min(50vh,26rem)] overflow-y-auto p-1"
                onKeyDown={(event) => {
                    if (event.key === 'ArrowDown') move(event, 1);
                    if (event.key === 'ArrowUp') move(event, -1);
                }}
            >
                {types.map((type) => {
                    const blocked = blockUsed && used.has(type.id);

                    return (
                        <button
                            key={type.id}
                            type="button"
                            role="listitem"
                            disabled={blocked}
                            onClick={() => onPick(type)}
                            className="flex w-full flex-col items-start gap-0.5 rounded px-2 py-1.5 text-left hover:bg-accent focus-visible:bg-accent focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                        >
                            <span className="flex w-full items-center gap-2 text-sm">
                                {type.label}
                                {!type.enabled && <DisabledBadge />}
                                {used.has(type.id) && (
                                    <span className="ml-auto text-xs text-muted-foreground">{blocked ? 'already added' : 'added'}</span>
                                )}
                            </span>
                            {type.hint && <span className="text-xs text-muted-foreground">{type.hint}</span>}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

type PickerMode = { kind: 'add' } | { kind: 'change'; from: number };

export function HandleFields({ state, types }: { state: HandleRowsState; types: HandleType[] }) {
    const { rows, errors, primaries, lastAdded } = state;
    const [picker, setPicker] = useState<PickerMode | null>(null);

    const groups = new Map<number, number[]>();
    rows.forEach((row, index) => {
        if (row.handleId !== null) groups.set(row.handleId, [...(groups.get(row.handleId) ?? []), index]);
    });

    const hasShared = [...groups.values()].some((indexes) => indexes.filter((index) => isComplete(rows[index])).length > 1);

    const firstError = Object.keys(errors)
        .map(Number)
        .sort((a, b) => a - b)[0];

    useEffect(() => {
        if (firstError !== undefined) document.getElementById(`handle-error-${firstError}`)?.scrollIntoView({ block: 'nearest' });
    }, [firstError, errors]);

    const pick = (type: HandleType) => {
        if (picker?.kind === 'change') state.changePlatform(picker.from, type.id);
        else state.addRow(type.id);
        setPicker(null);
    };

    if (picker) {
        return (
            <PlatformPicker
                title={picker.kind === 'change' ? 'Change platform' : 'Choose a platform'}
                types={types}
                used={new Set(groups.keys())}
                blockUsed={picker.kind === 'change'}
                onPick={pick}
                onClose={() => setPicker(null)}
            />
        );
    }

    return (
        <>
            {hasShared && <p className="text-xs text-muted-foreground">With more than one handle for a platform, the top one is primary.</p>}
            <div className="max-h-[min(50vh,28rem)] space-y-3 overflow-y-auto pr-1">
                {groups.size === 0 && <p className="text-sm text-muted-foreground">No handles added.</p>}
                {[...groups.entries()].map(([handleId, indexes]) => {
                    const type = types.find((candidate) => candidate.id === handleId);
                    const label = type?.label ?? 'Unknown platform';
                    const completeCount = indexes.filter((index) => isComplete(rows[index])).length;
                    const ordered = [...indexes].sort((a, b) => Number(primaries[b]) - Number(primaries[a]));
                    const hintId = `handle-hint-${handleId}`;

                    return (
                        <section
                            key={handleId}
                            aria-labelledby={`handle-group-${handleId}`}
                            className="space-y-2 rounded-md border border-border/60 p-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="space-y-0.5">
                                    <h3 id={`handle-group-${handleId}`} className="flex items-center gap-2 text-sm font-medium">
                                        {label}
                                        {type && !type.enabled && <DisabledBadge />}
                                    </h3>
                                    {type?.hint && (
                                        <p id={hintId} className="flex items-start gap-1.5 text-xs text-muted-foreground">
                                            <Info className="mt-0.5 size-3 shrink-0" />
                                            {type.hint}
                                        </p>
                                    )}
                                </div>
                                <div className="flex shrink-0 gap-0.5">
                                    <Button
                                        size="icon-xs"
                                        variant="ghost"
                                        aria-label={`Add another ${label} handle`}
                                        title="Add another"
                                        onClick={() => state.addRow(handleId)}
                                    >
                                        <Plus className="size-4" />
                                    </Button>
                                    <Button
                                        size="icon-xs"
                                        variant="ghost"
                                        aria-label={`Change platform for ${label}`}
                                        title="Change platform"
                                        onClick={() => setPicker({ kind: 'change', from: handleId })}
                                    >
                                        <ArrowLeftRight className="size-4" />
                                    </Button>
                                </div>
                            </div>
                            {ordered.map((i) => {
                                const row = rows[i];

                                return (
                                    <div key={i} className="space-y-1">
                                        <div className="flex items-center gap-2">
                                            <Input
                                                value={row.value}
                                                onChange={(e) => state.update(i, { value: e.target.value })}
                                                onBlur={() => state.checkFormat(i, types)}
                                                placeholder="Username"
                                                aria-label={`${label} username`}
                                                aria-describedby={errors[i] ? `handle-error-${i}` : type?.hint ? hintId : undefined}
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
                                                aria-label={`Remove ${label} handle`}
                                                onClick={() => state.remove(i)}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        {errors[i] && (
                                            <p id={`handle-error-${i}`} role="alert" className="text-xs text-destructive">
                                                {errors[i]}
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </section>
                    );
                })}
            </div>
            <Button size="sm" variant="outline" className="w-fit" onClick={() => setPicker({ kind: 'add' })}>
                <Plus /> Add handle
            </Button>
        </>
    );
}
