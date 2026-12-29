import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, FileText, LogOut } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { schoolInitials } from '@/components/public-school-header';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';

type Item = {
    id: number;
    reference: string;
    child: string;
    school: { name: string; logo_url: string | null };
    status: 'pending' | 'documents' | 'accepted' | 'declined' | 'draft';
    status_label: string;
    submitted_at: string | null;
    decided_at: string | null;
    documents_total: number;
    documents_added: number;
    url: string;
    child_url: string | null;
};

type Props = {
    name: string;
    hasSchool: boolean;
    applications: Item[];
};

const tone: Record<Item['status'], string> = {
    pending: 'bg-sky-soft text-foreground',
    documents: 'bg-sun-soft text-foreground',
    draft: 'bg-muted text-muted-foreground',
    accepted: 'bg-leaf/15 text-leaf',
    declined: 'bg-muted text-muted-foreground',
};

const next: Record<Item['status'], string> = {
    pending: 'The school is looking at it.',
    documents: 'The school needs some documents.',
    draft: 'Not sent yet.',
    accepted: 'Admitted.',
    declined: 'Not admitted this time.',
};

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

/**
 * A parent's applications, once signed in. Each card opens the application
 * page, where they add documents and see the school's answer.
 */
export default function MyApplications({
    name,
    hasSchool,
    applications,
}: Props) {
    return (
        <>
            <Head title="Your applications" />
            <div className="min-h-svh bg-background">
                <header className="border-b border-border bg-card">
                    <div className="mx-auto flex max-w-2xl items-center justify-between gap-3 px-4 py-3">
                        <span className="flex items-center gap-2 font-display text-lg font-semibold">
                            <AppLogoIcon className="size-7 fill-primary" />
                            Leseli
                        </span>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.post(logout.url())}
                        >
                            <LogOut /> Sign out
                        </Button>
                    </div>
                </header>

                <main className="mx-auto grid max-w-2xl gap-5 px-4 py-8">
                    <div>
                        <h1 className="font-display text-3xl font-semibold tracking-tight">
                            Dumela {name.split(' ')[0]}
                        </h1>
                        <p className="mt-1 text-muted-foreground">
                            Your applications. Open one to add documents or see
                            what the school decided.
                        </p>
                    </div>

                    {hasSchool && (
                        <Button
                            variant="outline"
                            asChild
                            className="justify-self-start"
                        >
                            <Link href={dashboard()}>
                                Your children on Leseli <ArrowRight />
                            </Link>
                        </Button>
                    )}

                    {applications.length === 0 ? (
                        <p className="rounded-2xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
                            No applications yet.
                        </p>
                    ) : (
                        <ul className="grid gap-3">
                            {applications.map((a) => (
                                <li key={a.id}>
                                    <Card item={a} />
                                </li>
                            ))}
                        </ul>
                    )}
                </main>
            </div>
        </>
    );
}

function Card({ item: a }: { item: Item }) {
    const waiting = a.status === 'pending' || a.status === 'documents';

    return (
        <div className="grid gap-3 rounded-2xl border border-border bg-card p-5">
            <div className="flex items-start gap-3">
                <span className="grid size-11 shrink-0 place-items-center overflow-hidden rounded-xl bg-muted text-sm font-semibold">
                    {a.school.logo_url ? (
                        <img
                            src={a.school.logo_url}
                            alt=""
                            className="size-full object-contain"
                        />
                    ) : (
                        schoolInitials(a.school.name)
                    )}
                </span>
                <div className="min-w-0 flex-1">
                    <p className="font-display text-lg font-semibold">
                        {a.child}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {a.school.name} · {a.reference}
                    </p>
                </div>
                <span
                    className={cn(
                        'shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
                        tone[a.status],
                    )}
                >
                    {a.status_label}
                </span>
            </div>
            <p className="text-sm">
                {next[a.status]}{' '}
                <span className="text-muted-foreground">
                    {a.decided_at
                        ? `Decided ${formatDate(a.decided_at)}.`
                        : a.submitted_at
                          ? `Sent ${formatDate(a.submitted_at)}.`
                          : ''}
                </span>
            </p>
            {waiting && a.documents_total > 0 && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <FileText className="size-4" />
                    {a.documents_added} of {a.documents_total} documents added
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                {a.child_url && (
                    <Button asChild>
                        <Link href={a.child_url}>
                            {a.child.split(' ')[0]}’s page <ArrowRight />
                        </Link>
                    </Button>
                )}
                <Button variant={a.child_url ? 'outline' : 'default'} asChild>
                    <Link href={a.url}>
                        {waiting && a.documents_added < a.documents_total
                            ? 'Open and add documents'
                            : 'Open the application'}
                    </Link>
                </Button>
            </div>
        </div>
    );
}
