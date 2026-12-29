import { Form, Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    FileSpreadsheet,
    MessageCircle,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { importMethod, index, show } from '@/routes/students';
import { send, store, template } from '@/routes/students/import';

type Parent = {
    id: number;
    child: string;
    student_id: number | null;
    class: string | null;
    parent: string | null;
    phone: string | null;
    status: 'update' | 'checked';
    sent_at: string | null;
    checked_at: string | null;
};

type Props = {
    classes: string[];
    parents: Parent[];
    maxRows: number;
};

const shortDate = (iso: string) =>
    new Date(iso).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
    });

export default function ImportLearners({ classes, parents, maxRows }: Props) {
    const toSend = parents.filter((p) => p.status === 'update' && !p.sent_at);
    const checked = parents.filter((p) => p.status === 'checked').length;

    return (
        <>
            <Head title="Add learners from Excel" />
            <PageBody>
                <PageHeader
                    title="Add learners from Excel"
                    description="For the learners already at your school. Each parent then gets a link on WhatsApp to check their child’s details and choose a password."
                />

                <UploadSheet classes={classes} maxRows={maxRows} />

                {parents.length > 0 && (
                    <section className="rounded-2xl border border-border bg-card">
                        <div className="flex flex-wrap items-end justify-between gap-3 border-b border-border px-5 py-4">
                            <div>
                                <h2 className="font-display text-lg font-semibold">
                                    Send each parent their link
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    WhatsApp opens with the message ready; press
                                    send. Parents with more than one child get a
                                    link for each.
                                </p>
                            </div>
                            <p className="text-sm text-muted-foreground tabular-nums">
                                {toSend.length} to send · {checked} of{' '}
                                {parents.length} checked
                            </p>
                        </div>
                        <ul>
                            {parents.map((p) => (
                                <ParentRow key={p.id} p={p} />
                            ))}
                        </ul>
                    </section>
                )}
            </PageBody>
        </>
    );
}

function UploadSheet({
    classes,
    maxRows,
}: {
    classes: string[];
    maxRows: number;
}) {
    const [fileName, setFileName] = useState<string | null>(null);

    return (
        <Form
            {...store.form()}
            options={{ preserveScroll: true }}
            resetOnSuccess
            onSuccess={() => setFileName(null)}
            className="grid gap-5 rounded-2xl border border-border bg-card p-5"
        >
            {({ processing, errors }) => {
                const e = errors as Record<string, string | undefined>;
                const rowErrors = Object.entries(e)
                    .filter(([key]) => key.startsWith('rows.'))
                    .map(([, message]) => message);

                return (
                    <>
                        <ol className="grid gap-4 text-sm sm:grid-cols-3">
                            <li>
                                <p className="font-medium">
                                    1. Download the sheet
                                </p>
                                <p className="text-muted-foreground">
                                    One learner per row: name, class, and the
                                    parent’s name and phone number.
                                </p>
                                <a
                                    href={template.url()}
                                    className="mt-1 inline-flex items-center gap-1.5 font-medium underline underline-offset-4"
                                >
                                    <Download className="size-4" />{' '}
                                    learners.xlsx
                                </a>
                            </li>
                            <li>
                                <p className="font-medium">2. Fill it in</p>
                                <p className="text-muted-foreground">
                                    Use your class names as on Leseli
                                    {classes.length > 0
                                        ? `: ${classes.join(', ')}`
                                        : ''}
                                    . Up to {maxRows} learners per file.
                                </p>
                            </li>
                            <li>
                                <p className="font-medium">3. Upload it</p>
                                <p className="text-muted-foreground">
                                    We check every row first. Nothing is added
                                    until they’re all right.
                                </p>
                            </li>
                        </ol>

                        {classes.length === 0 && (
                            <p className="rounded-xl bg-highlight/10 px-4 py-3 text-sm">
                                Add this year’s classes first, so we know where
                                to place each learner.
                            </p>
                        )}

                        <label className="flex cursor-pointer items-center gap-4 rounded-2xl border border-dashed border-input p-4 hover:border-ring/60 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50">
                            <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-leaf-soft">
                                <FileSpreadsheet className="size-6 text-leaf" />
                            </span>
                            <span className="text-sm">
                                <span className="font-medium">
                                    {fileName ?? 'Choose the Excel or CSV file'}
                                </span>
                                <span className="block text-muted-foreground">
                                    {fileName
                                        ? 'Tap to choose a different file.'
                                        : 'Laid out like learners.xlsx.'}
                                </span>
                            </span>
                            <input
                                type="file"
                                name="file"
                                accept=".xlsx,.csv,text/csv"
                                className="sr-only"
                                onChange={(event) =>
                                    setFileName(
                                        event.target.files?.[0]?.name ?? null,
                                    )
                                }
                            />
                        </label>
                        <InputError message={e.file} />

                        {rowErrors.length > 0 && (
                            <div className="grid gap-2 rounded-xl border border-coral bg-coral-soft/40 px-4 py-3 text-sm">
                                <p className="font-medium">
                                    Nothing was added yet. Fix these rows and
                                    upload the file again:
                                </p>
                                <ul className="grid list-disc gap-1 pl-5">
                                    {rowErrors.map((message) => (
                                        <li key={message}>{message}</li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing || fileName === null}
                            className="justify-self-start"
                        >
                            {processing && <Spinner />}
                            Add the learners
                        </Button>
                    </>
                );
            }}
        </Form>
    );
}

function ParentRow({ p }: { p: Parent }) {
    return (
        <li className="flex flex-col gap-3 border-b border-border px-5 py-3 last:border-b-0 sm:flex-row sm:items-center">
            <div className="min-w-0 flex-1">
                <p className="font-medium">
                    {p.student_id ? (
                        <Link
                            href={show(p.student_id)}
                            className="hover:underline"
                        >
                            {p.child}
                        </Link>
                    ) : (
                        p.child
                    )}
                    {p.class && (
                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                            {p.class}
                        </span>
                    )}
                </p>
                <p className="text-sm text-muted-foreground">
                    {p.parent}
                    {p.phone && ` · ${p.phone}`}
                </p>
            </div>
            {p.status === 'checked' ? (
                <span className="inline-flex items-center gap-1.5 text-sm text-leaf">
                    <CheckCircle2 className="size-4" /> Details checked
                    {p.checked_at && ` ${shortDate(p.checked_at)}`}
                </span>
            ) : (
                <div className="flex items-center gap-3">
                    {p.sent_at && (
                        <span className="text-sm text-muted-foreground">
                            Sent {shortDate(p.sent_at)}
                        </span>
                    )}
                    <Button
                        size="sm"
                        variant={p.sent_at ? 'outline' : 'default'}
                        asChild
                        className={cn(
                            !p.phone && 'pointer-events-none opacity-50',
                        )}
                    >
                        <a
                            href={send.url(p.id)}
                            target="_blank"
                            rel="noreferrer"
                            onClick={() =>
                                // The list shows it as sent once WhatsApp opens.
                                window.setTimeout(
                                    () => router.reload({ only: ['parents'] }),
                                    1500,
                                )
                            }
                        >
                            <MessageCircle />
                            {p.sent_at ? 'Send again' : 'Send on WhatsApp'}
                        </a>
                    </Button>
                </div>
            )}
        </li>
    );
}

ImportLearners.layout = {
    breadcrumbs: [
        { title: 'Students', href: index() },
        { title: 'Add from Excel', href: importMethod() },
    ],
};
