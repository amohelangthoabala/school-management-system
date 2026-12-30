import { cn } from '@/lib/utils';

export type PayWay = 'cash' | 'bank' | 'mpesa' | 'ecocash';

const labels: Record<PayWay, string> = {
    cash: 'Cash',
    bank: 'Bank',
    mpesa: 'M-Pesa',
    ecocash: 'EcoCash',
};

/** Big buttons for how the money came. */
export default function PayMethod({
    ways,
    value,
    onChange,
}: {
    ways: PayWay[];
    value: PayWay;
    onChange: (way: PayWay) => void;
}) {
    return (
        <div
            className="grid grid-cols-2 gap-2 sm:grid-cols-4"
            role="radiogroup"
        >
            {ways.map((way) => (
                <button
                    key={way}
                    type="button"
                    role="radio"
                    aria-checked={value === way}
                    onClick={() => onChange(way)}
                    className={cn(
                        'rounded-xl border px-3 py-2.5 text-sm font-medium transition',
                        value === way
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border hover:bg-muted',
                    )}
                >
                    {labels[way]}
                </button>
            ))}
        </div>
    );
}
