import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Save } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { AdmissionFields } from '@/components/admission-field';
import type { AdmissionStep } from '@/components/admission-field';
import InputError from '@/components/input-error';
import PublicSchoolHeader from '@/components/public-school-header';
import type { PublicBrand } from '@/components/public-school-header';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { rememberApplication } from '@/lib/saved-applications';
import { save, show, step as stepPage } from '@/routes/schools/apply';
import type { Option } from '@/types';

type Props = {
    school: PublicBrand & { phone: string | null };
    application: {
        existing: boolean;
        reference: string;
        token: string;
        child_first_name: string;
    };
    step: AdmissionStep;
    position: { index: number; total: number };
    previous: string | null;
    lastToDo: boolean;
    started: string[];
    values: Record<string, string>;
    options: Record<string, Option[]>;
};

export default function ApplicationStep({
    school,
    application,
    step,
    position,
    previous,
    lastToDo,
    started,
    values,
    options,
}: Props) {
    const first = (name?: string) => (name ?? '').trim().split(/\s+/)[0];
    const child = application.child_first_name;
    const folded = step.fields
        .filter((f) => started.includes(f.key) && (values[f.key] ?? '') !== '')
        .map((f) => f.key);

    // Speak to the parent, not about a form.
    const heading =
        step.key === 'parent' && values.guardian_name
            ? {
                  title: `Hello ${first(values.guardian_name)}`,
                  text: 'Please fill in the rest of your details.',
                  folded: 'Your details',
              }
            : step.key === 'second_parent' &&
                values.has_second_parent === 'yes' &&
                values.guardian2_name
              ? {
                    title: `Now a little about ${first(values.guardian2_name)}`,
                    text: step.description,
                    folded: `${first(values.guardian2_name)}’s details`,
                }
              : step.key === 'child'
                ? {
                      title: `Finishing ${child}’s details`,
                      text: step.description,
                      folded: application.existing
                          ? `${child}’s name`
                          : `${child}’s name and grade`,
                  }
                : {
                      title: step.title,
                      text: step.description,
                      folded: 'Already answered',
                  };

    const intent = useRef<HTMLInputElement>(null);
    const args = [school.slug, application.token] as const;

    useEffect(
        () =>
            rememberApplication(school.slug, {
                token: application.token,
                child: application.child_first_name,
            }),
        [school.slug, application.token, application.child_first_name],
    );

    return (
        <>
            <Head
                title={`${step.title}: ${application.existing ? `${child}’s details` : 'application'}`}
            />
            <div className="flex min-h-svh flex-col bg-background">
                <PublicSchoolHeader
                    school={school}
                    subtitle={
                        application.existing
                            ? `${child}’s details`
                            : `Application for ${child} · ${application.reference}`
                    }
                />

                <main className="mx-auto w-full max-w-2xl flex-1 px-4 py-8 sm:px-6">
                    <div className="flex items-center justify-between gap-3 text-sm">
                        <Link
                            href={show([...args])}
                            className="inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft className="size-4" /> All steps
                        </Link>
                        <span className="text-muted-foreground tabular-nums">
                            Step {position.index + 1} of {position.total}
                        </span>
                    </div>
                    <div className="mt-3 flex gap-1" aria-hidden="true">
                        {Array.from({ length: position.total }, (_, i) => (
                            <span
                                key={i}
                                className={
                                    i <= position.index
                                        ? 'h-1.5 flex-1 rounded-full bg-primary'
                                        : 'h-1.5 flex-1 rounded-full bg-muted'
                                }
                            />
                        ))}
                    </div>

                    <h1 className="mt-6 font-display text-3xl font-semibold tracking-tight">
                        {heading.title}
                    </h1>
                    <p className="mt-1 text-muted-foreground">{heading.text}</p>

                    <Form
                        {...save.form([...args, step.key])}
                        options={{ preserveScroll: false }}
                        className="mt-6 grid gap-6"
                    >
                        {({ processing, errors }) => {
                            const e = errors as Record<
                                string,
                                string | undefined
                            >;

                            return (
                                <>
                                    <input
                                        ref={intent}
                                        type="hidden"
                                        name="intent"
                                        defaultValue="continue"
                                    />
                                    <div className="grid gap-4 rounded-2xl border border-border bg-card p-5 sm:grid-cols-2">
                                        <AdmissionFields
                                            fields={step.fields}
                                            values={values}
                                            options={options}
                                            errors={e}
                                            folded={folded}
                                            foldedTitle={heading.folded}
                                        />
                                    </div>
                                    {Object.keys(e).length > 0 && (
                                        <InputError message="Some answers need another look (marked above)." />
                                    )}

                                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:items-center">
                                        {previous && (
                                            <Button variant="ghost" asChild>
                                                <Link
                                                    href={stepPage([
                                                        ...args,
                                                        previous,
                                                    ])}
                                                >
                                                    <ArrowLeft /> Back
                                                </Link>
                                            </Button>
                                        )}
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            formNoValidate
                                            disabled={processing}
                                            onClick={() => {
                                                if (intent.current) {
                                                    intent.current.value =
                                                        'later';
                                                }
                                            }}
                                            className="sm:ml-auto"
                                        >
                                            <Save /> Save, finish later
                                        </Button>
                                        <Button
                                            type="submit"
                                            size="lg"
                                            disabled={processing}
                                            onClick={() => {
                                                if (intent.current) {
                                                    intent.current.value =
                                                        'continue';
                                                }
                                            }}
                                        >
                                            {processing && <Spinner />}
                                            {lastToDo
                                                ? 'Save, then agree and send'
                                                : 'Save and continue'}
                                            <ArrowRight />
                                        </Button>
                                    </div>
                                </>
                            );
                        }}
                    </Form>
                </main>
            </div>
        </>
    );
}
