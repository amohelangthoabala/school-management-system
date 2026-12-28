import { useState } from 'react';
import Field from '@/components/field';
import NativeSelect from '@/components/native-select';
import PhoneInput from '@/components/phone-input';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { Option } from '@/types';

export type AdmissionFieldType =
    | 'text'
    | 'textarea'
    | 'date'
    | 'select'
    | 'yesno'
    | 'radio'
    | 'checks'
    | 'phone'
    | 'email';

/** One question on the admission form (see App\Support\AdmissionForm). */
export type AdmissionField = {
    key: string;
    label: string;
    type: AdmissionFieldType;
    required: boolean;
    options: string | null;
    /** Choices the school wrote itself, for its own select questions. */
    choices?: string[];
    wide: boolean;
    placeholder: string | null;
    /** Shown only when other answers match (any rule, or all with `all`). */
    when?: { all: boolean; rules: [string, string[]][] } | null;
    /** Words for the yes and no buttons, e.g. "No, just me". */
    answers?: Record<'yes' | 'no', string> | null;
    hint?: string | null;
    /** The label follows another answer. */
    labels?: { key: string; map: Record<string, string> } | null;
};

/** Whether a question shows, given the answers so far. */
export function shows(f: AdmissionField, values: Record<string, string>) {
    if (!f.when) {
        return true;
    }

    // Tick-box answers hold several values; any one of them counts.
    const matches = f.when.rules.map(([key, allowed]) =>
        (values[key] ?? '').split(',').some((v) => allowed.includes(v)),
    );

    return f.when.all ? matches.every(Boolean) : matches.some(Boolean);
}

/**
 * A set of questions where some appear only after another answer (a
 * "Yes" opens the details). Hidden questions aren't sent, so the server
 * clears them.
 */
export function AdmissionFields({
    fields,
    values,
    options,
    errors,
    folded = [],
    foldedTitle = 'Already answered',
}: {
    fields: AdmissionField[];
    values: Record<string, string>;
    options: Record<string, Option[]>;
    errors: Record<string, string | undefined>;
    /**
     * Questions answered earlier (on the start page): shown as a short
     * summary that opens to change them. They stay in the form, so they
     * are still sent.
     */
    folded?: string[];
    foldedTitle?: string;
}) {
    const [answers, setAnswers] = useState(values);
    const render = (f: AdmissionField) => (
        <AdmissionFieldInput
            key={f.key}
            field={
                f.labels
                    ? {
                          ...f,
                          label:
                              f.labels.map[answers[f.labels.key] ?? ''] ??
                              f.label,
                      }
                    : f
            }
            value={answers[f.key]}
            options={options}
            error={errors[f.key]}
            onAnswer={(value) => setAnswers((a) => ({ ...a, [f.key]: value }))}
        />
    );
    const showing = fields.filter((f) => shows(f, answers));
    const foldedFields = showing.filter((f) => folded.includes(f.key));
    const rest = showing.filter((f) => !folded.includes(f.key));

    return (
        <div
            className="contents"
            onChange={(e) => {
                const t = e.target as HTMLInputElement;

                // Tick boxes report through onAnswer instead.
                if (
                    t.name &&
                    t.type !== 'checkbox' &&
                    (t.type !== 'radio' || t.checked)
                ) {
                    setAnswers((a) => ({ ...a, [t.name]: t.value }));
                }
            }}
        >
            {foldedFields.length > 0 && (
                <details
                    open={foldedFields.some((f) => errors[f.key])}
                    className="group rounded-xl border border-border bg-muted/40 sm:col-span-2"
                >
                    <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3 text-sm">
                        <span className="min-w-0 flex-1">
                            <span className="block font-medium">
                                {foldedTitle}
                            </span>
                            <span className="block truncate text-muted-foreground">
                                {foldedFields
                                    .map((f) =>
                                        answerText(f, answers[f.key], options),
                                    )
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </span>
                        <span className="shrink-0 font-medium text-primary group-open:hidden">
                            Change
                        </span>
                        <span className="hidden shrink-0 font-medium text-primary group-open:inline">
                            Done
                        </span>
                    </summary>
                    <div className="grid gap-4 border-t border-border p-4 sm:grid-cols-2">
                        {foldedFields.map(render)}
                    </div>
                </details>
            )}
            {rest.map(render)}
        </div>
    );
}

/** An answer in words, for the folded summary. */
function answerText(
    f: AdmissionField,
    value: string | undefined,
    options: Record<string, Option[]>,
): string {
    if (!value) {
        return '';
    }

    const list = options[f.options ?? ''] ?? [];
    const label = (v: string) => list.find((o) => o.value === v)?.label ?? v;

    switch (f.type) {
        case 'yesno':
            return (
                f.answers?.[value as 'yes' | 'no'] ??
                (value === 'yes' ? 'Yes' : 'No')
            );
        case 'select':
        case 'radio':
            return label(value);
        case 'checks':
            return value.split(',').map(label).join(', ');
        case 'phone':
            return value.startsWith('+') ? value : `+266 ${value}`;
        default:
            return value;
    }
}

export type AdmissionStep = {
    key: string;
    title: string;
    description: string;
    fields: AdmissionField[];
};

export const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-card px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive';

/** Renders a question as the right kind of input, filled with its answer. */
export default function AdmissionFieldInput({
    field: f,
    value,
    options,
    error,
    onAnswer,
}: {
    field: AdmissionField;
    value?: string;
    options: Record<string, Option[]>;
    error?: string;
    /** Called when a tick-box answer changes. */
    onAnswer?: (value: string) => void;
}) {
    const id = `q-${f.key}`;
    const common = {
        id,
        name: f.key,
        required: f.required,
        defaultValue: value ?? '',
        'aria-invalid': error ? true : undefined,
    };

    let input;

    switch (f.type) {
        case 'textarea':
            input = (
                <textarea
                    {...common}
                    maxLength={1000}
                    placeholder={f.placeholder ?? undefined}
                    className={textareaClass}
                />
            );
            break;
        case 'select':
            input = (
                <NativeSelect
                    {...common}
                    placeholder="Choose…"
                    options={
                        f.choices?.length
                            ? f.choices.map((c) => ({ value: c, label: c }))
                            : (options[f.options ?? ''] ?? [])
                    }
                />
            );
            break;
        case 'yesno':
        case 'radio':
            input = (
                <div role="radiogroup" className="flex flex-wrap gap-2">
                    {(f.type === 'yesno'
                        ? (['no', 'yes'] as const).map((v) => ({
                              value: v,
                              label:
                                  f.answers?.[v] ??
                                  (v === 'yes' ? 'Yes' : 'No'),
                          }))
                        : (options[f.options ?? ''] ?? [])
                    ).map((choice) => (
                        <label
                            key={choice.value}
                            className="flex cursor-pointer items-center gap-2 rounded-md border border-input bg-card px-4 py-2 text-sm has-checked:border-primary has-checked:bg-accent"
                        >
                            <input
                                type="radio"
                                name={f.key}
                                value={choice.value}
                                required={f.required}
                                defaultChecked={value === choice.value}
                                className="accent-[var(--primary)]"
                            />
                            {choice.label}
                        </label>
                    ))}
                </div>
            );
            break;
        case 'phone':
            input = <PhoneInput {...common} />;
            break;
        case 'checks':
            input = (
                <Checks
                    field={f}
                    value={value ?? ''}
                    choices={options[f.options ?? ''] ?? []}
                    onAnswer={onAnswer}
                />
            );
            break;
        default:
            input = (
                <Input
                    {...common}
                    type={
                        f.type === 'email'
                            ? 'email'
                            : f.type === 'date'
                              ? 'date'
                              : 'text'
                    }
                    placeholder={f.placeholder ?? undefined}
                    maxLength={150}
                />
            );
    }

    return (
        <Field
            label={f.label}
            htmlFor={id}
            error={error}
            hint={f.hint ?? undefined}
            optional={!f.required}
            className={cn(f.wide && 'sm:col-span-2')}
        >
            {input}
        </Field>
    );
}

/**
 * Tick as many as apply. The ticked values are sent together, joined by
 * commas, in one hidden input.
 */
function Checks({
    field: f,
    value,
    choices,
    onAnswer,
}: {
    field: AdmissionField;
    value: string;
    choices: Option[];
    onAnswer?: (value: string) => void;
}) {
    const [ticked, setTicked] = useState(value.split(',').filter(Boolean));
    const joined = choices
        .map((c) => c.value)
        .filter((v) => ticked.includes(v))
        .join(',');

    return (
        <div role="group" className="flex flex-wrap gap-2">
            <input type="hidden" name={f.key} value={joined} />
            {choices.map((choice) => (
                <label
                    key={choice.value}
                    className="flex cursor-pointer items-center gap-2 rounded-md border border-input bg-card px-4 py-2 text-sm has-checked:border-primary has-checked:bg-accent"
                >
                    <input
                        type="checkbox"
                        value={choice.value}
                        checked={ticked.includes(choice.value)}
                        onChange={(e) => {
                            const next = e.target.checked
                                ? [...ticked, choice.value]
                                : ticked.filter((v) => v !== choice.value);
                            setTicked(next);
                            onAnswer?.(
                                choices
                                    .map((c) => c.value)
                                    .filter((v) => next.includes(v))
                                    .join(','),
                            );
                        }}
                        className="accent-[var(--primary)]"
                    />
                    {choice.label}
                </label>
            ))}
        </div>
    );
}
