import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Check, Palette, PartyPopper } from 'lucide-react';
import { useMemo, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import Chalkboard from '@/components/chalkboard';
import type { ChalkItem } from '@/components/chalkboard';
import Field from '@/components/field';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/native-select';
import GradesStep from '@/components/setup/grades-step';
import type { GradeSuggestion } from '@/components/setup/grades-step';
import { DoneNote, SkipButton, SubmitRow } from '@/components/setup/step-parts';
import type { StepKey } from '@/components/setup/step-parts';
import SubjectsStep from '@/components/setup/subjects-step';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { LevelChoices, LogoPicker } from '@/pages/onboarding/create-school';
import { ColourChooser, useLogoColours } from '@/pages/setup/branding';
import { dashboard } from '@/routes';
import { branding, journey } from '@/routes/setup';
import {
    calendar as saveCalendar,
    school as saveSchool,
} from '@/routes/setup/journey';
import { index as yearsIndex } from '@/routes/setup/years';
import { index as staffIndex } from '@/routes/staff';
import { create as admitStudent } from '@/routes/students';
import type { Option } from '@/types';

type Step = ChalkItem & { key: StepKey };

type Props = {
    steps: Step[];
    currentStep: StepKey | null;
    school: {
        name: string;
        levels: string[];
        district: string | null;
        logo_url: string | null;
        brand_color: string | null;
        accent_color: string | null;
    };
    themeDefaults: { brand: string; accent: string };
    levelOptions: Option[];
    districtOptions: Option[];
    calendar: { name: string; start_date: string; end_date: string };
    currentYear: { id: number; name: string } | null;
    gradeSuggestions: GradeSuggestion[];
    subjectSuggestions: { code: string; name: string }[];
    counts: { staff: number; students: number };
};

const stepTitles: Record<StepKey, { title: string; intro: string }> = {
    school: {
        title: 'Your school',
        intro: 'The name, logo, colours and kind of school. This shapes the suggestions in the next steps.',
    },
    calendar: {
        title: 'The school calendar',
        intro: 'Your school year and its terms. Classes, attendance, exams and fees all hang on these dates.',
    },
    grades: {
        title: 'Grades and classes',
        intro: 'Choose your kind of school, check the grades, then say how many classes each grade has.',
    },
    subjects: {
        title: 'Subjects',
        intro: 'Everything taught at your school. Tick what applies and add anything missing.',
    },
    teachers: {
        title: 'Your teachers',
        intro: 'Add your teachers and office staff, so you can give each class a class teacher.',
    },
    students: {
        title: 'Your students',
        intro: 'Admit students, place them in classes and link the guardians who look after them.',
    },
};

const toIso = (date: Date) => date.toISOString().slice(0, 10);

const DAY = 86_400_000;

/** Easter Sunday (Gregorian), for the end of the first term. */
function easter(year: number) {
    const a = year % 19;
    const b = Math.floor(year / 100);
    const c = year % 100;
    const d = Math.floor(b / 4);
    const e = b % 4;
    const f = Math.floor((b + 8) / 25);
    const g = Math.floor((b - f + 1) / 3);
    const h = (19 * a + b - d - g + 15) % 30;
    const i = Math.floor(c / 4);
    const k = c % 4;
    const l = (32 + 2 * e + 2 * i - h - k) % 7;
    const m = Math.floor((a + 11 * h + 22 * l) / 451);
    const month = Math.floor((h + l - 7 * m + 114) / 31);
    const day = ((h + l - 7 * m + 114) % 31) + 1;

    return Date.UTC(year, month - 1, day);
}

/** The Monday on or after a date, and the Friday on or before one. */
const monday = (t: number) => t + ((8 - new Date(t).getUTCDay()) % 7) * DAY;
const friday = (t: number) => t - ((new Date(t).getUTCDay() + 2) % 7) * DAY;

/**
 * Lesotho's usual four terms: January to Easter, after Easter to June,
 * August to Independence Day (4 October), then mid-October to the end.
 */
function lesothoTerms(from: number, to: number) {
    const year = new Date(from).getUTCFullYear();
    const sunday = easter(year);
    const bounds: [number, number][] = [
        [from, sunday - 3 * DAY], // to Maundy Thursday
        [monday(sunday + 8 * DAY), friday(Date.UTC(year, 5, 30))],
        [monday(Date.UTC(year, 7, 1)), friday(Date.UTC(year, 9, 2))],
        [monday(Date.UTC(year, 9, 12)), to],
    ];

    return bounds.map(([a, b], i) => ({
        name: `Term ${i + 1}`,
        start_date: toIso(new Date(a)),
        end_date: toIso(new Date(b)),
    }));
}

/**
 * Four terms follow the Lesotho calendar; otherwise the year is split
 * into equal terms with a two-week break between them.
 */
function splitTerms(start: string, end: string, count: number) {
    const from = new Date(`${start}T00:00:00Z`).getTime();
    const to = new Date(`${end}T00:00:00Z`).getTime();
    const day = DAY;

    if (!(to > from)) {
        return [];
    }

    if (count === 4) {
        const terms = lesothoTerms(from, to);
        const inOrder = terms.every(
            (t, i) =>
                t.start_date < t.end_date &&
                (i === 0 || terms[i - 1].end_date < t.start_date),
        );

        // A year that doesn't run January to December gets equal terms.
        if (inOrder) {
            return terms;
        }
    }

    const span = (to - from) / count;

    return Array.from({ length: count }, (_, i) => ({
        name: `Term ${i + 1}`,
        start_date: toIso(new Date(from + Math.round((span * i) / day) * day)),
        end_date: toIso(
            new Date(
                i === count - 1
                    ? to
                    : from + Math.round((span * (i + 1)) / day - 14) * day,
            ),
        ),
    }));
}

function CalendarStep({
    suggestion,
    done,
    doneLabel,
}: {
    suggestion: Props['calendar'];
    done: boolean;
    doneLabel?: string | null;
}) {
    const [start, setStart] = useState(suggestion.start_date);
    const [end, setEnd] = useState(suggestion.end_date);
    const [count, setCount] = useState(4);
    const terms = useMemo(
        () => splitTerms(start, end, count),
        [start, end, count],
    );

    if (done) {
        return (
            <DoneNote href={yearsIndex()} linkLabel="Change dates">
                {doneLabel}
            </DoneNote>
        );
    }

    return (
        <Form
            {...saveCalendar.form()}
            options={{ preserveScroll: true }}
            className="grid gap-5"
        >
            {({ processing, errors }) => {
                const e = errors as Record<string, string | undefined>;

                return (
                    <>
                        {/* Date boxes have a minimum width; let them shrink. */}
                        <div className="grid gap-4 sm:grid-cols-3 [&>*]:min-w-0">
                            <Field
                                label="School year"
                                htmlFor="name"
                                error={e.name}
                            >
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    defaultValue={suggestion.name}
                                />
                            </Field>
                            <Field
                                label="First day"
                                htmlFor="start_date"
                                error={e.start_date}
                            >
                                <Input
                                    id="start_date"
                                    name="start_date"
                                    type="date"
                                    required
                                    value={start}
                                    onChange={(ev) => setStart(ev.target.value)}
                                />
                            </Field>
                            <Field
                                label="Last day"
                                htmlFor="end_date"
                                error={e.end_date}
                            >
                                <Input
                                    id="end_date"
                                    name="end_date"
                                    type="date"
                                    required
                                    value={end}
                                    onChange={(ev) => setEnd(ev.target.value)}
                                />
                            </Field>
                        </div>

                        <div className="grid gap-2">
                            <span className="text-sm font-medium">
                                How many terms?
                            </span>
                            <div
                                className="flex gap-2"
                                role="radiogroup"
                                aria-label="Number of terms"
                            >
                                {[2, 3, 4].map((n) => (
                                    <button
                                        key={n}
                                        type="button"
                                        role="radio"
                                        aria-checked={count === n}
                                        onClick={() => setCount(n)}
                                        className={cn(
                                            'h-10 w-14 rounded-lg border text-sm font-semibold transition-colors',
                                            count === n
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-input bg-card hover:bg-accent',
                                        )}
                                    >
                                        {n}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <span className="text-sm font-medium">
                                Term dates{' '}
                                <span className="font-normal text-muted-foreground">
                                    Suggested evenly. Adjust them to your
                                    calendar.
                                </span>
                            </span>
                            {/* key resets the inputs when the split changes */}
                            <div
                                key={`${start}-${end}-${count}`}
                                className="grid gap-2"
                            >
                                {terms.map((term, i) => (
                                    <div
                                        key={i}
                                        className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)] gap-2 [&>input]:min-w-0 [&>input]:px-2"
                                    >
                                        <Input
                                            name={`terms[${i}][name]`}
                                            defaultValue={term.name}
                                            aria-label={`Term ${i + 1} name`}
                                            required
                                        />
                                        <Input
                                            name={`terms[${i}][start_date]`}
                                            type="date"
                                            defaultValue={term.start_date}
                                            aria-label={`Term ${i + 1} start`}
                                            required
                                        />
                                        <Input
                                            name={`terms[${i}][end_date]`}
                                            type="date"
                                            defaultValue={term.end_date}
                                            aria-label={`Term ${i + 1} end`}
                                            required
                                        />
                                    </div>
                                ))}
                            </div>
                            <InputError
                                message={
                                    Object.entries(e).find(([k]) =>
                                        k.startsWith('terms'),
                                    )?.[1]
                                }
                            />
                        </div>

                        <SubmitRow
                            processing={processing}
                            label="Save calendar"
                            step="calendar"
                        />
                    </>
                );
            }}
        </Form>
    );
}

function PeopleStep({
    step,
    done,
    doneLabel,
    count,
}: {
    step: 'teachers' | 'students';
    done: boolean;
    doneLabel?: string | null;
    count: number;
}) {
    const isTeachers = step === 'teachers';

    return (
        <div className="grid gap-4">
            {done && <DoneNote>{doneLabel}</DoneNote>}
            <div className="grid gap-3 rounded-2xl border border-border bg-background p-5 sm:grid-cols-[1fr_auto] sm:items-center">
                <p className="text-sm text-muted-foreground">
                    {isTeachers
                        ? count > 0
                            ? 'Invite more staff whenever you like. Each person sets up their own account from a WhatsApp link.'
                            : "Type your teachers' WhatsApp numbers or upload a spreadsheet. Each person gets a link and sets up their own account."
                        : count > 0
                          ? 'Keep admitting students. Spreadsheet import is coming soon for whole classes.'
                          : 'Admit your first student. Importing a whole class from a spreadsheet is coming soon.'}
                </p>
                <Button asChild>
                    <Link href={isTeachers ? staffIndex() : admitStudent()}>
                        {isTeachers ? 'Invite staff' : 'Admit a student'}{' '}
                        <ArrowRight />
                    </Link>
                </Button>
            </div>
            {!done && (
                <div className="flex justify-end">
                    <SkipButton step={step} />
                </div>
            )}
        </div>
    );
}

export default function Journey(props: Props) {
    const { steps, currentStep, school, levelOptions } = props;
    const page = usePage();
    const { name } = page.props as unknown as { name: string };
    const flash = page.flash as { chalk?: string };
    const finished = steps.every((s) => s.done || s.skipped);
    const doneCount = steps.filter((s) => s.done).length;
    const active = steps.find((s) => s.key === currentStep);

    return (
        <>
            <Head title="Set up your school" />

            <div className="min-h-svh bg-background">
                <header className="border-b border-border bg-card/70">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                        <div className="flex min-w-0 items-center gap-3">
                            <span className="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-primary text-primary-foreground">
                                {school.logo_url ? (
                                    <img
                                        src={school.logo_url}
                                        alt=""
                                        className="size-full bg-white object-contain"
                                    />
                                ) : (
                                    <AppLogoIcon className="size-6 fill-current" />
                                )}
                            </span>
                            <div className="min-w-0">
                                <p className="truncate font-semibold">
                                    {school.name}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    Setting up on {name}
                                </p>
                            </div>
                        </div>
                        <Button variant="ghost" asChild>
                            <Link href={dashboard()}>
                                {finished ? 'Go to dashboard' : 'Finish later'}
                            </Link>
                        </Button>
                    </div>
                </header>

                <main className="mx-auto grid max-w-6xl gap-8 px-4 py-8 sm:px-6 lg:grid-cols-[minmax(0,1fr)_20rem] lg:py-12 xl:grid-cols-[minmax(0,1fr)_24rem]">
                    {/* The chalkboard: first on phones, alongside on desktop */}
                    <div className="lg:order-last">
                        <div className="lg:sticky lg:top-8">
                            <Chalkboard
                                title="Before the first bell"
                                items={steps}
                                animateKey={flash?.chalk}
                                footer={
                                    finished
                                        ? 'All set. Ring the bell!'
                                        : doneCount <= 1
                                          ? 'Well begun is half done.'
                                          : `${doneCount} of ${steps.length} done. Keep going!`
                                }
                            />
                        </div>
                    </div>

                    <div className="min-w-0">
                        {finished && !active ? (
                            <section className="rounded-3xl border border-border bg-card p-8 text-center sm:p-12">
                                <span className="mx-auto mb-5 flex size-14 items-center justify-center rounded-2xl bg-sun-soft">
                                    <PartyPopper className="size-7 text-coral" />
                                </span>
                                <h1 className="font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                                    Ready for the first bell
                                </h1>
                                <p className="mx-auto mt-3 max-w-md text-muted-foreground">
                                    {school.name} is set up. Anything you put
                                    off is still on the board, and you can come
                                    back to it any time.
                                </p>
                                <div className="mt-8 flex flex-wrap justify-center gap-3">
                                    <Button size="lg" asChild>
                                        <Link href={dashboard()}>
                                            Open the dashboard <ArrowRight />
                                        </Link>
                                    </Button>
                                    <Button size="lg" variant="outline" asChild>
                                        <Link href={branding()}>
                                            <Palette />
                                            {school.brand_color
                                                ? 'Change your school’s look'
                                                : 'Choose your school’s colours'}
                                        </Link>
                                    </Button>
                                </div>
                            </section>
                        ) : (
                            <>
                                <h1 className="font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                                    Let's get {school.name} ready
                                </h1>
                                <p className="mt-2 text-muted-foreground">
                                    One step at a time. Put anything off for
                                    later; it stays on the board.
                                </p>

                                <ol className="mt-8 grid gap-3">
                                    {steps.map((step, index) => {
                                        const isActive =
                                            step.key === currentStep;
                                        const meta = stepTitles[step.key];

                                        return (
                                            <li
                                                key={step.key}
                                                className={cn(
                                                    'rounded-2xl border transition-colors',
                                                    isActive
                                                        ? 'border-primary/40 bg-card shadow-sm'
                                                        : 'border-border bg-card/60',
                                                )}
                                            >
                                                <Link
                                                    href={journey.url({
                                                        query: {
                                                            step: step.key,
                                                        },
                                                    })}
                                                    preserveScroll
                                                    className="flex items-center gap-4 px-5 py-4"
                                                    aria-current={
                                                        isActive
                                                            ? 'step'
                                                            : undefined
                                                    }
                                                >
                                                    <span
                                                        className={cn(
                                                            'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                                            step.done
                                                                ? 'bg-leaf text-white'
                                                                : isActive
                                                                  ? 'bg-primary text-primary-foreground'
                                                                  : 'border border-input text-muted-foreground',
                                                        )}
                                                    >
                                                        {step.done ? (
                                                            <Check className="size-4" />
                                                        ) : (
                                                            index + 1
                                                        )}
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block font-semibold">
                                                            {meta.title}
                                                        </span>
                                                        {!isActive && (
                                                            <span className="block truncate text-sm text-muted-foreground">
                                                                {step.done
                                                                    ? step.doneLabel
                                                                    : step.skipped
                                                                      ? 'Put off for later'
                                                                      : meta.intro}
                                                            </span>
                                                        )}
                                                    </span>
                                                </Link>

                                                {isActive && (
                                                    <div className="border-t border-border px-5 pt-4 pb-5">
                                                        <p className="mb-5 text-sm text-muted-foreground">
                                                            {meta.intro}
                                                        </p>

                                                        {step.key ===
                                                            'school' && (
                                                            <Form
                                                                {...saveSchool.form()}
                                                                options={{
                                                                    preserveScroll: true,
                                                                }}
                                                                className="grid gap-5"
                                                            >
                                                                {({
                                                                    processing,
                                                                    errors,
                                                                }) => (
                                                                    <>
                                                                        <Field
                                                                            label="School name"
                                                                            htmlFor="school-name"
                                                                            error={
                                                                                errors.name
                                                                            }
                                                                        >
                                                                            <Input
                                                                                id="school-name"
                                                                                name="name"
                                                                                required
                                                                                defaultValue={
                                                                                    school.name
                                                                                }
                                                                            />
                                                                        </Field>
                                                                        <LevelChoices
                                                                            options={
                                                                                levelOptions
                                                                            }
                                                                            selected={
                                                                                school.levels
                                                                            }
                                                                            error={
                                                                                errors.levels
                                                                            }
                                                                        />
                                                                        <Field
                                                                            label="District"
                                                                            htmlFor="school-district"
                                                                            error={
                                                                                errors.district
                                                                            }
                                                                            optional
                                                                            hint="Parents' application forms start with this district."
                                                                        >
                                                                            <NativeSelect
                                                                                id="school-district"
                                                                                name="district"
                                                                                placeholder="Choose…"
                                                                                defaultValue={
                                                                                    school.district ??
                                                                                    ''
                                                                                }
                                                                                options={
                                                                                    props.districtOptions
                                                                                }
                                                                            />
                                                                        </Field>
                                                                        <SchoolLook
                                                                            school={
                                                                                school
                                                                            }
                                                                            defaults={
                                                                                props.themeDefaults
                                                                            }
                                                                            errors={
                                                                                errors
                                                                            }
                                                                        />
                                                                        <div className="flex justify-end">
                                                                            <Button
                                                                                type="submit"
                                                                                disabled={
                                                                                    processing
                                                                                }
                                                                            >
                                                                                {processing && (
                                                                                    <Spinner />
                                                                                )}{' '}
                                                                                Save
                                                                                and
                                                                                continue{' '}
                                                                                <ArrowRight />
                                                                            </Button>
                                                                        </div>
                                                                    </>
                                                                )}
                                                            </Form>
                                                        )}
                                                        {step.key ===
                                                            'calendar' && (
                                                            <CalendarStep
                                                                suggestion={
                                                                    props.calendar
                                                                }
                                                                done={step.done}
                                                                doneLabel={
                                                                    step.doneLabel
                                                                }
                                                            />
                                                        )}
                                                        {step.key ===
                                                            'grades' && (
                                                            <GradesStep
                                                                suggestions={
                                                                    props.gradeSuggestions
                                                                }
                                                                levelOptions={
                                                                    levelOptions
                                                                }
                                                                schoolLevels={
                                                                    school.levels
                                                                }
                                                                done={step.done}
                                                                doneLabel={
                                                                    step.doneLabel
                                                                }
                                                                currentYear={
                                                                    props.currentYear
                                                                }
                                                            />
                                                        )}
                                                        {step.key ===
                                                            'subjects' && (
                                                            <SubjectsStep
                                                                suggestions={
                                                                    props.subjectSuggestions
                                                                }
                                                                done={step.done}
                                                                doneLabel={
                                                                    step.doneLabel
                                                                }
                                                            />
                                                        )}
                                                        {step.key ===
                                                            'teachers' && (
                                                            <PeopleStep
                                                                step="teachers"
                                                                done={step.done}
                                                                doneLabel={
                                                                    step.doneLabel
                                                                }
                                                                count={
                                                                    props.counts
                                                                        .staff
                                                                }
                                                            />
                                                        )}
                                                        {step.key ===
                                                            'students' && (
                                                            <PeopleStep
                                                                step="students"
                                                                done={step.done}
                                                                doneLabel={
                                                                    step.doneLabel
                                                                }
                                                                count={
                                                                    props.counts
                                                                        .students
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ol>
                            </>
                        )}
                    </div>
                </main>
            </div>
        </>
    );
}

/**
 * The logo and the school's two colours, so a new school sees its own look
 * from the first step. The same choices live on the "School's look" page.
 */
function SchoolLook({
    school,
    defaults,
    errors,
}: {
    school: Props['school'];
    defaults: Props['themeDefaults'];
    errors: Record<string, string | undefined>;
}) {
    const [logo, setLogo] = useState(school.logo_url);
    const [brand, setBrand] = useState(school.brand_color ?? '');
    const [accent, setAccent] = useState(school.accent_color ?? '');
    const fromLogo = useLogoColours(logo);

    return (
        <>
            <LogoPicker
                current={school.logo_url}
                error={errors.logo}
                onPick={(url) => setLogo(url ?? school.logo_url)}
            />
            <div className="grid gap-4">
                <p className="text-sm text-muted-foreground">
                    Your colours appear on your school page and application
                    form, across Leseli and on printouts.
                    {fromLogo.length > 0 &&
                        ' We picked a few from your logo.'}{' '}
                    Leave them to use Leseli’s.
                </p>
                <ColourChooser
                    title="Main colour"
                    description="Buttons, links and headings."
                    name="brand_color"
                    value={brand}
                    onChange={setBrand}
                    fallback={defaults.brand}
                    fromLogo={fromLogo}
                    error={errors.brand_color}
                />
                <ColourChooser
                    title="Highlight colour"
                    description="The Apply button and other things that should stand out."
                    name="accent_color"
                    value={accent}
                    onChange={setAccent}
                    fallback={defaults.accent}
                    fromLogo={fromLogo}
                    error={errors.accent_color}
                />
            </div>
        </>
    );
}
