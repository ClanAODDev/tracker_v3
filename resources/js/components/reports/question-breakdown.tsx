import { useMemo, useState, type PropsWithChildren } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export interface ResponseEntry {
    label: string;
    value: string;
    values: string[];
    other: string | null;
}

export interface AnsweredApplication {
    id: number;
    outcome: string;
    responses: ResponseEntry[];
}

interface Answer {
    id: number;
    outcome: string;
    value: string;
    values: string[];
    other: string | null;
}

const MAX_CHOICES = 12;
const PREVIEW_SIZE = 6;
const STOP_WORDS = new Set(
    'a about after am an and any are as at be been but by can could do does for from game games had has have i if im in is it its just last like me more mostly my no not of on one or other our out play played playing really so some that the their them then there they this to up us was we were what when which who will with would yes you your'.split(
        ' ',
    ),
);

function choiceCounts(answers: Answer[]) {
    const counts = new Map<string, { label: string; count: number; recruited: number }>();

    for (const answer of answers) {
        for (const value of answer.values) {
            const key = value.trim().toLowerCase();
            const entry = counts.get(key) ?? { label: value.trim(), count: 0, recruited: 0 };
            entry.count += 1;
            entry.recruited += answer.outcome === 'recruited' ? 1 : 0;
            counts.set(key, entry);
        }
    }

    return [...counts.values()].sort((a, b) => b.count - a.count || a.label.localeCompare(b.label));
}

function commonWords(answers: Answer[]) {
    const counts = new Map<string, number>();

    for (const answer of answers) {
        const words = new Set(answer.value.toLowerCase().match(/[\p{L}\p{N}']{3,}/gu) ?? []);

        for (const word of words) {
            if (!STOP_WORDS.has(word.replaceAll("'", ''))) {
                counts.set(word, (counts.get(word) ?? 0) + 1);
            }
        }
    }

    return [...counts.entries()]
        .filter(([, count]) => count > 1)
        .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]))
        .slice(0, 12);
}

function ChoiceBreakdown({ answers, showRecruitRate }: { answers: Answer[]; showRecruitRate: boolean }) {
    const written = answers.filter((a) => a.other);

    return (
        <ul className="space-y-2">
            {choiceCounts(answers).map((choice) => {
                const share = Math.round((choice.count / answers.length) * 100);

                return (
                    <li key={choice.label} className="text-sm">
                        <div className="flex flex-wrap items-baseline gap-x-3">
                            <span className="min-w-0 flex-1 break-words">{choice.label}</span>
                            <span className="numeric text-muted-foreground">
                                {choice.count} · {share}%
                            </span>
                            {showRecruitRate && (
                                <span className="numeric w-28 text-right text-xs text-success">
                                    {Math.round((choice.recruited / choice.count) * 100)}% recruited
                                </span>
                            )}
                        </div>
                        <div className="mt-1 h-1.5 rounded-full bg-muted">
                            <div className="h-1.5 rounded-full bg-primary" style={{ width: `${share}%` }} />
                        </div>
                        {choice.label === 'Other' && written.length > 0 && (
                            <ul className="mt-1.5 max-h-40 overflow-y-auto border-l border-border pl-3 text-muted-foreground">
                                {written.map((answer) => (
                                    <li key={answer.id} className="break-words">
                                        {answer.other}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

function WrittenAnswers({ answers }: { answers: Answer[] }) {
    const [word, setWord] = useState('');
    const [expanded, setExpanded] = useState(false);
    const words = useMemo(() => commonWords(answers), [answers]);
    const matching = word ? answers.filter((a) => a.value.toLowerCase().includes(word)) : answers;

    return (
        <div className="space-y-3">
            {words.length > 0 && (
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className="text-xs text-muted-foreground">Common words</span>
                    {words.map(([text, count]) => (
                        <button
                            key={text}
                            type="button"
                            aria-pressed={word === text}
                            onClick={() => setWord(word === text ? '' : text)}
                            className={cn(
                                'rounded-full border px-2 py-0.5 text-xs transition-colors',
                                word === text ? 'border-primary bg-primary/15' : 'border-border hover:bg-accent',
                            )}
                        >
                            {text} <span className="numeric text-muted-foreground">{count}</span>
                        </button>
                    ))}
                </div>
            )}
            <ul className={cn('divide-y divide-border text-sm', expanded && 'max-h-96 overflow-y-auto')}>
                {(expanded ? matching : matching.slice(0, PREVIEW_SIZE)).map((answer) => (
                    <li key={answer.id} className="flex items-baseline gap-3 py-1.5">
                        <span className="min-w-0 flex-1 break-words">{answer.value}</span>
                        <span className="text-xs text-muted-foreground capitalize">{answer.outcome}</span>
                    </li>
                ))}
            </ul>
            {matching.length > PREVIEW_SIZE && (
                <Button type="button" size="sm" variant="ghost" onClick={() => setExpanded(!expanded)}>
                    {expanded ? 'Show fewer' : `Show all ${matching.length}`}
                </Button>
            )}
        </div>
    );
}

function QuestionCard({ title, count, className, children }: PropsWithChildren<{ title: string; count: number; className?: string }>) {
    return (
        <div className={cn('rounded-md border border-border bg-card p-4', className)}>
            <h3 className="text-sm font-medium">{title}</h3>
            <p className="mb-3 text-xs text-muted-foreground">{count} answers</p>
            {children}
        </div>
    );
}

export function QuestionBreakdown({ applications, showRecruitRate }: { applications: AnsweredApplication[]; showRecruitRate: boolean }) {
    const questions = useMemo(() => {
        const grouped = new Map<string, Answer[]>();

        for (const application of applications) {
            for (const response of application.responses) {
                if (response.values.length === 0) {
                    continue;
                }

                const answers = grouped.get(response.label) ?? [];
                answers.push({
                    id: application.id,
                    outcome: application.outcome,
                    value: response.value,
                    values: response.values,
                    other: response.other,
                });
                grouped.set(response.label, answers);
            }
        }

        return [...grouped.entries()].map(([label, answers]) => {
            const distinct = choiceCounts(answers).length;

            return { label, answers, isChoice: distinct <= MAX_CHOICES && distinct * 2 <= answers.length };
        });
    }, [applications]);

    if (questions.length === 0) {
        return <p className="rounded-md border border-border bg-card p-6 text-center text-sm text-muted-foreground">No answers match.</p>;
    }

    const choices = questions.filter((question) => question.isChoice);
    const written = questions.filter((question) => !question.isChoice);

    return (
        <div className="space-y-3">
            {choices.length > 0 && (
                <div className="grid gap-3 xl:grid-cols-2">
                    {choices.map((question) => (
                        <QuestionCard key={question.label} title={question.label} count={question.answers.length} className="xl:last:odd:col-span-2">
                            <ChoiceBreakdown answers={question.answers} showRecruitRate={showRecruitRate} />
                        </QuestionCard>
                    ))}
                </div>
            )}
            {written.map((question) => (
                <QuestionCard key={question.label} title={question.label} count={question.answers.length}>
                    <WrittenAnswers answers={question.answers} />
                </QuestionCard>
            ))}
        </div>
    );
}
