import { Info, Plus, Trash2 } from 'lucide-react';
import { useCallback, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { SimpleSelect } from '@/components/ui/simple-select';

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

const blankRow = (): HandleRow => ({ id: null, handleId: null, value: '', primary: false });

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
        primaries[marked ?? indexes[indexes.length - 1]] = true;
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

    const add = () => {
        setRows((prev) => [...prev, blankRow()]);
        setErrors({});
    };

    const remove = (index: number) => {
        setRows((prev) => prev.filter((_, i) => i !== index));
        setErrors({});
    };

    return {
        rows,
        errors,
        primaries,
        dirty: snapshot(rows) !== snapshot(base) || Object.keys(incompleteErrors(rows)).length > 0,
        setErrors,
        load,
        discard,
        commit,
        validate,
        update,
        choosePrimary,
        add,
        remove,
    };
}

export type HandleRowsState = ReturnType<typeof useHandleRows>;

function TypeLabel({ type }: { type: HandleType }) {
    return (
        <>
            {type.label}
            {!type.enabled && (
                <span className="ml-1.5 rounded bg-muted px-1 py-px text-[10px] tracking-wide text-muted-foreground uppercase">disabled</span>
            )}
        </>
    );
}

export function HandleFields({ state, types }: { state: HandleRowsState; types: HandleType[] }) {
    const { rows, errors, primaries } = state;

    const sharedPlatforms = new Set<number>();
    const seen = new Set<number>();
    completeRows(rows).forEach(({ row }) => {
        if (seen.has(row.handleId!)) sharedPlatforms.add(row.handleId!);
        seen.add(row.handleId!);
    });

    const options = types.map((type) => ({ value: String(type.id), label: <TypeLabel type={type} /> }));

    return (
        <>
            {sharedPlatforms.size > 0 && (
                <p className="text-xs text-muted-foreground">When you have more than one handle for a platform, mark which one is primary.</p>
            )}
            <div className="max-h-[min(60vh,32rem)] space-y-3 overflow-y-auto pr-1">
                {rows.length === 0 && <p className="text-sm text-muted-foreground">No handles added.</p>}
                {rows.map((row, i) => {
                    const hint = types.find((type) => type.id === row.handleId)?.hint;
                    const showPrimary = isComplete(row) && sharedPlatforms.has(row.handleId!);

                    return (
                        <div key={i} className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <SimpleSelect
                                    value={row.handleId ? String(row.handleId) : ''}
                                    onChange={(value) => state.update(i, { handleId: Number(value) })}
                                    options={options}
                                    placeholder="Platform…"
                                    size="default"
                                    className="w-full sm:w-64 sm:shrink-0"
                                />
                                <Input
                                    value={row.value}
                                    onChange={(e) => state.update(i, { value: e.target.value })}
                                    placeholder="Username"
                                    className="h-9 min-w-0 flex-1"
                                    aria-invalid={!!errors[i]}
                                />
                                <div className="w-[4.75rem] shrink-0">
                                    {showPrimary && (
                                        <label className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                            <Checkbox
                                                checked={primaries[i]}
                                                onCheckedChange={(checked) => checked === true && state.choosePrimary(i)}
                                            />
                                            Primary
                                        </label>
                                    )}
                                </div>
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
                            {errors[i] ? (
                                <p className="text-xs text-destructive">{errors[i]}</p>
                            ) : (
                                hint && (
                                    <p className="flex items-start gap-1.5 text-xs text-muted-foreground">
                                        <Info className="mt-0.5 size-3 shrink-0" />
                                        {hint}
                                    </p>
                                )
                            )}
                        </div>
                    );
                })}
            </div>
            <Button size="sm" variant="outline" className="w-fit" onClick={state.add}>
                <Plus /> Add handle
            </Button>
        </>
    );
}
