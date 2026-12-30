import { JoiningFeeCheckbox } from '@/components/fees/joining-fee';
import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import {
    CheckCircle2,
    ChevronRight,
    Bell,
    CalendarClock,
    FileCheck2,
    Copy,
    ExternalLink,
    FileText,
    ImageIcon,
    MessageCircle,
    Phone,
    Settings2,
    XCircle,
} from 'lucide-react';
import type { Upload } from '@/components/applications/document-uploads';
import ClassPicker from '@/components/class-picker';
import type { PlacementGrade } from '@/components/class-picker';
import EmptyState from '@/components/empty-state';
import Field from '@/components/field';
import FormDialog from '@/components/form-dialog';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn, formatDay } from '@/lib/utils';
import {
    accept,
    decline,
    documents as askForDocuments,
    form as formPage,
    index,
    office,
    settings,
} from '@/routes/applications';
import { classes as setupClasses } from '@/routes/setup';
import type { Option } from '@/types';

export type Application = {
    id: number;
    reference: string;
    full_name: string;
    date_of_birth: string | null;
    gender: string | null;
    grade: { id: number; name: string } | null;
    previous_school: string | null;
    guardian_name: string;
    guardian_phone: string;
    /** Null when the parent's numbers take calls and SMS only. */
    whatsapp_phone: string | null;
    guardian_email: string | null;
    guardian_relationship: string | null;
    address: string | null;
    message: string | null;
    received_at: string;
    decided_at: string | null;
    decided_by: string | null;
    decline_reason: string | null;
    student_url: string | null;
    whatsapp_url: string | null;
    remind_url: string | null;
    link: string | null;
    steps_done: number;
    steps_total: number;
    saved_at: string;
    reminded_at: string | null;
    documents_received: string[];
    /** Photos or PDFs the parent sent, by document. */
    uploads: Upload[];
    documents_requested_at: string | null;
    documents_whatsapp_url: string | null;
    office_notes: string | null;
    url: string;
    answers: {
        key: string;
        title: string;
        rows: { label: string; value: string }[];
    }[];
};

type Props = {
    status: 'pending' | 'documents' | 'draft' | 'accepted' | 'declined';
    statuses: Option[];
    counts: Record<string, number>;
    applications: Application[];
    documents: string[];
    placements: PlacementGrade[];
    nextAdmissionNumber: string;
    acceptsApplications: boolean;
    isOpen: boolean;
    applicationsState:
        | 'open'
        | 'not_public'
        | 'switched_off'
        | 'not_yet'
        | 'closed';
    window: {
        open_on: string | null;
        close_on: string | null;
        closed_note: string | null;
    };
    applyUrl: string;
};

const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

export const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

export function age(dateOfBirth: string | null): string | null {
    if (!dateOfBirth) {
        return null;
    }

    const born = new Date(`${dateOfBirth}T00:00:00`);
    const now = new Date();
    let years = now.getFullYear() - born.getFullYear();

    if (
        now.getMonth() < born.getMonth() ||
        (now.getMonth() === born.getMonth() && now.getDate() < born.getDate())
    ) {
        years--;
    }

    return `${years} years old`;
}

export default function Applications({
    status,
    statuses,
    counts,
    applications,
    documents,
    acceptsApplications,
    isOpen,
    applicationsState,
    window: dates,
    applyUrl,
}: Props) {
    const [copied, copy] = useClipboard();
    // New applications and saved drafts appear without a refresh.
    usePoll(15000, { only: ['applications', 'counts'] });

    return (
        <>
            <Head title="Applications" />
            <PageBody>
                <PageHeader
                    title="Applications"
                    description="Parents apply from your school page. Accept a child into a class to admit them and create the parent’s account, or decline with a short reason."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={formPage()}>
                                <Settings2 /> Edit the form
                            </Link>
                        </Button>
                    }
                />

                <section className="flex flex-col gap-3 rounded-2xl border border-border bg-card px-5 py-4 sm:flex-row sm:items-center">
                    <div className="min-w-0 flex-1 text-sm">
                        <p className="font-medium">
                            {
                                {
                                    open: dates.close_on
                                        ? `Parents can apply online until ${formatDay(dates.close_on)}`
                                        : 'Parents can apply online',
                                    not_public:
                                        'Applications open once your school page is public',
                                    switched_off:
                                        'Online applications are switched off',
                                    not_yet: `Applications open on ${dates.open_on ? formatDay(dates.open_on) : ''}`,
                                    closed: `Applications closed on ${dates.close_on ? formatDay(dates.close_on) : ''}`,
                                }[applicationsState]
                            }
                        </p>
                        <p className="truncate font-mono text-[13px] text-muted-foreground">
                            {applyUrl.replace(/^https?:\/\//, '')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {isOpen && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => void copy(applyUrl)}
                            >
                                <Copy />
                                {copied ? 'Copied' : 'Copy link'}
                            </Button>
                        )}
                        <ApplicationDates dates={dates} />
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={acceptsApplications}
                                onChange={(e) =>
                                    router.put(
                                        settings.url(),
                                        {
                                            accepts_applications:
                                                e.target.checked,
                                        },
                                        { preserveScroll: true },
                                    )
                                }
                                className="size-4 accent-[var(--primary)]"
                            />
                            Take applications
                        </label>
                    </div>
                </section>

                <div
                    role="tablist"
                    aria-label="Status"
                    className="flex gap-2 overflow-x-auto"
                >
                    {statuses.map((s) => (
                        <Link
                            key={s.value}
                            role="tab"
                            aria-selected={status === s.value}
                            href={index({ query: { status: s.value } })}
                            preserveScroll
                            className={cn(
                                'shrink-0 rounded-full border px-4 py-2 text-sm font-medium transition',
                                status === s.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card hover:bg-muted',
                            )}
                        >
                            {s.label}
                            <span className="ml-1.5 tabular-nums opacity-70">
                                {counts[s.value] ?? 0}
                            </span>
                        </Link>
                    ))}
                </div>

                {applications.length === 0 ? (
                    <EmptyState
                        title={
                            status === 'pending'
                                ? 'No new applications'
                                : status === 'documents'
                                  ? 'Nobody owes you documents'
                                  : status === 'draft'
                                    ? 'No unfinished applications'
                                    : status === 'accepted'
                                      ? 'None accepted yet'
                                      : 'None declined'
                        }
                        description={
                            status === 'pending'
                                ? 'When a parent applies from your school page, it appears here.'
                                : status === 'documents'
                                  ? 'When you ask a parent for missing documents, the application waits here until you decide.'
                                  : status === 'draft'
                                    ? 'Parents who start the form but haven’t sent it yet show here, so you can remind them.'
                                    : undefined
                        }
                    />
                ) : (
                    <ul className="grid gap-2">
                        {applications.map((application) => (
                            <ApplicationRow
                                key={application.id}
                                application={application}
                                documents={documents}
                            />
                        ))}
                    </ul>
                )}
            </PageBody>
        </>
    );
}

/** One application in the list: tap anywhere to open it. */
function ApplicationRow({
    application: a,
    documents,
}: {
    application: Application;
    documents: string[];
}) {
    const missing = documents.filter((d) => !a.documents_received.includes(d));
    const facts = [
        a.grade ? `For ${a.grade.name}` : null,
        age(a.date_of_birth),
    ].filter(Boolean);
    const note = a.remind_url
        ? `${a.steps_done} of ${a.steps_total} steps · last saved ${formatDate(a.saved_at)}`
        : a.decided_at
          ? `${a.student_url ? 'Admitted' : 'Declined'} ${formatDate(a.decided_at)}`
          : `Received ${formatDate(a.received_at)}`;

    return (
        <li>
            <Link
                href={a.url}
                className="flex items-center gap-4 rounded-2xl border border-border bg-card px-5 py-4 transition-colors hover:border-primary/40 hover:bg-accent/40"
            >
                <span className="min-w-0 flex-1">
                    <span className="block font-display text-lg font-semibold">
                        {a.full_name}
                    </span>
                    <span className="block text-sm text-muted-foreground">
                        {[
                            ...facts,
                            `${a.guardian_name}${a.guardian_relationship ? ` (${a.guardian_relationship.toLowerCase()})` : ''}`,
                        ].join(' · ')}
                    </span>
                </span>
                <span className="hidden shrink-0 text-right text-sm sm:block">
                    <span className="block text-muted-foreground">{note}</span>
                    {!a.remind_url &&
                        !a.decline_reason &&
                        missing.length > 0 && (
                            <span className="block text-xs font-medium text-[color-mix(in_oklch,var(--sun)_55%,var(--ink))]">
                                {missing.length === 1
                                    ? '1 document missing'
                                    : `${missing.length} documents missing`}
                            </span>
                        )}
                </span>
                <ChevronRight className="size-5 shrink-0 text-muted-foreground" />
            </Link>
        </li>
    );
}

/** The parent's name and how to reach them. */
export function ParentContact({
    application: a,
}: {
    application: Application;
}) {
    return (
        <div className="text-sm">
            <p className="font-medium">
                {a.guardian_name}
                {a.guardian_relationship && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        · {a.guardian_relationship}
                    </span>
                )}
            </p>
            <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                <a
                    href={`tel:${a.guardian_phone}`}
                    className="inline-flex items-center gap-1 hover:underline"
                >
                    <Phone className="size-3.5 text-muted-foreground" />
                    {a.guardian_phone}
                </a>
                <span className="text-xs text-muted-foreground">
                    {a.whatsapp_phone === null
                        ? 'calls and SMS only'
                        : a.whatsapp_phone === a.guardian_phone
                          ? 'on WhatsApp'
                          : `WhatsApp ${a.whatsapp_phone}`}
                </span>
                {a.guardian_email && (
                    <a
                        href={`mailto:${a.guardian_email}`}
                        className="hover:underline"
                    >
                        {a.guardian_email}
                    </a>
                )}
            </p>
            {a.address && (
                <p className="mt-1 text-muted-foreground">{a.address}</p>
            )}
        </div>
    );
}

/** What the office can do next with an application. */
export function ApplicationActions({
    application: a,
    documents,
    placements,
    nextAdmissionNumber,
}: {
    application: Application;
    documents: string[];
    placements: PlacementGrade[];
    nextAdmissionNumber: string;
}) {
    if (a.remind_url) {
        return <DraftActions application={a} />;
    }

    if (a.decided_at === null) {
        return (
            <>
                <AcceptDialog
                    application={a}
                    placements={placements}
                    nextAdmissionNumber={nextAdmissionNumber}
                    missing={documents.filter(
                        (d) => !a.documents_received.includes(d),
                    )}
                />
                <DeclineDialog application={a} />
            </>
        );
    }

    return (
        <>
            <p className="flex min-w-0 flex-1 items-center gap-1.5 text-sm text-muted-foreground">
                {a.student_url ? (
                    <CheckCircle2 className="size-4 text-leaf" />
                ) : (
                    <XCircle className="size-4" />
                )}
                {a.student_url ? 'Admitted' : 'Declined'}
                {a.decided_by && ` by ${a.decided_by}`} on{' '}
                {formatDate(a.decided_at)}
                {a.decline_reason && `: ${a.decline_reason}`}
            </p>
            {a.student_url && (
                <Button variant="ghost" size="sm" asChild>
                    <Link href={a.student_url}>
                        Open learner <ExternalLink />
                    </Link>
                </Button>
            )}
            {a.whatsapp_url ? (
                <Button variant="outline" size="sm" asChild>
                    <a href={a.whatsapp_url} target="_blank" rel="noreferrer">
                        <MessageCircle /> Tell the parent
                    </a>
                </Button>
            ) : (
                a.whatsapp_phone === null && (
                    <Button variant="outline" size="sm" asChild>
                        <a href={`tel:${a.guardian_phone}`}>
                            <Phone /> Call the parent
                        </a>
                    </Button>
                )
            )}
        </>
    );
}

/** Every answer on the form, section by section. */
export function AllAnswers({ answers }: { answers: Application['answers'] }) {
    return (
        <div className="grid gap-4 md:grid-cols-2">
            {answers.map((section) => (
                <div
                    key={section.key}
                    className={cn(
                        'rounded-xl border p-3',
                        section.key === 'health'
                            ? 'border-coral/40 bg-coral-soft/40'
                            : 'border-border',
                    )}
                >
                    <p className="mb-2 text-sm font-semibold">
                        {section.title}
                    </p>
                    <dl className="grid gap-1.5 text-sm">
                        {section.rows.map((r) => (
                            <div key={r.label}>
                                <dt className="text-xs text-muted-foreground">
                                    {r.label}
                                </dt>
                                <dd className="whitespace-pre-line">
                                    {r.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
            ))}
        </div>
    );
}

/**
 * Office use only: which documents have arrived, the office's own notes,
 * and a WhatsApp message asking the parent for whatever is missing.
 */
export function OfficePanel({
    application: a,
    documents,
}: {
    application: Application;
    documents: string[];
}) {
    const [received, setReceived] = useState(a.documents_received);
    const [notes, setNotes] = useState(a.office_notes ?? '');
    const [savingNotes, setSavingNotes] = useState(false);
    // Documents the school has since renamed or removed stay ticked here.
    const list = [
        ...documents,
        ...received.filter((d) => !documents.includes(d)),
    ];
    const missing = documents.filter((d) => !received.includes(d));

    const toggle = (doc: string, on: boolean) => {
        const next = on
            ? [...received, doc]
            : received.filter((d) => d !== doc);
        setReceived(next);
        router.put(
            office.url(a.id),
            { documents_received: next },
            { preserveScroll: true },
        );
    };

    const saveNotes = () =>
        router.put(
            office.url(a.id),
            { office_notes: notes },
            {
                preserveScroll: true,
                onStart: () => setSavingNotes(true),
                onFinish: () => setSavingNotes(false),
            },
        );

    const ask = () => {
        if (a.documents_whatsapp_url) {
            window.open(a.documents_whatsapp_url, '_blank', 'noreferrer');
        } else if (a.whatsapp_phone === null) {
            window.location.href = `tel:${a.guardian_phone}`;
        }

        router.put(askForDocuments.url(a.id), {}, { preserveScroll: true });
    };

    return (
        <section className="grid gap-4 border-t border-border px-5 py-4 md:grid-cols-2">
            <div className="grid content-start gap-2">
                <p className="text-sm font-semibold">
                    Documents{' '}
                    <span className="font-normal text-muted-foreground">
                        · office use
                    </span>
                </p>
                {list.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Your form doesn’t list any documents.{' '}
                        <Link
                            href={formPage()}
                            className="text-primary underline-offset-4 hover:underline"
                        >
                            Add some
                        </Link>
                        .
                    </p>
                ) : (
                    <ul className="grid gap-1.5 text-sm">
                        {list.map((doc) => (
                            <li key={doc}>
                                <label className="flex items-start gap-2">
                                    <input
                                        type="checkbox"
                                        checked={received.includes(doc)}
                                        onChange={(e) =>
                                            toggle(doc, e.target.checked)
                                        }
                                        className="mt-0.5 size-4 accent-[var(--primary)]"
                                    />
                                    {doc}
                                </label>
                                {a.uploads
                                    .filter((u) => u.document === doc)
                                    .map((u, i) => (
                                        <a
                                            key={u.id}
                                            href={u.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="ml-6 flex items-center gap-1.5 text-xs text-primary underline-offset-4 hover:underline"
                                        >
                                            {u.is_image ? (
                                                <ImageIcon className="size-3.5" />
                                            ) : (
                                                <FileText className="size-3.5" />
                                            )}
                                            Open {u.is_image ? 'photo' : 'PDF'}
                                            {a.uploads.filter(
                                                (x) => x.document === doc,
                                            ).length > 1 && ` ${i + 1}`}
                                        </a>
                                    ))}
                            </li>
                        ))}
                    </ul>
                )}
                {missing.length > 0 ? (
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={ask}
                            disabled={
                                !a.documents_whatsapp_url &&
                                a.whatsapp_phone !== null
                            }
                        >
                            {a.whatsapp_phone === null ? (
                                <Phone />
                            ) : (
                                <MessageCircle />
                            )}
                            {a.whatsapp_phone === null
                                ? 'Call to ask for documents'
                                : a.documents_requested_at
                                  ? 'Remind about documents'
                                  : 'Ask for documents on WhatsApp'}
                        </Button>
                        {a.documents_requested_at && (
                            <span className="text-xs text-muted-foreground">
                                Asked {formatDate(a.documents_requested_at)}
                            </span>
                        )}
                    </div>
                ) : (
                    list.length > 0 && (
                        <p className="mt-1 flex items-center gap-1.5 text-sm text-leaf">
                            <FileCheck2 className="size-4" /> Every document is
                            in.
                        </p>
                    )
                )}
            </div>
            <div className="grid content-start gap-2">
                <label
                    htmlFor={`notes-${a.id}`}
                    className="text-sm font-semibold"
                >
                    Office notes{' '}
                    <span className="font-normal text-muted-foreground">
                        · parents don’t see these
                    </span>
                </label>
                <textarea
                    id={`notes-${a.id}`}
                    value={notes}
                    maxLength={2000}
                    placeholder="E.g. Interview on Friday at 10:00. Paid the application fee."
                    onChange={(e) => setNotes(e.target.value)}
                    className={textareaClass}
                />
                {notes !== (a.office_notes ?? '') && (
                    <Button
                        size="sm"
                        variant="outline"
                        className="justify-self-start"
                        onClick={saveNotes}
                        disabled={savingNotes}
                    >
                        Save notes
                    </Button>
                )}
            </div>
        </section>
    );
}

/** An application the parent hasn't sent yet: how far they got, and a nudge. */
export function DraftActions({ application: a }: { application: Application }) {
    const ratio = a.steps_total ? a.steps_done / a.steps_total : 0;

    return (
        <>
            <div className="flex min-w-0 flex-1 items-center gap-3 text-sm text-muted-foreground">
                <span className="h-1.5 w-24 shrink-0 overflow-hidden rounded-full bg-muted">
                    <span
                        className="block h-full rounded-full bg-primary"
                        style={{ width: `${ratio * 100}%` }}
                    />
                </span>
                <span className="tabular-nums">
                    {a.steps_done} of {a.steps_total} steps
                </span>
                {a.reminded_at && (
                    <span>· reminded {formatDate(a.reminded_at)}</span>
                )}
            </div>
            {a.whatsapp_phone === null ? (
                <Button size="sm" asChild>
                    <a href={`tel:${a.guardian_phone}`}>
                        <Phone /> Call to remind
                    </a>
                </Button>
            ) : (
                <Button size="sm" asChild>
                    <a
                        href={a.remind_url ?? '#'}
                        target="_blank"
                        rel="noreferrer"
                        onClick={() =>
                            window.setTimeout(() => router.reload(), 1500)
                        }
                    >
                        <Bell /> Remind on WhatsApp
                    </a>
                </Button>
            )}
        </>
    );
}

export function AcceptDialog({
    application,
    placements,
    nextAdmissionNumber,
    missing,
}: {
    application: Application;
    placements: PlacementGrade[];
    nextAdmissionNumber: string;
    /** Documents not ticked off yet. Admitting is still allowed. */
    missing: string[];
}) {
    return (
        <FormDialog
            trigger={
                <Button size="sm">
                    <CheckCircle2 /> Accept
                </Button>
            }
            title={`Admit ${application.full_name}`}
            description={`Choose the grade and class they join. This creates ${application.guardian_name}’s account on their WhatsApp number; then send them the good news.`}
            form={accept.form(application.id)}
            submitLabel="Admit"
            wide
        >
            {(e) =>
                placements.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        There are no classes for this year yet.{' '}
                        <Link
                            href={setupClasses()}
                            className="text-primary underline-offset-4 hover:underline"
                        >
                            Add classes first
                        </Link>
                        .
                    </p>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {missing.length > 0 && (
                            <div className="rounded-xl bg-sun-soft px-3 py-2 text-sm sm:col-span-2">
                                <p className="font-medium">
                                    Still missing: {missing.join(', ')}
                                </p>
                                <p className="text-muted-foreground">
                                    You can admit now and keep ticking them off
                                    on the Accepted tab.
                                </p>
                            </div>
                        )}
                        {application.grade && (
                            <p className="rounded-xl bg-sky-soft px-3 py-2 text-sm sm:col-span-2">
                                Applied for{' '}
                                <span className="font-medium">
                                    {application.grade.name}
                                </span>
                                .
                            </p>
                        )}
                        <ClassPicker
                            grades={placements}
                            idPrefix={`accept-${application.id}`}
                            defaultGradeId={application.grade?.id}
                            error={e.classroom_id}
                            required
                        />
                        <Field
                            label="Admission number"
                            htmlFor={`admission_number-${application.id}`}
                            error={e.admission_number}
                            hint="Suggested from your last learner. Change it if you number differently."
                            className="sm:col-span-2"
                        >
                            <Input
                                id={`admission_number-${application.id}`}
                                name="admission_number"
                                required
                                defaultValue={nextAdmissionNumber}
                                className="sm:max-w-56"
                            />
                        </Field>
                        <JoiningFeeCheckbox defaultChecked />
                    </div>
                )
            }
        </FormDialog>
    );
}

export function DeclineDialog({ application }: { application: Application }) {
    return (
        <FormDialog
            trigger={
                <Button variant="ghost" size="sm">
                    Decline
                </Button>
            }
            title={`Decline ${application.full_name}?`}
            description="You can send the parent a WhatsApp message afterwards from the Declined list."
            form={decline.form(application.id)}
            submitLabel="Decline"
        >
            {(e) => (
                <Field
                    label="Reason"
                    htmlFor={`decline_reason-${application.id}`}
                    error={e.decline_reason}
                    optional
                    hint="Included in the WhatsApp message, e.g. “Grade 4 is full this year.”"
                >
                    <textarea
                        id={`decline_reason-${application.id}`}
                        name="decline_reason"
                        maxLength={500}
                        className={textareaClass}
                    />
                </Field>
            )}
        </FormDialog>
    );
}

Applications.layout = {
    breadcrumbs: [{ title: 'Applications', href: index() }],
};

/**
 * Optional dates for taking applications. With none, parents can apply all
 * year while "Take applications" is on.
 */
function ApplicationDates({ dates }: { dates: Props['window'] }) {
    return (
        <FormDialog
            trigger={
                <Button variant="outline" size="sm">
                    <CalendarClock />
                    {dates.open_on || dates.close_on ? 'Dates' : 'Set dates'}
                </Button>
            }
            title="When you take applications"
            description="Leave both dates empty to take applications all year. Parents who already started can still finish and send after the closing date."
            form={settings.form()}
        >
            {(e) => (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Opening date"
                        htmlFor="applications_open_on"
                        error={e.applications_open_on}
                        optional
                    >
                        <Input
                            id="applications_open_on"
                            name="applications_open_on"
                            type="date"
                            defaultValue={dates.open_on ?? ''}
                        />
                    </Field>
                    <Field
                        label="Closing date"
                        htmlFor="applications_close_on"
                        error={e.applications_close_on}
                        hint="Parents can apply until the end of this day."
                        optional
                    >
                        <Input
                            id="applications_close_on"
                            name="applications_close_on"
                            type="date"
                            defaultValue={dates.close_on ?? ''}
                        />
                    </Field>
                    <Field
                        label="Note for parents while applications are closed"
                        htmlFor="applications_closed_note"
                        error={e.applications_closed_note}
                        className="sm:col-span-2"
                        optional
                    >
                        <textarea
                            id="applications_closed_note"
                            name="applications_closed_note"
                            maxLength={300}
                            defaultValue={dates.closed_note ?? ''}
                            placeholder="Applications for 2028 open in August. Ask at the office for the waiting list."
                            className={textareaClass}
                        />
                    </Field>
                </div>
            )}
        </FormDialog>
    );
}
