import { router } from '@inertiajs/react';
import { type CSSProperties, useEffect, useMemo, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { type OrgChartHandle, type OrgNode } from '@/lib/org-chart';
import { cn } from '@/lib/utils';

export interface EditorUnit {
    id: number;
    parentId: number | null;
    name: string;
    levelLabel: string;
    leaderTitle: string;
    leaderGuid: string | null;
    canReceive: boolean;
}

export interface EditorMember {
    guid: string;
    clanId: number;
    name: string;
    handle: string | null;
    rankName: string;
    rankColor: string;
    unitId: number | null;
    movable: boolean;
}

export interface StructureEditorData {
    version: string;
    saveUrl: string;
    full: boolean;
    maxMoves: number;
    units: EditorUnit[];
    members: EditorMember[];
}

interface Props {
    editor: StructureEditorData;
    baseTree: OrgNode;
    chart: OrgChartHandle | null;
    onDone: () => void;
}

type Target = { kind: 'unit'; unitId: number } | { kind: 'unassigned' } | { kind: 'blocked'; el: Element };

interface Drop {
    label: string;
    ok: boolean;
    drop?: () => void;
}

const isUnit = (node: OrgNode) => (node.type === 'platoon' || node.type === 'squad') && !node.roster;
const unitIdOf = (node: OrgNode) => Number(/-(\d+)$/.exec(node.id)?.[1]);

/** The member's unit in the draft (moves override the saved unit). */
function currentUnit(member: EditorMember, moved: Record<string, number | null>) {
    return member.guid in moved ? moved[member.guid] : member.unitId;
}

/**
 * The chart tree rebuilt from the draft: unit rosters and leaders follow the draft,
 * the unit shape stays the same, and unassigned members appear in a root roster.
 */
export function draftTree(
    base: OrgNode,
    members: EditorMember[],
    unitOf: (member: EditorMember) => number | null,
    leaderOf: (unitId: number) => EditorMember | undefined,
): OrgNode {
    const unitIds: number[] = [];
    const walk = (node: OrgNode) => {
        if (isUnit(node)) unitIds.push(unitIdOf(node));
        node.children?.forEach(walk);
    };
    walk(base);

    const leaderByUnit = new Map<number, EditorMember>();
    unitIds.forEach((id) => {
        const leader = leaderOf(id);
        if (leader) leaderByUnit.set(id, leader);
    });
    const leaderIds = new Set([...leaderByUnit.values()].map((m) => m.guid));

    const rosters = new Map<number, EditorMember[]>();
    const unassigned: EditorMember[] = [];
    for (const member of members) {
        if (leaderIds.has(member.guid)) continue;
        const unit = unitOf(member);
        if (unit === null) unassigned.push(member);
        else rosters.set(unit, [...(rosters.get(unit) ?? []), member]);
    }

    const asMember = (m: EditorMember): OrgNode => ({
        id: `member-${m.clanId}`,
        clanId: m.clanId,
        name: m.name,
        type: 'member',
        rankName: m.rankName,
        rankColor: m.rankColor,
        handle: m.handle,
    });

    const rebuild = (node: OrgNode): OrgNode => {
        if (isUnit(node)) {
            const id = unitIdOf(node);
            const own = rosters.get(id) ?? [];
            // A squad's members are its direct children (the chart draws its dashed box around them).
            // A platoon's own members sit in a roster box above its squads.
            const children: OrgNode[] = node.type === 'squad' ? own.map(asMember) : [];
            if (node.type === 'platoon') {
                if (own.length > 0) {
                    children.push({
                        id: `roster-${id}`,
                        name: 'Members',
                        type: 'squad',
                        roster: true,
                        leaderTitle: '',
                        children: own.map(asMember),
                    });
                }
                children.push(...(node.children ?? []).filter(isUnit).map(rebuild));
            }
            const leader = leaderByUnit.get(id);
            const leaderNode = leader && {
                clanId: leader.clanId,
                name: leader.name,
                rankName: leader.rankName,
                rankColor: leader.rankColor,
                handle: leader.handle,
            };
            return { ...node, leader: leaderNode || undefined, children: children.length > 0 ? children : undefined };
        }
        if (!node.children) return node;
        return { ...node, children: node.children.filter((child) => !child.roster).map(rebuild) };
    };

    const tree = rebuild(base);
    if (unassigned.length === 0) return tree;
    const roster: OrgNode = { id: 'roster', name: 'Members', type: 'squad', roster: true, leaderTitle: '', children: unassigned.map(asMember) };
    return { ...tree, children: [...(tree.children ?? []), roster] };
}

/** The drop target under a pointer, from the chart's and strip's data attributes. */
function targetAt(x: number, y: number): Target | null {
    for (const el of document.elementsFromPoint(x, y)) {
        const hit = el.closest('[data-drop-none],[data-drop-unit],[data-drop-unassigned]');
        if (!hit) continue;
        if (hit.hasAttribute('data-drop-none')) return { kind: 'blocked', el: hit };
        if (hit.hasAttribute('data-drop-unit')) return { kind: 'unit', unitId: Number(hit.getAttribute('data-drop-unit')) };
        return { kind: 'unassigned' };
    }
    return null;
}

/**
 * Green where the dragged member can land; red under the pointer when it can't.
 * Unit boxes are the chart's direct rects that aren't leader boxes (squad backdrops, roster boxes).
 */
function paintDropHints(target: Target | null, dropFor: (t: Target) => Drop | null) {
    clearDropHints();
    document.querySelectorAll('[data-drop-unit]:not([data-member-id])').forEach((group) => {
        const unitId = Number(group.getAttribute('data-drop-unit'));
        const ok = dropFor({ kind: 'unit', unitId })?.ok ?? false;
        const hovered = target?.kind === 'unit' && target.unitId === unitId;
        if (!ok && !hovered) return;
        const backdrop = group.querySelector(':scope > rect.edit-backdrop');
        const boxes = backdrop ? [backdrop] : [...group.querySelectorAll(':scope > rect:not([data-drop-none])')];
        boxes.forEach((el) => el.setAttribute('data-drop-state', ok ? 'ok' : 'no'));
    });
    const strip = document.querySelector('[data-drop-unassigned]');
    if (strip) {
        const ok = dropFor({ kind: 'unassigned' })?.ok ?? false;
        if (ok || target?.kind === 'unassigned') strip.setAttribute('data-drop-state', ok ? 'ok' : 'no');
    }
    if (target?.kind === 'blocked') target.el.setAttribute('data-drop-state', 'no');
}

function clearDropHints() {
    document.querySelectorAll('[data-drop-state]').forEach((el) => el.removeAttribute('data-drop-state'));
}

/** Follows a pointer drag with a small label, then runs the drop under the pointer on release. */
function trackDrag(start: PointerEvent, name: string, hover: (x: number, y: number) => Drop | null) {
    const { clientX: x0, clientY: y0 } = start;
    let ghost: HTMLDivElement | null = null;

    const onMove = (e: PointerEvent) => {
        if (!ghost) {
            if (Math.hypot(e.clientX - x0, e.clientY - y0) < 5) return;
            ghost = document.createElement('div');
            ghost.className = 'pointer-events-none fixed top-0 left-0 z-50 rounded-md border border-border bg-popover px-2 py-1 text-xs shadow-lg';
            document.body.append(ghost);
        }
        const drop = hover(e.clientX, e.clientY);
        ghost.textContent = drop ? `${name} → ${drop.label}` : name;
        ghost.classList.toggle('text-destructive', drop !== null && !drop.ok);
        ghost.style.transform = `translate(${e.clientX + 12}px, ${e.clientY + 12}px)`;
    };

    const stop = () => {
        window.removeEventListener('pointermove', onMove);
        window.removeEventListener('pointerup', onUp);
        window.removeEventListener('pointercancel', stop);
        ghost?.remove();
        clearDropHints();
    };

    const onUp = (e: PointerEvent) => {
        const drop = ghost ? hover(e.clientX, e.clientY) : null;
        stop();
        if (drop?.ok) drop.drop?.();
    };

    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    window.addEventListener('pointercancel', stop);
}

function MemberChip({ member, onPick }: { member: EditorMember; onPick: (event: PointerEvent) => boolean }) {
    return (
        <div
            onPointerDown={(e) => {
                if (e.button === 0 && onPick(e.nativeEvent)) e.preventDefault();
            }}
            className={cn(
                'flex items-center gap-2 rounded border border-border bg-background px-2 py-1 text-sm',
                member.movable ? 'cursor-grab hover:bg-accent' : 'opacity-70',
            )}
        >
            <span className="rank-ink shrink-0 text-xs" style={{ '--rank-color': member.rankColor } as CSSProperties}>
                {member.rankName}
            </span>
            <span className="truncate">{member.name}</span>
        </div>
    );
}

export function StructureEditor({ editor, baseTree, chart, onDone }: Props) {
    // Draft state only: nothing is saved until "Save changes".
    const [moved, setMoved] = useState<Record<string, number | null>>({});
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setMoved({});
        setError(null);
    }, [editor]);

    const membersByGuid = useMemo(() => new Map(editor.members.map((m) => [m.guid, m])), [editor.members]);
    const membersByClan = useMemo(() => new Map(editor.members.map((m) => [m.clanId, m])), [editor.members]);
    const unitsById = useMemo(() => new Map(editor.units.map((u) => [u.id, u])), [editor.units]);

    // Each unit's leader. Leaders are never moved, so this is the saved leader.
    const leaderOf = useMemo(() => {
        const map = new Map<number, string>();
        editor.units.forEach((u) => {
            if (u.leaderGuid !== null) map.set(u.id, u.leaderGuid);
        });
        return map;
    }, [editor.units]);
    const leaderIds = useMemo(() => new Set(leaderOf.values()), [leaderOf]);

    // Officers with a limited scope only open the units they can move members into, plus the units above them.
    const openUnitIds = useMemo(() => {
        if (editor.full) return undefined;
        const open = new Set<number>();
        editor.units.forEach((u) => {
            if (!u.canReceive) return;
            for (let id: number | null = u.id; id !== null && !open.has(id); id = unitsById.get(id)?.parentId ?? null) {
                open.add(id);
            }
        });
        return open;
    }, [editor, unitsById]);
    const unassigned = editor.members.filter((m) => currentUnit(m, moved) === null && !leaderIds.has(m.guid));

    const draft = useMemo(
        () =>
            draftTree(
                baseTree,
                editor.members,
                (m) => currentUnit(m, moved),
                (unitId) => {
                    const guid = leaderOf.get(unitId);
                    return guid === undefined ? undefined : membersByGuid.get(guid);
                },
            ),
        [baseTree, editor.members, moved, leaderOf, membersByGuid],
    );

    /** The one drop rule: what a dragged member may do on a given target. */
    function dropFor(member: EditorMember, target: Target): Drop | null {
        if (target.kind === 'blocked') return { label: 'Drop on a squad or the Members box', ok: false };
        const current = currentUnit(member, moved);
        const assign = (unitId: number | null) => setMoved((prev) => ({ ...prev, [member.guid]: unitId }));

        if (target.kind === 'unassigned') {
            // Full-scope users can unassign anyone; unit leaders can unassign members of their own units.
            const ok = member.movable && current !== null && (editor.full || !!unitsById.get(current)?.canReceive);
            return { label: ok ? 'Unassigned' : 'Not allowed', ok, drop: () => assign(null) };
        }

        const unit = unitsById.get(target.unitId);
        if (!unit) return null;
        const ok = unit.canReceive && member.movable && current !== unit.id;
        return { label: ok ? `Move to ${unit.name}` : `${unit.name}: not allowed`, ok, drop: () => assign(unit.id) };
    }

    function beginDrag(event: PointerEvent, clanId: number): boolean {
        const member = membersByClan.get(clanId);
        if (!member?.movable || leaderIds.has(member.guid)) return false;
        trackDrag(event, member.name, (x, y) => {
            const target = targetAt(x, y);
            paintDropHints(target, (t) => dropFor(member, t));
            return target ? dropFor(member, target) : null;
        });
        return true;
    }

    // The chart calls the latest beginDrag, so its listeners never hold stale state.
    const beginRef = useRef(beginDrag);
    useEffect(() => {
        beginRef.current = beginDrag;
    });

    useEffect(() => {
        if (!chart) return;
        chart.setEditing({ onPick: (event, clanId) => beginRef.current(event, clanId), openUnitIds });
        return () => {
            chart.setEditing(null);
            chart.setData(baseTree);
        };
    }, [chart, baseTree, openUnitIds]);

    useEffect(() => {
        chart?.setData(draft);
    }, [chart, draft]);

    const moves = Object.entries(moved).flatMap(([guid, unitId]) => {
        const member = membersByGuid.get(guid);
        if (!member || unitId === (member.unitId ?? null)) return [];
        return [{ guid: member.guid, unit_id: unitId }];
    });
    const pending = moves.length;
    const overLimit = pending > editor.maxMoves;

    function save() {
        setSaving(true);
        setError(null);
        router.post(
            editor.saveUrl,
            { version: editor.version, moves },
            {
                preserveScroll: true,
                onSuccess: onDone,
                onError: (errors) => setError(errors.structure ?? 'Could not save these changes.'),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <>
            <div className="border-b border-border bg-card/60">
                <div className="mx-auto flex w-full max-w-7xl flex-wrap items-center gap-2 px-6 py-3">
                    <p className="mr-auto text-sm text-muted-foreground">
                        {editor.full
                            ? "Drag members into a squad's dashed box or onto the Unassigned strip. Leaders can't be moved."
                            : 'Drag members between the units you lead, or onto the Unassigned strip to unassign them.'}{' '}
                        Nothing is saved until you click Save.
                    </p>
                    {error && <p className="text-sm text-destructive">{error}</p>}
                    {overLimit && <p className="text-sm text-destructive">Save at most {editor.maxMoves} moves at a time.</p>}
                    <span className="text-xs text-muted-foreground">
                        {pending} pending (max {editor.maxMoves})
                    </span>
                    <Button variant="outline" size="sm" onClick={onDone} disabled={saving}>
                        Cancel
                    </Button>
                    <Button size="sm" onClick={save} disabled={pending === 0 || overLimit || saving}>
                        {saving ? 'Saving…' : 'Save changes'}
                    </Button>
                </div>
            </div>

            <div className="mx-auto w-full max-w-7xl px-6 pt-4">
                <div
                    data-drop-unassigned=""
                    className="flex flex-wrap items-center gap-2 rounded-md border border-dashed border-border bg-card p-3"
                >
                    <span className="text-sm font-medium">Unassigned ({unassigned.length})</span>
                    {unassigned.map((m) => (
                        <MemberChip key={m.guid} member={m} onPick={(event) => beginDrag(event, m.clanId)} />
                    ))}
                    {unassigned.length === 0 && <span className="text-xs text-muted-foreground">Everyone is assigned.</span>}
                </div>
            </div>
        </>
    );
}
