import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowRight,
    CheckCircle2,
    Circle,
    Clock,
    Copy,
    FileText,
    MessageCircle,
    Send,
    XCircle,
} from 'lucide-react';
import { useEffect } from 'react';
import { textareaClass } from '@/components/admission-field';
import DocumentUploads from '@/components/applications/document-uploads';
import type { Upload } from '@/components/applications/document-uploads';
import Field from '@/components/field';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import PublicSchoolHeader from '@/components/public-school-header';
import type { PublicBrand } from '@/components/public-school-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { rememberApplication } from '@/lib/saved-applications';
import { cn } from '@/lib/utils';
import { request as forgotPassword } from '@/routes/password';
import { login as schoolLogin } from '@/routes/schools';
import { password, step as stepPage, submit } from '@/routes/schools/apply';
import {
    destroy as removeUpload,
    store as storeUpload,
} from '@/routes/schools/apply/documents';

type AnswerSection = {
    key: string;
    title: string;
    rows: { label: string; value: string }[];
};

type Sender = {
    state: 'signed_in' | 'existing' | 'new';
    name?: string;
    phone?: string | null;
};

type Props = {
    school: PublicBrand & { phone: string | null };
    application: {
        reference: string;
        token: string;
        status:
            | 'draft'
            | 'pending'
            | 'documents'
            | 'accepted'
            | 'declined'
            | 'update'
            | 'checked';
        existing: boolean;
        child: string;
        child_first_name: string;
        parent_first_name: string;
        submitted_at: string | null;
        decided_at: string | null;
        decline_reason: string | null;
        url: string;
        whatsapp_self_url: string | null;
    };
    steps: { key: string; title: string; done: boolean }[];
    answers: AnswerSection[];
    declaration: string;
    documents: string[];
    missingDocuments: string[];
    uploads: Upload[];
    takesDocuments: boolean;
    sender: Sender | null;
    mineUrl: string | null;
    account: {
        state: 'signed_in' | 'choose_password' | 'sign_in';
        child_url?: string;
        phone?: string | null;
        username?: string;
    } | null;
};

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

export default function Application({
    school,
    application: a,
    steps,
    answers,
    declaration,
    documents,
    missingDocuments,
    uploads,
    takesDocuments,
    sender,
    mineUrl,
    account,
}: Props) {
    const [copied, copy] = useClipboard();
    const args = [school.slug, a.token] as const;
    const next = steps.find((s) => !s.done);
    const done = steps.filter((s) => s.done).length;
    // A learner already at the school: the parent checks their details.
    const existing = a.existing;
    const editable = a.status === 'draft' || a.status === 'update';
    const uploadProps = {
        documents,
        uploads,
        storeUrl: storeUpload.url([...args]),
        destroyUrl: (id: number) => removeUpload.url([...args, id]),
        editable: takesDocuments,
    };

    // After the last step the page opens at the declaration.
    useEffect(() => {
        if (window.location.hash === '#send') {
            document.getElementById('send')?.scrollIntoView({ block: 'start' });
        }
    }, []);

    useEffect(
        () =>
            rememberApplication(school.slug, {
                token: a.token,
                child: a.child_first_name,
            }),
        [school.slug, a.token, a.child_first_name],
    );

    return (
        <>
            <Head
                title={
                    existing
                        ? `${a.child_first_name}’s details`
                        : `Application for ${a.child_first_name}`
                }
            />
            <div className="flex min-h-svh flex-col bg-background">
                <PublicSchoolHeader
                    school={school}
                    subtitle={
                        existing ? 'Learner details' : 'Application for a place'
                    }
                />

                <main className="mx-auto grid w-full max-w-2xl flex-1 content-start gap-6 px-4 py-8 sm:px-6">
                    <div>
                        {existing ? (
                            <p className="text-sm text-muted-foreground">
                                Dumela {a.parent_first_name}
                            </p>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Reference {a.reference}
                            </p>
                        )}
                        <h1 className="font-display text-3xl font-semibold tracking-tight">
                            {existing
                                ? `${a.child}’s details`
                                : `Application for ${a.child}`}
                        </h1>
                        {existing && a.status === 'update' && (
                            <p className="mt-2 text-muted-foreground">
                                {school.name} now uses Leseli for reports and
                                school messages. Check what the school has, add
                                what’s missing, and choose your password at the
                                end.
                            </p>
                        )}
                    </div>

                    {editable ? (
                        <>
                            {/* First thing on the page: it isn't sent yet, and what's left. */}
                            <section className="flex flex-col gap-4 rounded-2xl border-2 border-primary bg-card p-5 sm:flex-row sm:items-center">
                                <Send className="size-8 shrink-0 text-primary" />
                                <div className="min-w-0 flex-1">
                                    <p className="font-display text-xl font-semibold">
                                        Not sent yet
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {next
                                            ? `${steps.length - done === 1 ? '1 step' : `${steps.length - done} steps`} left, then agree and send.${existing ? '' : " The school only sees it once it's sent."}`
                                            : 'Every step is done. Agree to the declaration and send it to the school.'}
                                    </p>
                                </div>
                                {next ? (
                                    <Button
                                        size="lg"
                                        asChild
                                        className="shrink-0"
                                    >
                                        <Link
                                            href={stepPage([...args, next.key])}
                                        >
                                            {done === 0 ? 'Start' : 'Continue'}:{' '}
                                            {next.title}
                                            <ArrowRight />
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        size="lg"
                                        className="shrink-0"
                                        onClick={() => {
                                            const form =
                                                document.getElementById('send');
                                            form?.scrollIntoView({
                                                behavior: 'smooth',
                                                block: 'start',
                                            });
                                            form?.querySelector<HTMLInputElement>(
                                                'input[name=agree]',
                                            )?.focus({ preventScroll: true });
                                        }}
                                    >
                                        Agree and send
                                        <ArrowDown />
                                    </Button>
                                )}
                            </section>

                            <section className="grid gap-3 rounded-2xl border border-highlight bg-highlight/10 p-5">
                                <p className="font-medium">
                                    Keep this link to come back later
                                </p>
                                <p className="truncate rounded-md bg-card px-3 py-2 font-mono text-[13px]">
                                    {a.url.replace(/^https?:\/\//, '')}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="bg-card"
                                        onClick={() => void copy(a.url)}
                                    >
                                        <Copy />
                                        {copied ? 'Copied' : 'Copy link'}
                                    </Button>
                                    {a.whatsapp_self_url && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="bg-card"
                                            asChild
                                        >
                                            <a
                                                href={a.whatsapp_self_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <MessageCircle /> Send it to my
                                                WhatsApp
                                            </a>
                                        </Button>
                                    )}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Anyone with the link can see these details,
                                    so only share it with family you trust.
                                </p>
                            </section>

                            <section className="rounded-2xl border border-border bg-card">
                                <div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4">
                                    <h2 className="font-display text-lg font-semibold">
                                        Steps
                                    </h2>
                                    <span className="text-sm text-muted-foreground tabular-nums">
                                        {done} of {steps.length} done
                                    </span>
                                </div>
                                <ol>
                                    {steps.map((s, i) => (
                                        <li
                                            key={s.key}
                                            className="border-b border-border last:border-b-0"
                                        >
                                            <Link
                                                href={stepPage([
                                                    ...args,
                                                    s.key,
                                                ])}
                                                className="flex items-center gap-3 px-5 py-3 hover:bg-muted/50"
                                            >
                                                {s.done ? (
                                                    <CheckCircle2 className="size-5 shrink-0 text-leaf" />
                                                ) : (
                                                    <Circle className="size-5 shrink-0 text-muted-foreground" />
                                                )}
                                                <span className="flex-1">
                                                    {i + 1}. {s.title}
                                                </span>
                                                <span
                                                    className={cn(
                                                        'text-sm',
                                                        s.done
                                                            ? 'text-muted-foreground'
                                                            : 'font-medium text-primary',
                                                    )}
                                                >
                                                    {s.done ? 'Edit' : 'To do'}
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ol>
                            </section>

                            {next ? (
                                <Button
                                    size="lg"
                                    asChild
                                    className="justify-self-start"
                                >
                                    <Link href={stepPage([...args, next.key])}>
                                        {done === 0 ? 'Start' : 'Continue'}:{' '}
                                        {next.title}
                                        <ArrowRight />
                                    </Link>
                                </Button>
                            ) : (
                                <>
                                    <Answers sections={answers} />
                                    {!existing && documents.length > 0 && (
                                        <DocumentUploads
                                            {...uploadProps}
                                            title="Documents"
                                            note="Take a clear photo of each one, or add a PDF. If you don’t have one yet, send the form anyway: you can add it later from this page, or bring it to the school."
                                        />
                                    )}
                                    <SendForm
                                        action={submit.form([...args])}
                                        declaration={declaration}
                                        parent={a.parent_first_name}
                                        sender={existing ? null : sender}
                                        button={
                                            existing
                                                ? 'Send to the school'
                                                : 'Send application'
                                        }
                                    />
                                </>
                            )}
                        </>
                    ) : (
                        <>
                            <Decision a={a} schoolName={school.name} />
                            {mineUrl && !account && (
                                <Button
                                    variant="outline"
                                    asChild
                                    className="justify-self-start"
                                >
                                    <Link href={mineUrl}>
                                        All your applications <ArrowRight />
                                    </Link>
                                </Button>
                            )}
                            {account && (
                                <Account
                                    account={account}
                                    child={a.child_first_name}
                                    action={password.form([...args])}
                                    loginUrl={schoolLogin(school.slug).url}
                                />
                            )}
                            {takesDocuments && documents.length > 0 ? (
                                <DocumentUploads
                                    {...uploadProps}
                                    title={
                                        a.status === 'documents'
                                            ? 'The school needs these documents'
                                            : 'Documents'
                                    }
                                    stillNeeded={missingDocuments}
                                    note={
                                        school.phone
                                            ? `Add a photo or PDF here, or bring them to the school office. Questions? Call ${school.phone}.`
                                            : 'Add a photo or PDF here, or bring them to the school office.'
                                    }
                                />
                            ) : (
                                a.status === 'documents' &&
                                missingDocuments.length > 0 && (
                                    <DocumentList
                                        title="Still needed"
                                        documents={missingDocuments}
                                        note="Bring them to the school office."
                                    />
                                )
                            )}
                            <Answers sections={answers} />
                        </>
                    )}
                </main>
            </div>
        </>
    );
}

function Decision({
    a,
    schoolName,
}: {
    a: Props['application'];
    schoolName: string;
}) {
    const view = {
        pending: {
            icon: <Clock className="size-8 text-sky" />,
            title: 'Sent. The school is looking at it.',
            body: `${schoolName} will let you know. Their answer shows here, and when you sign in to Leseli with your phone number.`,
            tone: 'border-sky bg-sky-soft/50',
        },
        documents: {
            icon: <FileText className="size-8 text-primary" />,
            title: 'The school needs some documents',
            body: `${schoolName} has your application. Before they can decide, they need the documents listed below.`,
            tone: 'border-highlight bg-highlight/10',
        },
        accepted: {
            icon: <CheckCircle2 className="size-8 text-leaf" />,
            title: `${a.child_first_name} has a place`,
            body: `${schoolName} accepted the application. They will be in touch about the first day.`,
            tone: 'border-leaf bg-leaf-soft/50',
        },
        declined: {
            icon: <XCircle className="size-8 text-coral" />,
            title: 'No place this time',
            body: a.decline_reason
                ? `${schoolName}: “${a.decline_reason}”`
                : `${schoolName} could not offer a place this time.`,
            tone: 'border-coral bg-coral-soft/50',
        },
        checked: {
            icon: <CheckCircle2 className="size-8 text-leaf" />,
            title: `Thank you. The school has ${a.child_first_name}’s details`,
            body: `${schoolName} keeps them on ${a.child_first_name}’s file. If anything changes, tell the school.`,
            tone: 'border-leaf bg-leaf-soft/50',
        },
        draft: null,
        update: null,
    }[a.status];

    if (!view) {
        return null;
    }

    return (
        <section className={cn('flex gap-4 rounded-2xl border p-5', view.tone)}>
            {view.icon}
            <div>
                <p className="font-display text-xl font-semibold">
                    {view.title}
                </p>
                <p className="mt-1 text-sm">{view.body}</p>
                {a.submitted_at && (
                    <p className="mt-2 text-xs text-muted-foreground">
                        Sent on {formatDate(a.submitted_at)}
                        {a.decided_at &&
                            a.status !== 'checked' &&
                            ` · answered on ${formatDate(a.decided_at)}`}
                    </p>
                )}
            </div>
        </section>
    );
}

/** The way into Leseli once the child has a place. */
function Account({
    account,
    child,
    action,
    loginUrl,
}: {
    account: NonNullable<Props['account']>;
    child: string;
    action: ReturnType<typeof password.form>;
    loginUrl: string;
}) {
    if (account.state === 'signed_in') {
        return (
            <Button size="lg" asChild className="justify-self-start">
                <Link href={account.child_url ?? '/dashboard'}>
                    Open {child}’s page <ArrowRight />
                </Link>
            </Button>
        );
    }

    const how = `Sign in with your phone number${account.phone ? ` (${account.phone})` : ''} or your username, ${account.username}.`;

    if (account.state === 'sign_in') {
        return (
            <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                <p className="font-display text-lg font-semibold">
                    See {child}’s reports and school messages
                </p>
                <p className="text-sm text-muted-foreground">{how}</p>
                <Button size="lg" asChild className="justify-self-start">
                    <Link href={loginUrl}>
                        Sign in <ArrowRight />
                    </Link>
                </Button>
                <p className="text-xs text-muted-foreground">
                    Forgot your password? Ask the school to send you a new
                    sign-in link on WhatsApp.
                </p>
            </section>
        );
    }

    return (
        <Form
            {...action}
            resetOnError
            className="grid gap-4 rounded-2xl border-2 border-primary/30 bg-card p-5"
        >
            {({ processing, errors }) => (
                <>
                    <div>
                        <p className="font-display text-lg font-semibold">
                            Choose a password to see {child}’s reports
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            You’ll stay signed in on this phone. On another
                            phone or computer, sign in with your phone number
                            {account.phone ? ` (${account.phone})` : ''} and
                            this password.
                        </p>
                    </div>
                    <Field
                        label="Choose a password"
                        htmlFor="password"
                        error={errors.password}
                        hint="At least 8 characters, with letters and numbers."
                    >
                        <PasswordInput
                            id="password"
                            name="password"
                            required
                            autoComplete="new-password"
                        />
                    </Field>
                    <Field
                        label="Type it again"
                        htmlFor="password_confirmation"
                        error={errors.password_confirmation}
                    >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            required
                            autoComplete="new-password"
                        />
                    </Field>
                    <Button
                        type="submit"
                        size="lg"
                        disabled={processing}
                        className="justify-self-start"
                    >
                        {processing && <Spinner />}
                        Save and sign in
                    </Button>
                </>
            )}
        </Form>
    );
}

function DocumentList({
    title,
    documents,
    note,
}: {
    title: string;
    documents: string[];
    note: string;
}) {
    return (
        <section className="rounded-2xl border border-border bg-card p-5">
            <h2 className="flex items-center gap-2 font-display text-lg font-semibold">
                <FileText className="size-5 text-primary" />
                {title}
            </h2>
            <ul className="mt-3 grid list-disc gap-1 pl-5 text-sm">
                {documents.map((d) => (
                    <li key={d}>{d}</li>
                ))}
            </ul>
            <p className="mt-3 text-xs text-muted-foreground">{note}</p>
        </section>
    );
}

function Answers({ sections }: { sections: AnswerSection[] }) {
    return (
        <section className="grid gap-3">
            <h2 className="font-display text-lg font-semibold">Your answers</h2>
            {sections.map((s) => (
                <details
                    key={s.key}
                    className="group rounded-2xl border border-border bg-card"
                >
                    <summary className="cursor-pointer list-none px-5 py-3 font-medium marker:hidden">
                        {s.title}
                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                            {s.rows.length} answers
                        </span>
                    </summary>
                    <dl className="grid gap-x-6 gap-y-2 border-t border-border px-5 py-4 text-sm sm:grid-cols-[minmax(0,14rem)_1fr]">
                        {s.rows.map((r) => (
                            <div key={r.label} className="contents">
                                <dt className="text-muted-foreground">
                                    {r.label}
                                </dt>
                                <dd className="whitespace-pre-line">
                                    {r.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </details>
            ))}
        </section>
    );
}

function SendForm({
    action,
    declaration,
    parent,
    sender,
    button,
}: {
    action: ReturnType<typeof submit.form>;
    declaration: string;
    parent: string;
    sender: Sender | null;
    button: string;
}) {
    return (
        <Form
            {...action}
            id="send"
            className="grid scroll-mt-4 gap-4 rounded-2xl border-2 border-primary/30 bg-card p-5"
        >
            {({ processing, errors }) => {
                const e = errors as Record<string, string | undefined>;

                return (
                    <>
                        <h2 className="font-display text-xl font-semibold">
                            Check and send
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Look over your answers above. You can still edit a
                            step before you send.
                        </p>
                        <Field
                            label="Anything else the school should know"
                            htmlFor="message"
                            error={e.message}
                            optional
                        >
                            <textarea
                                id="message"
                                name="message"
                                maxLength={1000}
                                className={textareaClass}
                            />
                        </Field>
                        <blockquote className="rounded-xl bg-muted/60 px-4 py-3 text-sm whitespace-pre-line">
                            {declaration}
                        </blockquote>
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                name="agree"
                                value="1"
                                required
                                className="mt-0.5 size-4 accent-[var(--primary)]"
                            />
                            I agree with the declaration above.
                        </label>
                        <InputError message={e.agree} />
                        <Field
                            label="Your full name, as a signature"
                            htmlFor="declaration_name"
                            error={e.declaration_name}
                        >
                            <Input
                                id="declaration_name"
                                name="declaration_name"
                                required
                                autoComplete="name"
                                placeholder={`${parent} …`}
                            />
                        </Field>
                        {sender && <SenderFields sender={sender} errors={e} />}
                        <InputError message={e.steps} />
                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing}
                            className="justify-self-start"
                        >
                            {processing && <Spinner />}
                            {button}
                        </Button>
                    </>
                );
            }}
        </Form>
    );
}

/**
 * The account the application goes with, so the parent can sign in to
 * follow it: a new password, their existing one, or nothing if signed in.
 */
function SenderFields({
    sender,
    errors,
}: {
    sender: Sender;
    errors: Record<string, string | undefined>;
}) {
    if (sender.state === 'signed_in') {
        return (
            <p className="rounded-xl bg-muted/60 px-4 py-3 text-sm">
                You’re signed in as <strong>{sender.name}</strong>. You’ll find
                this application in your account.
            </p>
        );
    }

    if (sender.state === 'existing') {
        return (
            <div className="grid gap-3 rounded-xl bg-muted/60 p-4">
                <div>
                    <p className="font-medium">You already have Leseli</p>
                    <p className="text-sm text-muted-foreground">
                        Enter the password you use with{' '}
                        {sender.phone ?? 'your phone number'}, so you can follow
                        this application when you sign in.
                    </p>
                </div>
                <Field
                    label="Your password"
                    htmlFor="password"
                    error={errors.password}
                >
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        autoComplete="current-password"
                    />
                </Field>
                <a
                    href={forgotPassword.url()}
                    target="_blank"
                    rel="noreferrer"
                    className="text-sm text-primary underline-offset-4 hover:underline"
                >
                    Forgot your password?
                </a>
            </div>
        );
    }

    return (
        <div className="grid gap-3 rounded-xl bg-muted/60 p-4">
            <div>
                <p className="font-medium">Choose a password</p>
                <p className="text-sm text-muted-foreground">
                    To follow this application, add documents later and, once
                    your child is admitted, see their reports. You sign in with
                    your phone number
                    {sender.phone ? ` (${sender.phone})` : ''} and this
                    password.
                </p>
            </div>
            <Field
                label="Password"
                htmlFor="password"
                error={errors.password}
                hint="At least 8 characters, with letters and numbers."
            >
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autoComplete="new-password"
                />
            </Field>
            <Field
                label="Type it again"
                htmlFor="password_confirmation"
                error={errors.password_confirmation}
            >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autoComplete="new-password"
                />
            </Field>
        </div>
    );
}
