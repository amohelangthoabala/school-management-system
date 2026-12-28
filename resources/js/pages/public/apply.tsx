import { Form, Head, Link } from '@inertiajs/react';
import { ArrowRight, Check, Clock, FileText, Link2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { AdmissionFields } from '@/components/admission-field';
import type { AdmissionField } from '@/components/admission-field';
import PublicSchoolHeader from '@/components/public-school-header';
import type { PublicBrand } from '@/components/public-school-header';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { savedApplications } from '@/lib/saved-applications';
import { formatDay } from '@/lib/utils';
import type { ApplicationWindow } from '@/lib/utils';
import type { SavedApplication } from '@/lib/saved-applications';
import { publicMethod as schoolPage } from '@/routes/schools';
import { show, start } from '@/routes/schools/apply';
import type { Option } from '@/types';

type Props = {
    school: PublicBrand & { phone: string | null };
    open: boolean;
    window: ApplicationWindow;
    intro: string | null;
    steps: { key: string; title: string }[];
    fields: AdmissionField[];
    options: Record<string, Option[]>;
    documents: string[];
};

export default function Apply({
    school,
    open,
    window: applicationWindow,
    intro,
    steps,
    fields,
    options,
    documents,
}: Props) {
    const [saved, setSaved] = useState<SavedApplication[]>([]);
    // Who is applying (and anyone applying with them) first, then the child.
    const isParent = (key: string) =>
        key.startsWith('guardian') || key === 'has_second_parent';
    const aboutYou = fields.filter((f) => isParent(f.key));
    const aboutChild = fields.filter((f) => !isParent(f.key));

    useEffect(() => setSaved(savedApplications(school.slug)), [school.slug]);

    return (
        <>
            <Head title={`Apply: ${school.name}`} />
            <div className="flex min-h-svh flex-col bg-background">
                <PublicSchoolHeader
                    school={school}
                    subtitle="Application for your child"
                />

                <main className="mx-auto w-full max-w-2xl flex-1 px-4 py-10 sm:px-6">
                    <h1 className="font-display text-3xl font-semibold tracking-tight">
                        Apply for your child
                    </h1>
                    {open && applicationWindow.close_on && (
                        <p className="mt-2 text-sm text-muted-foreground">
                            Applications close on{' '}
                            <span className="font-medium text-foreground">
                                {formatDay(applicationWindow.close_on)}
                            </span>
                            .
                        </p>
                    )}

                    {saved.length > 0 && (
                        <section className="mt-6 grid gap-2 rounded-2xl border border-highlight bg-highlight/10 p-4">
                            <p className="font-medium">
                                Carry on where you left off
                            </p>
                            {saved.map((a) => (
                                <Button
                                    key={a.token}
                                    asChild
                                    variant="outline"
                                    className="justify-between bg-card"
                                >
                                    <Link href={show([school.slug, a.token])}>
                                        Application for {a.child}
                                        <ArrowRight />
                                    </Link>
                                </Button>
                            ))}
                        </section>
                    )}

                    {!open ? (
                        <div className="mt-6 rounded-2xl border border-border bg-card p-6">
                            <p className="font-medium">
                                {applicationWindow.state === 'not_yet' &&
                                applicationWindow.open_on
                                    ? `Applications open on ${formatDay(applicationWindow.open_on)}.`
                                    : `${school.name} isn’t taking applications online right now.`}
                            </p>
                            {applicationWindow.closed_note && (
                                <p className="mt-2 whitespace-pre-line">
                                    {applicationWindow.closed_note}
                                </p>
                            )}
                            <p className="mt-2 text-sm text-muted-foreground">
                                {school.phone
                                    ? `Please call the school on ${school.phone} to ask about places.`
                                    : 'Please contact the school to ask about places.'}
                            </p>
                            <Button variant="outline" className="mt-5" asChild>
                                <Link href={schoolPage(school.slug)}>
                                    Back to the school page
                                </Link>
                            </Button>
                        </div>
                    ) : (
                        <>
                            {intro && (
                                <p className="mt-3 whitespace-pre-line">
                                    {intro}
                                </p>
                            )}

                            <section className="mt-6 grid gap-4 rounded-2xl border border-border bg-card p-5 sm:grid-cols-2">
                                <div>
                                    <p className="font-medium">
                                        What the form asks
                                    </p>
                                    <ol className="mt-2 grid gap-1.5 text-sm">
                                        {steps.map((s, i) => (
                                            <li
                                                key={s.key}
                                                className="flex items-center gap-2"
                                            >
                                                <span className="grid size-5 shrink-0 place-items-center rounded-full bg-accent text-[11px] font-semibold text-primary">
                                                    {i + 1}
                                                </span>
                                                {s.title}
                                            </li>
                                        ))}
                                    </ol>
                                </div>
                                <ul className="grid content-start gap-2 text-sm text-muted-foreground">
                                    <li className="flex gap-2">
                                        <Clock className="mt-0.5 size-4 shrink-0 text-primary" />
                                        About 15 minutes. Have your child’s
                                        birth certificate and last school report
                                        nearby for the details.
                                    </li>
                                    <li className="flex gap-2">
                                        <Link2 className="mt-0.5 size-4 shrink-0 text-primary" />
                                        You get a private link, so you can stop
                                        and finish later on any phone.
                                    </li>
                                    <li className="flex gap-2">
                                        <Check className="mt-0.5 size-4 shrink-0 text-primary" />
                                        Only {school.name} sees your answers.
                                    </li>
                                </ul>
                                {documents.length > 0 && (
                                    <div className="border-t border-border pt-4 sm:col-span-2">
                                        <p className="flex items-center gap-2 font-medium">
                                            <FileText className="size-4 text-primary" />
                                            Documents to bring to the school
                                        </p>
                                        <ul className="mt-2 grid list-disc gap-1 pl-10 text-sm sm:grid-cols-2">
                                            {documents.map((d) => (
                                                <li key={d}>{d}</li>
                                            ))}
                                        </ul>
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            You don’t need them to apply. The
                                            school will tell you when to bring
                                            them.
                                        </p>
                                    </div>
                                )}
                            </section>

                            <h2 className="mt-8 font-display text-xl font-semibold">
                                Let’s start
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                One application per child.
                            </p>

                            <Form
                                {...start.form(school.slug)}
                                className="mt-4 grid gap-4 rounded-2xl border border-border bg-card p-5 sm:grid-cols-2"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        {/* Left empty by people; bots fill it in. */}
                                        <input
                                            type="text"
                                            name="website"
                                            tabIndex={-1}
                                            autoComplete="off"
                                            aria-hidden="true"
                                            className="absolute -left-[9999px] size-px opacity-0"
                                        />
                                        {(
                                            [
                                                ['About you', aboutYou],
                                                ['Your child', aboutChild],
                                            ] as const
                                        ).map(([title, group]) => (
                                            <fieldset
                                                key={title}
                                                className="grid gap-4 sm:col-span-2 sm:grid-cols-2"
                                            >
                                                <legend className="mb-3 font-display text-lg font-semibold">
                                                    {title}
                                                </legend>
                                                <AdmissionFields
                                                    fields={group}
                                                    values={{}}
                                                    options={options}
                                                    errors={
                                                        errors as Record<
                                                            string,
                                                            string
                                                        >
                                                    }
                                                />
                                            </fieldset>
                                        ))}
                                        <div className="sm:col-span-2">
                                            <Button
                                                type="submit"
                                                size="lg"
                                                disabled={processing}
                                            >
                                                {processing && <Spinner />}
                                                Start the application
                                                <ArrowRight />
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </>
                    )}
                </main>
            </div>
        </>
    );
}
