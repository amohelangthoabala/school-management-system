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
        reference: string;
        token: string;
        child_first_name: string;
    };
    step: AdmissionStep;
    position: { index: number; total: number };
    previous: string | null;
    values: Record<string, string>;
    options: Record<string, Option[]>;
};

export default function ApplicationStep({
    school,
    application,
    step,
    position,
    previous,
    values,
    options,
}: Props) {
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
            <Head title={`${step.title}: application`} />
            <div className="flex min-h-svh flex-col bg-background">
                <PublicSchoolHeader
                    school={school}
                    subtitle={`Application for ${application.child_first_name} · ${application.reference}`}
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
                        {step.title}
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        {step.description}
                    </p>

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
                                            Save and continue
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
