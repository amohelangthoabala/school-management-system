import { usePage } from '@inertiajs/react';
import { Check, Copy, KeyRound, MessageCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';

export type SignInDetails = {
    phone: string;
    username: string | null;
    password: string;
    whatsapp_url: string | null;
};

/** The password Leseli just made, flashed once by the server. */
export function useSignInFlash(): SignInDetails | undefined {
    return (usePage().flash as { signIn?: SignInDetails } | undefined)?.signIn;
}

/**
 * Shown once, right after Leseli makes a parent's password: what to sign
 * in with, and a button to keep it in their own WhatsApp chat.
 */
export default function SignInCard({ details }: { details: SignInDetails }) {
    const [copied, copy] = useClipboard();

    return (
        <section className="grid gap-4 rounded-2xl border-2 border-primary bg-card p-5">
            <div className="flex items-start gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-sun-soft">
                    <KeyRound className="size-5" />
                </span>
                <div>
                    <p className="font-display text-lg font-semibold">
                        Your Leseli password
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Keep it: you need it to sign in on another phone. Write
                        it down, or send it to your own WhatsApp.
                    </p>
                </div>
            </div>

            <dl className="grid gap-2 rounded-xl bg-muted/60 p-4 text-sm sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground">Phone number</dt>
                    <dd className="text-lg font-semibold tabular-nums">
                        {details.phone}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Password</dt>
                    <dd className="font-mono text-2xl font-semibold tracking-wide">
                        {details.password}
                    </dd>
                </div>
            </dl>

            <div className="flex flex-wrap gap-2">
                {details.whatsapp_url && (
                    <Button asChild>
                        <a
                            href={details.whatsapp_url}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <MessageCircle /> Send it to my WhatsApp
                        </a>
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => copy(details.password)}
                >
                    {copied ? <Check /> : <Copy />}
                    {copied ? 'Copied' : 'Copy the password'}
                </Button>
            </div>
            {details.username && (
                <p className="text-xs text-muted-foreground">
                    You can also sign in with your username,{' '}
                    <span className="font-mono">{details.username}</span>.
                </p>
            )}
        </section>
    );
}
