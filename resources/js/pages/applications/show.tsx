import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { PlacementGrade } from '@/components/class-picker';
import { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    AllAnswers,
    ApplicationActions,
    OfficePanel,
    ParentContact,
    age,
    formatDate,
} from '@/pages/applications/index';
import type { Application } from '@/pages/applications/index';
import { index } from '@/routes/applications';

type Props = {
    application: Application;
    status: 'pending' | 'documents' | 'draft' | 'accepted' | 'declined';
    statusLabel: string;
    documents: string[];
    placements: PlacementGrade[];
    nextAdmissionNumber: string;
    backUrl: string;
};

const tone: Record<Props['status'], string> = {
    pending: 'bg-sky-soft text-foreground',
    documents: 'bg-sun-soft text-foreground',
    draft: 'bg-muted text-muted-foreground',
    accepted: 'bg-leaf/15 text-leaf',
    declined: 'bg-muted text-muted-foreground',
};

export default function ApplicationShow({
    application: a,
    status,
    statusLabel,
    documents,
    placements,
    nextAdmissionNumber,
    backUrl,
}: Props) {
    const facts = [
        a.grade ? `For ${a.grade.name}` : null,
        age(a.date_of_birth),
        a.gender,
        a.previous_school ? `from ${a.previous_school}` : null,
    ].filter(Boolean);

    return (
        <>
            <Head title={`${a.full_name}: application`} />
            <PageBody>
                <div>
                    <Button variant="ghost" size="sm" asChild className="-ml-2">
                        <Link href={backUrl}>
                            <ArrowLeft /> Applications
                        </Link>
                    </Button>
                </div>

                {/* Who, and what to do next */}
                <section className="overflow-hidden rounded-3xl border border-border bg-card">
                    <div className="px-5 py-5 sm:px-6">
                        <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            <span
                                className={cn(
                                    'rounded-full px-2.5 py-0.5 font-medium',
                                    tone[status],
                                )}
                            >
                                {statusLabel}
                            </span>
                            {a.reference} ·{' '}
                            {status === 'draft'
                                ? `last saved ${formatDate(a.saved_at)}`
                                : `received ${formatDate(a.received_at)}`}
                        </p>
                        <h1 className="mt-2 font-display text-3xl font-semibold tracking-tight">
                            {a.full_name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {facts.join(' · ')}
                        </p>
                        {status === 'draft' && (
                            <p className="mt-3 rounded-xl bg-muted/60 px-3 py-2 text-sm">
                                The parent hasn’t sent this yet, so you can’t
                                accept it. Below is what they’ve filled in so
                                far; remind them to finish.
                            </p>
                        )}
                        {a.message && (
                            <p className="mt-3 rounded-xl bg-muted/60 px-3 py-2 text-sm whitespace-pre-line">
                                {a.message}
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2 border-t border-border bg-muted/30 px-5 py-3 sm:px-6">
                        <ApplicationActions
                            application={a}
                            documents={documents}
                            placements={placements}
                            nextAdmissionNumber={nextAdmissionNumber}
                        />
                    </div>
                </section>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <section className="grid gap-3">
                        <h2 className="font-display text-xl font-semibold">
                            {status === 'draft' ? 'Answers so far' : 'The form'}
                        </h2>
                        {a.answers.length > 0 ? (
                            <AllAnswers answers={a.answers} />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Nothing filled in yet.
                            </p>
                        )}
                    </section>

                    <aside className="grid gap-4 lg:sticky lg:top-4">
                        <section className="rounded-2xl border border-border bg-card p-5">
                            <h2 className="mb-2 text-sm font-semibold">
                                Parent
                            </h2>
                            <ParentContact application={a} />
                        </section>
                        {status !== 'draft' && status !== 'declined' ? (
                            <div className="overflow-hidden rounded-2xl border border-border bg-card [&>section]:border-t-0 [&>section]:md:grid-cols-1">
                                <OfficePanel
                                    application={a}
                                    documents={documents}
                                />
                            </div>
                        ) : (
                            a.office_notes && (
                                <p className="rounded-2xl border border-border bg-card p-5 text-sm whitespace-pre-line">
                                    <span className="text-muted-foreground">
                                        Office notes:{' '}
                                    </span>
                                    {a.office_notes}
                                </p>
                            )
                        )}
                    </aside>
                </div>
            </PageBody>
        </>
    );
}

ApplicationShow.layout = {
    breadcrumbs: [{ title: 'Applications', href: index() }],
};
