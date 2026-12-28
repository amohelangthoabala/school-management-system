import { Head, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ExternalLink,
    Lock,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { textareaClass } from '@/components/admission-field';
import Field from '@/components/field';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/native-select';
import { Input } from '@/components/ui/input';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { form as formPage, index } from '@/routes/applications';
import { update } from '@/routes/applications/form';

type Choice = { ask: boolean; required: boolean };

type OwnType = 'text' | 'textarea' | 'yesno' | 'select' | 'date' | 'phone';

type OwnQuestion = {
    key: string | null;
    label: string;
    type: OwnType;
    choices: string[];
    required: boolean;
};

/** A question while it is being edited; choices are typed one per line. */
type Draft = Omit<OwnQuestion, 'choices'> & { id: number; choices: string };

const TYPE_LABELS: Record<OwnType, string> = {
    text: 'Short answer',
    textarea: 'Longer answer',
    yesno: 'Yes or no',
    select: 'Choose from a list',
    date: 'Date',
    phone: 'Phone number',
};

let nextId = 1;

const toDraft = (q: OwnQuestion): Draft => ({
    ...q,
    id: nextId++,
    choices: q.choices.join('\n'),
});

type Props = {
    sections: {
        key: string;
        title: string;
        description: string;
        optional: boolean;
        fields: { key: string; label: string; locked: boolean }[];
    }[];
    settings: {
        fields: Record<string, Choice>;
        sections: Record<string, boolean>;
        intro: string | null;
        declaration: string;
        own: {
            title: string;
            description: string | null;
            questions: OwnQuestion[];
        };
        documents: string[];
    };
    defaultDeclaration: string;
    defaultOwnTitle: string;
    ownTypes: OwnType[];
    maxOwnQuestions: number;
    applyUrl: string;
};

const SECTION_SWITCH: Record<string, string> = {
    second_parent:
        'Ask whether another parent or guardian is applying too. If they are, they answer the same questions you choose for the first parent and get their own sign-in.',
    emergency: 'Ask for up to two emergency contacts. The first is required.',
};

export default function AdmissionFormSettings({
    sections,
    settings,
    defaultDeclaration,
    defaultOwnTitle,
    ownTypes,
    maxOwnQuestions,
    applyUrl,
}: Props) {
    const [fields, setFields] = useState(settings.fields);
    const [switches, setSwitches] = useState(settings.sections);
    const [intro, setIntro] = useState(settings.intro ?? '');
    const [declaration, setDeclaration] = useState(
        settings.declaration === defaultDeclaration ? '' : settings.declaration,
    );
    const [ownTitle, setOwnTitle] = useState(
        settings.own.title === defaultOwnTitle ? '' : settings.own.title,
    );
    const [ownDescription, setOwnDescription] = useState(
        settings.own.description ?? '',
    );
    const [questions, setQuestions] = useState<Draft[]>(() =>
        settings.own.questions.map(toDraft),
    );
    const [documents, setDocuments] = useState(settings.documents.join('\n'));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const editQuestion = (id: number, change: Partial<Draft>) =>
        setQuestions((all) =>
            all.map((q) => (q.id === id ? { ...q, ...change } : q)),
        );

    const moveQuestion = (index: number, by: -1 | 1) =>
        setQuestions((all) => {
            const next = [...all];
            [next[index], next[index + by]] = [next[index + by], next[index]];

            return next;
        });

    const lines = (text: string) =>
        text
            .split('\n')
            .map((l) => l.trim())
            .filter(Boolean);

    const setChoice = (key: string, change: Partial<Choice>) =>
        setFields((all) => {
            const next = { ...all[key], ...change };

            return {
                ...all,
                [key]: { ...next, required: next.ask && next.required },
            };
        });

    const save = () =>
        router.put(
            update.url(),
            {
                fields,
                sections: switches,
                intro,
                declaration,
                own: {
                    title: ownTitle,
                    description: ownDescription,
                    questions: questions.map((q) => ({
                        key: q.key,
                        label: q.label,
                        type: q.type,
                        required: q.required,
                        choices: q.type === 'select' ? lines(q.choices) : [],
                    })),
                },
                documents: lines(documents),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: (page) => {
                    setErrors({});
                    // New questions now have their permanent keys.
                    const saved = (page.props as unknown as Props).settings;
                    setQuestions(saved.own.questions.map(toDraft));
                },
                onError: (e) => setErrors(e),
            },
        );

    return (
        <>
            <Head title="Application form" />
            <PageBody>
                <PageHeader
                    title="Application form"
                    description="Every school starts from the same form. Choose which questions you ask and which parents must answer. Parents can save and finish later, so a longer form is fine."
                    actions={
                        <Button variant="outline" asChild>
                            <a href={applyUrl} target="_blank" rel="noreferrer">
                                See it as a parent <ExternalLink />
                            </a>
                        </Button>
                    }
                />

                <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                    <Field
                        label="Welcome note at the top of the form"
                        htmlFor="intro"
                        optional
                        hint="E.g. which grades have places, closing dates, or fees for applying."
                    >
                        <textarea
                            id="intro"
                            value={intro}
                            maxLength={1000}
                            onChange={(e) => setIntro(e.target.value)}
                            className={textareaClass}
                        />
                    </Field>
                </section>

                {sections.map((section) => (
                    <section
                        key={section.key}
                        className="overflow-hidden rounded-2xl border border-border bg-card"
                    >
                        <div className="border-b border-border px-5 py-4">
                            <h2 className="font-display text-lg font-semibold">
                                {section.title}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {section.description}
                            </p>
                        </div>

                        {section.optional ? (
                            <label className="flex items-start gap-3 px-5 py-4 text-sm">
                                <input
                                    type="checkbox"
                                    checked={switches[section.key] ?? true}
                                    onChange={(e) =>
                                        setSwitches((s) => ({
                                            ...s,
                                            [section.key]: e.target.checked,
                                        }))
                                    }
                                    className="mt-0.5 size-4 accent-[var(--primary)]"
                                />
                                {SECTION_SWITCH[section.key]}
                            </label>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-left text-xs text-muted-foreground">
                                        <th className="px-5 py-2 font-medium">
                                            Question
                                        </th>
                                        <th className="w-20 px-2 py-2 text-center font-medium">
                                            Ask
                                        </th>
                                        <th className="w-24 px-5 py-2 text-center font-medium">
                                            Required
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {section.fields.map((f) => {
                                        const choice = fields[f.key];

                                        return (
                                            <tr
                                                key={f.key}
                                                className={cn(
                                                    'border-t border-border',
                                                    !choice.ask &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                <td className="px-5 py-2.5">
                                                    {f.label}
                                                    {f.locked && (
                                                        <span className="ml-2 inline-flex items-center gap-1 text-xs text-muted-foreground">
                                                            <Lock className="size-3" />
                                                            Always asked
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2.5 text-center">
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Ask: ${f.label}`}
                                                        checked={choice.ask}
                                                        disabled={f.locked}
                                                        onChange={(e) =>
                                                            setChoice(f.key, {
                                                                ask: e.target
                                                                    .checked,
                                                            })
                                                        }
                                                        className="size-4 accent-[var(--primary)]"
                                                    />
                                                </td>
                                                <td className="px-5 py-2.5 text-center">
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Required: ${f.label}`}
                                                        checked={
                                                            choice.required
                                                        }
                                                        disabled={
                                                            f.locked ||
                                                            !choice.ask
                                                        }
                                                        onChange={(e) =>
                                                            setChoice(f.key, {
                                                                required:
                                                                    e.target
                                                                        .checked,
                                                            })
                                                        }
                                                        className="size-4 accent-[var(--primary)]"
                                                    />
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        )}
                    </section>
                ))}

                <section className="overflow-hidden rounded-2xl border border-border bg-card">
                    <div className="border-b border-border px-5 py-4">
                        <h2 className="font-display text-lg font-semibold">
                            Your own questions
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Questions only your school asks, such as school
                            transport or uniform sizes. Parents answer them as
                            one step, before the emergency contacts.
                        </p>
                    </div>

                    <div className="grid gap-4 px-5 py-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Name of the step"
                                htmlFor="own-title"
                                optional
                                error={errors['own.title']}
                            >
                                <Input
                                    id="own-title"
                                    value={ownTitle}
                                    maxLength={80}
                                    placeholder={defaultOwnTitle}
                                    onChange={(e) =>
                                        setOwnTitle(e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Short note under the name"
                                htmlFor="own-description"
                                optional
                                error={errors['own.description']}
                            >
                                <Input
                                    id="own-description"
                                    value={ownDescription}
                                    maxLength={300}
                                    placeholder="E.g. Only if your child will use the school bus."
                                    onChange={(e) =>
                                        setOwnDescription(e.target.value)
                                    }
                                />
                            </Field>
                        </div>

                        {questions.length === 0 && (
                            <p className="rounded-xl bg-muted/60 px-4 py-3 text-sm text-muted-foreground">
                                No questions of your own yet. The step only
                                shows once you add one.
                            </p>
                        )}

                        <ol className="grid gap-3">
                            {questions.map((q, i) => (
                                <li
                                    key={q.id}
                                    className="grid gap-3 rounded-xl border border-border p-4"
                                >
                                    <div className="grid gap-3 sm:grid-cols-[1fr_13rem]">
                                        <Field
                                            label={`Question ${i + 1}`}
                                            htmlFor={`own-${q.id}-label`}
                                            error={
                                                errors[
                                                    `own.questions.${i}.label`
                                                ]
                                            }
                                        >
                                            <Input
                                                id={`own-${q.id}-label`}
                                                value={q.label}
                                                maxLength={200}
                                                placeholder="E.g. Will your child use the school transport?"
                                                onChange={(e) =>
                                                    editQuestion(q.id, {
                                                        label: e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Kind of answer"
                                            htmlFor={`own-${q.id}-type`}
                                        >
                                            <NativeSelect
                                                id={`own-${q.id}-type`}
                                                value={q.type}
                                                options={ownTypes.map((t) => ({
                                                    value: t,
                                                    label: TYPE_LABELS[t],
                                                }))}
                                                onChange={(e) =>
                                                    editQuestion(q.id, {
                                                        type: e.target
                                                            .value as OwnType,
                                                    })
                                                }
                                            />
                                        </Field>
                                    </div>

                                    {q.type === 'select' && (
                                        <Field
                                            label="Choices"
                                            htmlFor={`own-${q.id}-choices`}
                                            hint="One per line."
                                            error={
                                                errors[
                                                    `own.questions.${i}.choices`
                                                ]
                                            }
                                        >
                                            <textarea
                                                id={`own-${q.id}-choices`}
                                                value={q.choices}
                                                placeholder={
                                                    'Morning and afternoon\nMorning only\nAfternoon only'
                                                }
                                                onChange={(e) =>
                                                    editQuestion(q.id, {
                                                        choices: e.target.value,
                                                    })
                                                }
                                                className={textareaClass}
                                            />
                                        </Field>
                                    )}

                                    <div className="flex flex-wrap items-center gap-2">
                                        <label className="mr-auto flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={q.required}
                                                onChange={(e) =>
                                                    editQuestion(q.id, {
                                                        required:
                                                            e.target.checked,
                                                    })
                                                }
                                                className="size-4 accent-[var(--primary)]"
                                            />
                                            Parents must answer
                                        </label>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Move up"
                                            disabled={i === 0}
                                            onClick={() => moveQuestion(i, -1)}
                                        >
                                            <ArrowUp />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Move down"
                                            disabled={
                                                i === questions.length - 1
                                            }
                                            onClick={() => moveQuestion(i, 1)}
                                        >
                                            <ArrowDown />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive"
                                            onClick={() =>
                                                setQuestions((all) =>
                                                    all.filter(
                                                        (x) => x.id !== q.id,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 /> Remove
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ol>

                        <InputError message={errors['own.questions']} />

                        {questions.length < maxOwnQuestions && (
                            <Button
                                variant="outline"
                                className="justify-self-start"
                                onClick={() =>
                                    setQuestions((all) => [
                                        ...all,
                                        toDraft({
                                            key: null,
                                            label: '',
                                            type: 'text',
                                            choices: [],
                                            required: false,
                                        }),
                                    ])
                                }
                            >
                                <Plus /> Add a question
                            </Button>
                        )}
                        {questions.some((q) => q.key) && (
                            <p className="text-xs text-muted-foreground">
                                Applications already sent keep the questions as
                                they were, so changing or removing one here
                                never loses a parent’s answer.
                            </p>
                        )}
                    </div>
                </section>

                <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                    <Field
                        label="Documents parents bring"
                        htmlFor="documents"
                        optional
                        hint="One per line. Parents see this list when they apply. On each application you tick off what has arrived, and can ask for the rest on WhatsApp."
                        error={errors.documents}
                    >
                        <textarea
                            id="documents"
                            value={documents}
                            onChange={(e) => setDocuments(e.target.value)}
                            className={cn(textareaClass, 'min-h-32')}
                        />
                    </Field>
                </section>
                <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                    <Field
                        label="Declaration parents agree to before sending"
                        htmlFor="declaration"
                        optional
                        hint="Leave empty to use the wording shown. Parents tick to agree and type their name as a signature."
                    >
                        <textarea
                            id="declaration"
                            value={declaration}
                            maxLength={2000}
                            placeholder={defaultDeclaration}
                            onChange={(e) => setDeclaration(e.target.value)}
                            className={cn(textareaClass, 'min-h-28')}
                        />
                    </Field>
                </section>

                <div className="sticky bottom-4 flex items-center justify-end gap-3">
                    {Object.keys(errors).length > 0 && (
                        <p className="rounded-md bg-card px-3 py-1.5 text-sm text-destructive shadow-sm">
                            Some answers need fixing above.
                        </p>
                    )}
                    <Button size="lg" onClick={save} disabled={saving}>
                        {saving && <Spinner />}
                        Save the form
                    </Button>
                </div>
            </PageBody>
        </>
    );
}

AdmissionFormSettings.layout = {
    breadcrumbs: [
        { title: 'Applications', href: index() },
        { title: 'Application form', href: formPage() },
    ],
};
