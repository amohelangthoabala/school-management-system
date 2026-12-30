import { Search, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type PickerClass = {
    id: number;
    name: string;
    grade: string | null;
    learners: number;
};
export type PickerLearner = { id: number; name: string; classroom: string };

/**
 * Who pays a one-off charge: whole classes, and learners picked by name.
 * Sends classroom_ids[] and student_ids[].
 */
export default function WhoPicker({
    classes,
    learners,
    error,
    exclude = [],
}: {
    classes: PickerClass[];
    learners: PickerLearner[];
    error?: string;
    exclude?: number[];
}) {
    const [classIds, setClassIds] = useState<number[]>([]);
    const [studentIds, setStudentIds] = useState<number[]>([]);
    const [query, setQuery] = useState('');

    const matches = useMemo(() => {
        const q = query.trim().toLowerCase();

        if (q.length < 2) {
            return [];
        }

        return learners
            .filter(
                (l) =>
                    l.name.toLowerCase().includes(q) &&
                    !studentIds.includes(l.id) &&
                    !exclude.includes(l.id),
            )
            .slice(0, 6);
    }, [query, learners, studentIds, exclude]);

    const count =
        classes
            .filter((c) => classIds.includes(c.id))
            .reduce((n, c) => n + c.learners, 0) + studentIds.length;

    return (
        <div className="grid gap-3 sm:col-span-2">
            {classIds.map((id) => (
                <input
                    key={id}
                    type="hidden"
                    name="classroom_ids[]"
                    value={id}
                />
            ))}
            {studentIds.map((id) => (
                <input key={id} type="hidden" name="student_ids[]" value={id} />
            ))}

            <div className="grid gap-2">
                <p className="text-sm font-medium">Whole classes</p>
                <div className="flex flex-wrap gap-1.5">
                    {classes.map((c) => {
                        const on = classIds.includes(c.id);

                        return (
                            <button
                                key={c.id}
                                type="button"
                                aria-pressed={on}
                                onClick={() =>
                                    setClassIds(
                                        on
                                            ? classIds.filter((x) => x !== c.id)
                                            : [...classIds, c.id],
                                    )
                                }
                                className={cn(
                                    'rounded-full border px-3 py-1 text-sm transition',
                                    on
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border hover:bg-muted',
                                )}
                            >
                                {c.name}
                                <span className="ml-1 opacity-70">
                                    {c.learners}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="grid gap-2">
                <p className="text-sm font-medium">Or learners by name</p>
                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Type a learner’s name"
                        className="pl-9"
                        aria-label="Find a learner"
                    />
                </div>
                {matches.length > 0 && (
                    <ul className="grid gap-0.5 rounded-xl border border-border p-1">
                        {matches.map((l) => (
                            <li key={l.id}>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setStudentIds([...studentIds, l.id]);
                                        setQuery('');
                                    }}
                                    className="flex w-full justify-between rounded-lg px-3 py-1.5 text-left text-sm hover:bg-muted"
                                >
                                    <span>{l.name}</span>
                                    <span className="text-muted-foreground">
                                        {l.classroom}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                {studentIds.length > 0 && (
                    <div className="flex flex-wrap gap-1.5">
                        {studentIds.map((id) => {
                            const l = learners.find((x) => x.id === id);

                            return (
                                <span
                                    key={id}
                                    className="inline-flex items-center gap-1 rounded-full bg-muted py-1 pr-1 pl-3 text-sm"
                                >
                                    {l?.name}
                                    <button
                                        type="button"
                                        aria-label={`Remove ${l?.name}`}
                                        onClick={() =>
                                            setStudentIds(
                                                studentIds.filter(
                                                    (x) => x !== id,
                                                ),
                                            )
                                        }
                                        className="rounded-full p-0.5 hover:bg-background"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </span>
                            );
                        })}
                    </div>
                )}
            </div>

            <p className="text-sm text-muted-foreground">
                {count === 0
                    ? 'No one chosen yet.'
                    : `About ${count} ${count === 1 ? 'learner' : 'learners'}. Anyone who already has this bill is skipped.`}
            </p>
            <InputError message={error} />
        </div>
    );
}
