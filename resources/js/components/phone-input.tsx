import type { ComponentProps } from 'react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * A phone number box with Lesotho's +266 already in front, so people type
 * just their number. Someone typing another country's code (+27…) sees
 * the box step aside.
 */
export default function PhoneInput({
    className,
    defaultValue,
    onChange,
    ...props
}: Omit<ComponentProps<'input'>, 'type'>) {
    const [value, setValue] = useState(String(defaultValue ?? ''));
    const international = /^\s*(\+|00)/.test(value);

    return (
        <div className={cn('flex w-full min-w-0', className)}>
            {!international && (
                <span
                    aria-hidden
                    className="flex shrink-0 items-center rounded-l-md border border-r-0 border-input bg-muted px-3 text-sm text-muted-foreground"
                >
                    +266
                </span>
            )}
            <Input
                {...props}
                type="tel"
                inputMode="tel"
                autoComplete={props.autoComplete ?? 'tel'}
                defaultValue={defaultValue}
                placeholder={props.placeholder ?? '5812 3456'}
                maxLength={props.maxLength ?? 20}
                onChange={(e) => {
                    setValue(e.target.value);
                    onChange?.(e);
                }}
                className={cn(!international && 'rounded-l-none')}
            />
        </div>
    );
}
