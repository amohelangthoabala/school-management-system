import { useState } from 'react';
import Field from '@/components/field';
import NativeSelect from '@/components/native-select';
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
}: {
    fields: AdmissionField[];
    values: Record<string, string>;
    options: Record<string, Option[]>;
    errors: Record<string, string | undefined>;
}) {
    const [answers, setAnswers] = useState(values);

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
            {fields
                .filter((f) => shows(f, answers))
                .map((f) => (
                    <AdmissionFieldInput
                        key={f.key}
                        field={
                            f.labels
                                ? {
                                      ...f,
                                      label:
                                          f.labels.map[
                                              answers[f.labels.key] ?? ''
                                          ] ?? f.label,
                                  }
                                : f
                        }
                        value={answers[f.key]}
                        options={options}
                        error={errors[f.key]}
                        onAnswer={(value) =>
                            setAnswers((a) => ({ ...a, [f.key]: value }))
                        }
                    />
                ))}
        </div>
    );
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
                        f.type === 'phone'
                            ? 'tel'
                            : f.type === 'email'
                              ? 'email'
                              : f.type === 'date'
                                ? 'date'
                                : 'text'
                    }
                    inputMode={f.type === 'phone' ? 'tel' : undefined}
                    placeholder={
                        f.placeholder ??
                        (f.type === 'phone' ? '5812 3456' : undefined)
                    }
                    maxLength={f.type === 'phone' ? 20 : 150}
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
