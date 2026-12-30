import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { textareaClass } from '@/components/admission-field';
import Field from '@/components/field';
import InputError from '@/components/input-error';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';
import { index, setup } from '@/routes/fees';
import { save } from '@/routes/fees/setup';

type Charged = 'term' | 'year' | 'joining';
type Amount = number | string;

type Fee = {
    id: number | null;
    name: string;
    charged: Charged;
    is_optional: boolean;
    varies_by_term: boolean;
    takers?: number | null;
    amounts: Record<number, Amount>;
    term_amounts: Record<number, Record<number, Amount>>;
};

type Props = {
    year: string | null;
    grades: { id: number; name: string }[];
    terms: { id: number; name: string }[];
    fees: Fee[];
    settings: {
        mpesa: string | null;
        ecocash: string | null;
        bank: string | null;
        due_days: number;
        plan: 'none' | 'deposit' | 'monthly';
        deposit_type: 'percent' | 'amount';
        deposit: number;
        deposit_days: number;
    };
};

const num = (v: Amount | undefined) => Number(v) || 0;

/**
 * The school's fees: what each grade pays, and when (every term or once a
 * year), with the term and year totals, and how parents pay.
 */
export default function FeeSetup({
    year,
    grades,
    terms,
    fees,
    settings,
}: Props) {
    const blank = (name = ''): Fee => ({
        id: null,
        name,
        charged: 'term',
        is_optional: false,
        varies_by_term: false,
        amounts: Object.fromEntries(grades.map((g) => [g.id, ''])),
        term_amounts: Object.fromEntries(
            grades.map((g) => [
                g.id,
                Object.fromEntries(terms.map((t) => [t.id, ''])),
            ]),
        ),
    });

    const form = useForm({
        fees: fees.length > 0 ? fees : [blank('Tuition')],
        settings: {
            mpesa: settings.mpesa ?? '',
            ecocash: settings.ecocash ?? '',
            bank: settings.bank ?? '',
            due_days: settings.due_days,
            plan: settings.plan,
            deposit_type: settings.deposit_type,
            deposit: settings.deposit,
            deposit_days: settings.deposit_days,
        },
    });
    const errors = form.errors as Record<string, string | undefined>;
    const setSetting = (
        key: keyof typeof form.data.settings,
        value: string | number,
    ) => form.setData('settings', { ...form.data.settings, [key]: value });

    const setFee = (i: number, change: Partial<Fee>) =>
        form.setData(
            'fees',
            form.data.fees.map((f, n) => (n === i ? { ...f, ...change } : f)),
        );

    // What one grade pays in a term, and in the year, for the fees everyone pays.
    const termTotal = (gradeId: number, termIndex: number) =>
        form.data.fees
            .filter((f) => !f.is_optional && f.charged !== 'joining')
            .reduce((sum, f) => {
                if (f.charged === 'year') {
                    return (
                        sum + (termIndex === 0 ? num(f.amounts[gradeId]) : 0)
                    );
                }

                return (
                    sum +
                    (f.varies_by_term
                        ? num(f.term_amounts[gradeId]?.[terms[termIndex]?.id])
                        : num(f.amounts[gradeId]))
                );
            }, 0);
    const yearTotal = (gradeId: number) =>
        terms.length > 0
            ? terms.reduce((sum, _, i) => sum + termTotal(gradeId, i), 0)
            : termTotal(gradeId, 0);
    // What a new learner pays once, on joining.
    const joiningTotal = (gradeId: number) =>
        form.data.fees
            .filter((f) => f.charged === 'joining')
            .reduce((sum, f) => sum + num(f.amounts[gradeId]), 0);
    const hasJoiningFees = form.data.fees.some((f) => f.charged === 'joining');
    const hasYearFees = form.data.fees.some(
        (f) => f.charged === 'year' && !f.is_optional,
    );

    return (
        <>
            <Head title="Fee amounts" />
            <PageBody>
                <PageHeader
                    title="Fee amounts"
                    description={`What each grade pays${year ? ` in ${year}` : ''}, and when. ${terms.length > 0 ? `The year has ${terms.length} ${terms.length === 1 ? 'term' : 'terms'}: ${terms.map((t) => t.name).join(', ')}.` : ''}`}
                />

                {grades.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-border bg-card p-6 text-sm text-muted-foreground">
                        Add this year’s grades and classes first; then set what
                        each grade pays.
                    </p>
                ) : (
                    <form
                        className="grid max-w-5xl gap-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.submit(save());
                        }}
                    >
                        {terms.length === 0 && (
                            <p className="rounded-2xl bg-sun-soft/60 p-4 text-sm">
                                This year has no terms yet. Add them under
                                School year &amp; terms so Leseli knows how
                                often to bill (four terms for quarterly fees,
                                two for semesters).
                            </p>
                        )}

                        {form.data.fees.map((fee, i) => (
                            <FeeCard
                                key={i}
                                fee={fee}
                                index={i}
                                grades={grades}
                                terms={terms}
                                errors={errors}
                                onChange={(change) => setFee(i, change)}
                                onRemove={() => {
                                    if (
                                        fee.id &&
                                        !window.confirm(
                                            `Stop charging “${fee.name}”? Bills already sent keep it.`,
                                        )
                                    ) {
                                        return;
                                    }

                                    form.setData(
                                        'fees',
                                        form.data.fees.filter(
                                            (_, n) => n !== i,
                                        ),
                                    );
                                }}
                            />
                        ))}

                        <Button
                            type="button"
                            variant="outline"
                            className="justify-self-start"
                            onClick={() =>
                                form.setData('fees', [
                                    ...form.data.fees,
                                    blank(),
                                ])
                            }
                        >
                            <Plus /> Add a fee
                        </Button>

                        {/* What a learner pays, before extras and discounts */}
                        <section className="grid gap-3 overflow-x-auto rounded-2xl border border-border bg-card p-5">
                            <div>
                                <h2 className="font-display text-lg font-semibold">
                                    What each grade pays
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    The fees every learner pays, before extras
                                    (like transport) and discounts.
                                    {hasYearFees && terms.length > 0
                                        ? ` Once-a-year fees are on the ${terms[0].name} bill.`
                                        : ''}
                                </p>
                            </div>
                            <table className="w-full min-w-max text-sm">
                                <thead>
                                    <tr className="text-left text-muted-foreground">
                                        <th className="py-1 pr-4 font-medium">
                                            Grade
                                        </th>
                                        {(terms.length > 0
                                            ? terms
                                            : [{ id: 0, name: 'Per term' }]
                                        ).map((t) => (
                                            <th
                                                key={t.id}
                                                className="py-1 pr-4 text-right font-medium"
                                            >
                                                {t.name}
                                            </th>
                                        ))}
                                        {terms.length > 0 && (
                                            <th className="py-1 text-right font-semibold text-foreground">
                                                The year
                                            </th>
                                        )}
                                        {hasJoiningFees && (
                                            <th className="py-1 pl-4 text-right font-medium">
                                                New learners, once
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {grades.map((g) => (
                                        <tr
                                            key={g.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-1.5 pr-4">
                                                {g.name}
                                            </td>
                                            {(terms.length > 0
                                                ? terms
                                                : [{ id: 0, name: '' }]
                                            ).map((t, n) => (
                                                <td
                                                    key={t.id}
                                                    className="py-1.5 pr-4 text-right tabular-nums"
                                                >
                                                    {money(termTotal(g.id, n))}
                                                </td>
                                            ))}
                                            {terms.length > 0 && (
                                                <td className="py-1.5 text-right font-semibold tabular-nums">
                                                    {money(yearTotal(g.id))}
                                                </td>
                                            )}
                                            {hasJoiningFees && (
                                                <td className="py-1.5 pl-4 text-right text-muted-foreground tabular-nums">
                                                    {money(joiningTotal(g.id))}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>

                        <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                            <div>
                                <h2 className="font-display text-lg font-semibold">
                                    Paying in parts
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Parents can always pay any amount towards a
                                    bill. This sets what you expect by when: it
                                    shows on their bill, and reminders go only
                                    for what is due.
                                </p>
                            </div>
                            <div
                                className="grid gap-2 sm:grid-cols-3"
                                role="radiogroup"
                            >
                                {(
                                    [
                                        [
                                            'none',
                                            'All by the pay-by date',
                                            'One date for the whole bill',
                                        ],
                                        [
                                            'deposit',
                                            'A deposit, then the rest',
                                            'e.g. half within a week',
                                        ],
                                        [
                                            'monthly',
                                            'A part each month',
                                            'Equal parts up to the pay-by date',
                                        ],
                                    ] as const
                                ).map(([value, label, hint]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        role="radio"
                                        aria-checked={
                                            form.data.settings.plan === value
                                        }
                                        onClick={() =>
                                            setSetting('plan', value)
                                        }
                                        className={cn(
                                            'rounded-xl border px-3 py-2 text-left transition',
                                            form.data.settings.plan === value
                                                ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted',
                                        )}
                                    >
                                        <span className="block text-sm font-medium">
                                            {label}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {hint}
                                        </span>
                                    </button>
                                ))}
                            </div>
                            {form.data.settings.plan === 'deposit' && (
                                <div className="flex flex-wrap items-end gap-3">
                                    <Field
                                        label="Deposit"
                                        htmlFor="deposit"
                                        error={errors['settings.deposit']}
                                        className="w-32"
                                    >
                                        <Input
                                            id="deposit"
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            value={form.data.settings.deposit}
                                            onChange={(e) =>
                                                setSetting(
                                                    'deposit',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <div
                                        className="flex rounded-lg border border-border p-0.5"
                                        role="radiogroup"
                                        aria-label="Deposit as"
                                    >
                                        {(
                                            [
                                                ['percent', '% of the bill'],
                                                ['amount', 'Maloti'],
                                            ] as const
                                        ).map(([value, label]) => (
                                            <button
                                                key={value}
                                                type="button"
                                                role="radio"
                                                aria-checked={
                                                    form.data.settings
                                                        .deposit_type === value
                                                }
                                                onClick={() =>
                                                    setSetting(
                                                        'deposit_type',
                                                        value,
                                                    )
                                                }
                                                className={cn(
                                                    'rounded-md px-3 py-1.5 text-sm',
                                                    form.data.settings
                                                        .deposit_type === value
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {label}
                                            </button>
                                        ))}
                                    </div>
                                    <Field
                                        label="Within (days of the bill)"
                                        htmlFor="deposit_days"
                                        error={errors['settings.deposit_days']}
                                        className="w-44"
                                    >
                                        <Input
                                            id="deposit_days"
                                            type="number"
                                            min={0}
                                            max={90}
                                            value={
                                                form.data.settings.deposit_days
                                            }
                                            onChange={(e) =>
                                                setSetting(
                                                    'deposit_days',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <p className="w-full text-sm text-muted-foreground">
                                        On an M2,000 bill:{' '}
                                        {money(
                                            form.data.settings.deposit_type ===
                                                'amount'
                                                ? Math.min(
                                                      num(
                                                          form.data.settings
                                                              .deposit,
                                                      ),
                                                      2000,
                                                  )
                                                : (2000 *
                                                      Math.min(
                                                          num(
                                                              form.data.settings
                                                                  .deposit,
                                                          ),
                                                          100,
                                                      )) /
                                                      100,
                                        )}{' '}
                                        within {form.data.settings.deposit_days}{' '}
                                        days, the rest by the pay-by date.
                                    </p>
                                </div>
                            )}
                            {form.data.settings.plan === 'monthly' && (
                                <p className="text-sm text-muted-foreground">
                                    A bill sent on 15 January, to pay by 10
                                    April, is paid in three parts: 10 February,
                                    10 March and 10 April.
                                </p>
                            )}
                        </section>

                        <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                            <div>
                                <h2 className="font-display text-lg font-semibold">
                                    How parents pay
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Parents see this with their bill. They can
                                    pay in parts; after paying, they send a
                                    photo of the slip or message and you confirm
                                    it.
                                </p>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="M-Pesa number"
                                    htmlFor="mpesa"
                                    optional
                                    error={errors['settings.mpesa']}
                                >
                                    <Input
                                        id="mpesa"
                                        value={form.data.settings.mpesa}
                                        onChange={(e) =>
                                            setSetting('mpesa', e.target.value)
                                        }
                                        placeholder="e.g. 5812 3456 (Calvary School)"
                                    />
                                </Field>
                                <Field
                                    label="EcoCash number"
                                    htmlFor="ecocash"
                                    optional
                                    error={errors['settings.ecocash']}
                                >
                                    <Input
                                        id="ecocash"
                                        value={form.data.settings.ecocash}
                                        onChange={(e) =>
                                            setSetting(
                                                'ecocash',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="e.g. 6212 3456"
                                    />
                                </Field>
                            </div>
                            <Field
                                label="Bank account"
                                htmlFor="bank"
                                optional
                                error={errors['settings.bank']}
                                hint="Bank, account name and number, branch. Ask parents to use the learner’s name as the reference."
                            >
                                <textarea
                                    id="bank"
                                    rows={3}
                                    className={textareaClass}
                                    value={form.data.settings.bank}
                                    onChange={(e) =>
                                        setSetting('bank', e.target.value)
                                    }
                                    placeholder={
                                        'Standard Lesotho Bank\nCalvary School, 0123456789\nMaseru branch'
                                    }
                                />
                            </Field>
                            <Field
                                label="Days to pay after a bill"
                                htmlFor="due_days"
                                error={errors['settings.due_days']}
                                className="w-48"
                            >
                                <Input
                                    id="due_days"
                                    type="number"
                                    min={0}
                                    max={120}
                                    value={form.data.settings.due_days}
                                    onChange={(e) =>
                                        setSetting(
                                            'due_days',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </Field>
                        </section>

                        <InputError message={errors.fees} />
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <Button variant="ghost" asChild>
                                <Link href={index()}>Cancel</Link>
                            </Button>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                Save the fees
                            </Button>
                        </div>
                    </form>
                )}
            </PageBody>
        </>
    );
}

function FeeCard({
    fee,
    index: i,
    grades,
    terms,
    errors,
    onChange,
    onRemove,
}: {
    fee: Fee;
    index: number;
    grades: Props['grades'];
    terms: Props['terms'];
    errors: Record<string, string | undefined>;
    onChange: (change: Partial<Fee>) => void;
    onRemove: () => void;
}) {
    const perTerm =
        fee.charged === 'term' && fee.varies_by_term && terms.length > 0;
    const sameForAll = (value: string) =>
        onChange({
            amounts: Object.fromEntries(grades.map((g) => [g.id, value])),
        });
    const sameForTerm = (termId: number, value: string) =>
        onChange({
            term_amounts: Object.fromEntries(
                grades.map((g) => [
                    g.id,
                    { ...fee.term_amounts[g.id], [termId]: value },
                ]),
            ),
        });
    const setTermAmount = (gradeId: number, termId: number, value: string) =>
        onChange({
            term_amounts: {
                ...fee.term_amounts,
                [gradeId]: { ...fee.term_amounts[gradeId], [termId]: value },
            },
        });

    return (
        <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
            <div className="flex items-end gap-3">
                <Field
                    label="Fee"
                    htmlFor={`fee-${i}`}
                    error={errors[`fees.${i}.name`]}
                    className="flex-1"
                >
                    <Input
                        id={`fee-${i}`}
                        value={fee.name}
                        onChange={(e) => onChange({ name: e.target.value })}
                        placeholder="e.g. Tuition, Books, Transport"
                        required
                    />
                </Field>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Remove ${fee.name || 'this fee'}`}
                    onClick={onRemove}
                >
                    <Trash2 />
                </Button>
            </div>

            <div className="grid gap-2">
                <p className="text-sm font-medium">Charged</p>
                <div
                    className="grid gap-2 sm:max-w-2xl sm:grid-cols-3"
                    role="radiogroup"
                >
                    {(
                        [
                            ['term', 'Every term', 'Tuition, levies'],
                            ['year', 'Once a year', 'Books, an annual levy'],
                            [
                                'joining',
                                'When a learner joins',
                                'Registration, admission',
                            ],
                        ] as const
                    ).map(([value, label, hint]) => (
                        <button
                            key={value}
                            type="button"
                            role="radio"
                            aria-checked={fee.charged === value}
                            onClick={() => onChange({ charged: value })}
                            className={cn(
                                'rounded-xl border px-3 py-2 text-left transition',
                                fee.charged === value
                                    ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                    : 'border-border hover:bg-muted',
                            )}
                        >
                            <span className="block text-sm font-medium">
                                {label}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {hint}
                            </span>
                        </button>
                    ))}
                </div>
            </div>

            {fee.charged === 'joining' && (
                <p className="rounded-lg bg-muted/60 px-3 py-2 text-sm text-muted-foreground">
                    Billed once, when you admit a child from Applications (you
                    can waive it there), or when you add a new learner and tick
                    it. Parents see it on your school page before they apply.
                </p>
            )}

            <div className="grid gap-2 text-sm">
                {fee.charged !== 'joining' && (
                    <label className="flex items-start gap-2">
                        <input
                            type="checkbox"
                            checked={fee.is_optional}
                            onChange={(e) =>
                                onChange({ is_optional: e.target.checked })
                            }
                            className="mt-0.5 size-4 accent-[var(--primary)]"
                        />
                        <span>
                            Only some learners pay this (like transport or food)
                            {fee.is_optional && (
                                <span className="block text-muted-foreground">
                                    {fee.takers
                                        ? `${fee.takers} ${fee.takers === 1 ? 'learner takes' : 'learners take'} it. `
                                        : ''}
                                    Tick it on each learner’s fees page.
                                </span>
                            )}
                        </span>
                    </label>
                )}
                {fee.charged === 'term' && terms.length > 1 && (
                    <label className="flex items-start gap-2">
                        <input
                            type="checkbox"
                            checked={fee.varies_by_term}
                            onChange={(e) =>
                                onChange({ varies_by_term: e.target.checked })
                            }
                            className="mt-0.5 size-4 accent-[var(--primary)]"
                        />
                        <span>Different amount each term</span>
                    </label>
                )}
            </div>

            {perTerm ? (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-max text-sm">
                        <thead>
                            <tr className="text-left text-xs text-muted-foreground">
                                <th className="pr-3 pb-1 font-medium">Grade</th>
                                {terms.map((t) => (
                                    <th
                                        key={t.id}
                                        className="pr-3 pb-1 font-medium"
                                    >
                                        {t.name}
                                    </th>
                                ))}
                                <th className="pb-1 text-right font-medium">
                                    The year
                                </th>
                            </tr>
                            <tr>
                                <td className="pr-3 pb-2 text-xs text-muted-foreground">
                                    Every grade
                                </td>
                                {terms.map((t) => (
                                    <td key={t.id} className="pr-3 pb-2">
                                        <Input
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            inputMode="decimal"
                                            placeholder="Same for all"
                                            aria-label={`${t.name}, every grade`}
                                            onChange={(e) =>
                                                sameForTerm(
                                                    t.id,
                                                    e.target.value,
                                                )
                                            }
                                            className="w-28"
                                        />
                                    </td>
                                ))}
                                <td />
                            </tr>
                        </thead>
                        <tbody>
                            {grades.map((g) => (
                                <tr
                                    key={g.id}
                                    className="border-t border-border"
                                >
                                    <td className="py-1 pr-3">{g.name}</td>
                                    {terms.map((t) => (
                                        <td key={t.id} className="py-1 pr-3">
                                            <Input
                                                type="number"
                                                min={0}
                                                step="0.01"
                                                inputMode="decimal"
                                                aria-label={`${g.name}, ${t.name}`}
                                                value={
                                                    fee.term_amounts[g.id]?.[
                                                        t.id
                                                    ] ?? ''
                                                }
                                                onChange={(e) =>
                                                    setTermAmount(
                                                        g.id,
                                                        t.id,
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="0"
                                                className="w-28"
                                            />
                                        </td>
                                    ))}
                                    <td className="py-1 text-right tabular-nums">
                                        {money(
                                            terms.reduce(
                                                (sum, t) =>
                                                    sum +
                                                    num(
                                                        fee.term_amounts[
                                                            g.id
                                                        ]?.[t.id],
                                                    ),
                                                0,
                                            ),
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <div className="grid gap-3">
                    <Field
                        label={
                            fee.charged === 'year'
                                ? 'For the year, same for every grade'
                                : fee.charged === 'joining'
                                  ? 'Once, same for every grade'
                                  : 'Per term, same for every grade'
                        }
                        htmlFor={`all-${i}`}
                        className="w-60"
                    >
                        <Input
                            id={`all-${i}`}
                            type="number"
                            min={0}
                            step="0.01"
                            inputMode="decimal"
                            placeholder="M"
                            onChange={(e) => sameForAll(e.target.value)}
                        />
                    </Field>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                        {grades.map((g) => (
                            <label
                                key={g.id}
                                className="grid gap-1 text-xs text-muted-foreground"
                            >
                                <span>
                                    {g.name}
                                    {fee.charged === 'term' &&
                                        terms.length > 0 &&
                                        num(fee.amounts[g.id]) > 0 && (
                                            <span>
                                                {' '}
                                                ·{' '}
                                                {money(
                                                    num(fee.amounts[g.id]) *
                                                        terms.length,
                                                )}{' '}
                                                a year
                                            </span>
                                        )}
                                </span>
                                <Input
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    inputMode="decimal"
                                    value={fee.amounts[g.id] ?? ''}
                                    onChange={(e) =>
                                        onChange({
                                            amounts: {
                                                ...fee.amounts,
                                                [g.id]: e.target.value,
                                            },
                                        })
                                    }
                                    placeholder="0"
                                />
                            </label>
                        ))}
                    </div>
                </div>
            )}
        </section>
    );
}

FeeSetup.layout = {
    breadcrumbs: [
        { title: 'Fees', href: index() },
        { title: 'Fee amounts', href: setup() },
    ],
};
