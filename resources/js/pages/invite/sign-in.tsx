import { Form, Head, Link } from '@inertiajs/react';
import { KeyRound, Phone } from 'lucide-react';
import { EaselScene } from '@/components/illustrations';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/sign-in-links';
import { login as schoolLogin } from '@/routes/schools';

type Props = {
    status: 'ready' | 'expired';
    school: {
        name: string;
        logo_url: string | null;
        slug: string;
        phone: string | null;
    } | null;
    person: {
        token: string;
        first_name: string;
        phone: string | null;
        username: string;
        /** Signed in before: this link sets a new password. */
        returning: boolean;
    } | null;
};

/**
 * The page a parent opens from the link their school sent on WhatsApp:
 * Leseli makes their password and signs them straight in.
 */
export default function SignInLinkPage({ status, school, person }: Props) {
    return (
        <>
            <Head title={school ? `Sign in to ${school.name}` : 'Sign in'} />
            <div className="grid min-h-svh bg-background lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                <aside className="relative hidden overflow-hidden border-r border-border bg-card lg:flex lg:flex-col lg:justify-center lg:p-10">
                    <div className="pointer-events-none absolute inset-0 bg-ruled opacity-60" />
                    <EaselScene
                        items={['Reports', 'Messages', 'Fees']}
                        done={0}
                        className="relative mx-auto w-full max-w-md"
                    />
                </aside>

                <main className="flex flex-col justify-center px-4 py-10 sm:px-8 lg:px-14">
                    <div className="mx-auto w-full max-w-md">
                        {school && (
                            <div className="flex items-center gap-3">
                                <span className="flex size-12 items-center justify-center overflow-hidden rounded-xl border border-border bg-white font-display text-lg font-semibold text-ink">
                                    {school.logo_url ? (
                                        <img
                                            src={school.logo_url}
                                            alt=""
                                            className="size-full object-contain"
                                        />
                                    ) : (
                                        school.name.slice(0, 1)
                                    )}
                                </span>
                                <span className="font-display text-xl font-semibold">
                                    {school.name}
                                </span>
                            </div>
                        )}

                        {status === 'expired' || !person ? (
                            <div className="mt-8">
                                <h1 className="font-display text-3xl font-semibold tracking-tight">
                                    This link has expired
                                </h1>
                                <p className="mt-3 text-muted-foreground">
                                    Sign-in links work once, for 14 days. Ask
                                    the school office to send you a new one
                                    {school?.phone ? ` (${school.phone})` : ''}.
                                </p>
                                {school && (
                                    <p className="mt-6 text-sm">
                                        Already have a password?{' '}
                                        <Link
                                            href={schoolLogin(school.slug)}
                                            className="font-medium text-primary underline-offset-4 hover:underline"
                                        >
                                            Sign in
                                        </Link>
                                    </p>
                                )}
                            </div>
                        ) : (
                            <>
                                <h1 className="mt-8 font-display text-3xl font-semibold tracking-tight">
                                    Dumela {person.first_name}
                                </h1>
                                <p className="mt-2 text-muted-foreground">
                                    {person.returning
                                        ? 'Get a new password for your account.'
                                        : `See your child’s reports and messages from ${school?.name ?? 'the school'}.`}
                                </p>

                                <Form
                                    {...store.form(person.token)}
                                    className="mt-6 grid gap-4 rounded-2xl border border-border bg-card p-5"
                                >
                                    {({ processing }) => (
                                        <>
                                            <p className="text-sm text-muted-foreground">
                                                Leseli makes you a password and
                                                signs you in. You’ll see it on
                                                the next screen: keep it.
                                            </p>
                                            <Button
                                                type="submit"
                                                size="lg"
                                                disabled={processing}
                                            >
                                                {processing && <Spinner />}
                                                Get my password and sign in
                                            </Button>
                                        </>
                                    )}
                                </Form>

                                <div className="mt-6 grid gap-2 rounded-2xl bg-muted/60 p-4 text-sm">
                                    <p className="font-medium">
                                        Next time, sign in with:
                                    </p>
                                    {person.phone && (
                                        <p className="flex items-center gap-2">
                                            <Phone className="size-4 text-primary" />
                                            Your phone number, {person.phone}
                                        </p>
                                    )}
                                    <p className="flex items-center gap-2">
                                        <KeyRound className="size-4 text-primary" />
                                        or your username,{' '}
                                        <span className="font-mono">
                                            {person.username}
                                        </span>
                                    </p>
                                    <p className="text-muted-foreground">
                                        and the password Leseli gives you.
                                    </p>
                                </div>
                            </>
                        )}
                    </div>
                </main>
            </div>
        </>
    );
}
