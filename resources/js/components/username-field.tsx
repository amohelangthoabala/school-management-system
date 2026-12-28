import { Check, LoaderCircle, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Field from '@/components/field';
import { Input } from '@/components/ui/input';
import { check } from '@/routes/usernames';

type Result = {
    username: string;
    valid: boolean;
    available: boolean;
    suggestions: string[];
};

/**
 * A username box that fills itself in from the person's name (Amohelang
 * Thoabala → amohelangt) and says straight away whether a username is
 * free, offering others when it isn't.
 */
export default function UsernameField({
    fullName,
    error,
    hint = 'You can also sign in with your phone number.',
    label = 'Username',
}: {
    /** The name typed above, to suggest from. */
    fullName: string;
    error?: string;
    hint?: string;
    label?: string;
}) {
    const [value, setValue] = useState('');
    const [result, setResult] = useState<Result | null>(null);
    const [checking, setChecking] = useState(false);
    // Once the person types their own, stop replacing it.
    const edited = useRef(false);

    useEffect(() => {
        const username = value.trim();

        if (username === '' && fullName.trim() === '') {
            setResult(null);

            return;
        }

        const timer = setTimeout(async () => {
            setChecking(true);

            try {
                const response = await fetch(
                    check.url({ query: { username, name: fullName } }),
                    { headers: { Accept: 'application/json' } },
                );

                if (!response.ok) {
                    return;
                }

                const data: Result = await response.json();

                if (
                    !edited.current &&
                    data.suggestions[0] &&
                    data.suggestions[0] !== username
                ) {
                    setValue(data.suggestions[0]);

                    return;
                }

                setResult(data);
            } finally {
                setChecking(false);
            }
        }, 350);

        return () => clearTimeout(timer);
    }, [value, fullName]);

    const shown =
        result && result.username === value.trim().toLowerCase()
            ? result
            : null;
    const others = shown?.suggestions.filter((s) => s !== shown.username) ?? [];

    return (
        <Field label={label} htmlFor="username" error={error}>
            <div className="relative">
                <Input
                    id="username"
                    name="username"
                    required
                    autoCapitalize="none"
                    autoComplete="username"
                    spellCheck={false}
                    value={value}
                    onChange={(e) => {
                        edited.current = true;
                        setValue(e.target.value.replace(/\s/g, ''));
                    }}
                    aria-invalid={shown && !shown.available ? true : undefined}
                    className="pr-9"
                />
                <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center">
                    {checking ? (
                        <LoaderCircle className="size-4 animate-spin text-muted-foreground" />
                    ) : shown?.available ? (
                        <Check className="size-4 text-leaf" />
                    ) : shown ? (
                        <X className="size-4 text-destructive" />
                    ) : null}
                </span>
            </div>
            {!error && (
                <div className="text-xs text-muted-foreground">
                    {shown && !shown.valid ? (
                        <p className="text-destructive">
                            Start with a letter. Use at least 3 letters,
                            numbers, dots or underscores.
                        </p>
                    ) : shown && !shown.available ? (
                        <p className="text-destructive">
                            {shown.username} is taken.
                        </p>
                    ) : shown?.available ? (
                        <p className="text-leaf">{shown.username} is free.</p>
                    ) : (
                        <p>{hint}</p>
                    )}
                    {shown && !shown.available && others.length > 0 && (
                        <p className="mt-1.5 flex flex-wrap items-center gap-1.5">
                            Try
                            {others.map((s) => (
                                <button
                                    key={s}
                                    type="button"
                                    onClick={() => {
                                        edited.current = true;
                                        setValue(s);
                                    }}
                                    className="rounded-full border border-border bg-card px-2.5 py-0.5 font-medium text-foreground hover:bg-accent"
                                >
                                    {s}
                                </button>
                            ))}
                        </p>
                    )}
                </div>
            )}
        </Field>
    );
}
