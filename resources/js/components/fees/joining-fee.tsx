import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { money } from '@/lib/money';

export type JoiningSummary = {
    total: number | null;
    by_grade: { grade: string; amount: number }[];
    names: string[];
};

/** "M300", or "M200 to M400, by grade". */
export function joiningAmount(fees: JoiningSummary): string {
    if (fees.total !== null) {
        return money(fees.total);
    }

    const amounts = fees.by_grade.map((g) => g.amount);

    return `${money(Math.min(...amounts))} to ${money(Math.max(...amounts))}, by grade`;
}

/**
 * "Bill the registration fee" on admitting a learner. Reads the school's
 * joining fees from the page (joiningFees); shows nothing without any.
 */
export function JoiningFeeCheckbox({
    defaultChecked,
    hint,
}: {
    defaultChecked: boolean;
    hint?: string;
}) {
    const fees = usePage<{ joiningFees?: JoiningSummary | null }>().props
        .joiningFees;
    const [checked, setChecked] = useState(defaultChecked);

    if (!fees) {
        return null;
    }

    const one = fees.names[0] ?? '';
    const name =
        fees.names.length !== 1
            ? 'joining fees'
            : /fee/i.test(one)
              ? one
              : `${one} fee`;

    return (
        <label className="flex items-start gap-2 rounded-xl border border-border px-3 py-2 text-sm sm:col-span-2">
            <input
                type="hidden"
                name="charge_joining"
                value={checked ? '1' : '0'}
            />
            <input
                type="checkbox"
                checked={checked}
                onChange={(e) => setChecked(e.target.checked)}
                className="mt-0.5 size-4 accent-[var(--primary)]"
            />
            <span>
                Bill the {name.toLowerCase()} ({joiningAmount(fees)})
                <span className="block text-muted-foreground">
                    {hint ??
                        'The parent sees the bill on Leseli and hears on WhatsApp.'}
                </span>
            </span>
        </label>
    );
}
