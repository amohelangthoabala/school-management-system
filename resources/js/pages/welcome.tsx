import { Head, Link, usePage } from '@inertiajs/react';
import {
    Check,
    ClipboardList,
    GraduationCap,
    Megaphone,
    MessageCircle,
    Palette,
    Smartphone,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { HeroIllustration } from '@/components/illustrations';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const features: {
    icon: LucideIcon;
    title: string;
    body: string;
    tone: string;
}[] = [
    {
        icon: ClipboardList,
        title: 'Applications online',
        body: 'Parents apply from your school’s page on their phone. You accept, and the child is in a class.',
        tone: 'bg-leaf-soft text-leaf',
    },
    {
        icon: GraduationCap,
        title: 'Marks and report cards',
        body: 'Teachers enter marks once. Report cards are ready to print, with your grading scale.',
        tone: 'bg-sky-soft text-sky',
    },
    {
        icon: Smartphone,
        title: 'Parents on their phone',
        body: 'Each parent sees their child’s class, marks and report cards. They sign in with their phone number.',
        tone: 'bg-coral-soft text-coral',
    },
    {
        icon: Users,
        title: 'Teachers and classes',
        body: 'Invite teachers, give them classes and subjects, and each sees only what they teach.',
        tone: 'bg-sun-soft text-[color-mix(in_oklch,var(--sun)_70%,var(--ink))]',
    },
    {
        icon: Palette,
        title: 'Your school’s look',
        body: 'Your logo and colours on your page, your forms and your report cards.',
        tone: 'bg-leaf-soft text-leaf',
    },
    {
        icon: Megaphone,
        title: 'Coming next',
        body: 'Fees and payments, announcements to parents, attendance, and shared teaching materials.',
        tone: 'bg-muted text-muted-foreground',
    },
];

/** Leseli's own WhatsApp, for schools asking about the pilot. */
const talkToUs = `https://wa.me/26662552155?text=${encodeURIComponent('Hello, I’d like to know more about Leseli for our school.')}`;

const included = [
    'Every teacher and every parent',
    'Online applications and your school page',
    'Marks, report cards and parent pages',
    'New features as they arrive',
];

const steps = [
    {
        title: 'Create your account',
        body: 'Sign up with your phone number.',
    },
    {
        title: 'Set up your school',
        body: 'Your terms, grades, classes and colours.',
    },
    {
        title: 'Bring everyone in',
        body: 'Invite teachers and share your application link with parents.',
    },
];

export default function Welcome() {
    const { auth, name } = usePage().props;
    const signedIn = Boolean(auth.user);

    return (
        <>
            <Head title="Your school, in one simple place" />

            <div className="min-h-screen bg-background text-foreground">
                {/* Header */}
                <header className="sticky top-0 z-20 border-b border-border/60 bg-background/85 backdrop-blur">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                        <Link
                            href="/"
                            className="flex items-center gap-2.5 font-semibold"
                        >
                            <span className="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                                <AppLogoIcon className="size-6 fill-current" />
                            </span>
                            <span className="hidden font-display text-lg sm:inline">
                                {name}
                            </span>
                        </Link>

                        <nav className="flex items-center gap-2">
                            {signedIn ? (
                                <Button asChild>
                                    <Link href={dashboard()}>
                                        Go to dashboard
                                    </Link>
                                </Button>
                            ) : (
                                <>
                                    <Button variant="ghost" asChild>
                                        <Link href={login()}>Log in</Link>
                                    </Button>
                                    <Button asChild>
                                        <Link href={register()}>
                                            Set up your school
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </nav>
                    </div>
                </header>

                <main>
                    {/* Hero */}
                    <section className="relative overflow-hidden">
                        <div className="pointer-events-none absolute inset-0 bg-ruled [mask-image:linear-gradient(to_bottom,black,transparent)] opacity-70" />
                        <div className="relative mx-auto grid max-w-6xl items-center gap-10 px-4 pt-12 pb-16 sm:px-6 lg:grid-cols-[1.05fr_1fr] lg:pt-20 lg:pb-24">
                            <div>
                                <p className="mb-5 inline-flex items-center gap-2 rounded-full border border-border bg-card px-3 py-1 text-xs font-medium text-muted-foreground">
                                    <span className="size-2 rounded-full bg-leaf" />
                                    Made in Lesotho, for Lesotho’s schools
                                </p>
                                <h1 className="font-display text-4xl leading-[1.08] font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                                    Your school, in one simple place.
                                </h1>
                                <p className="mt-6 max-w-xl text-lg text-pretty text-muted-foreground">
                                    Parents apply online, teachers enter marks,
                                    report cards are ready to print, and parents
                                    follow it all on their phone.
                                </p>
                                <div className="mt-8 flex flex-wrap gap-3">
                                    <Button size="lg" asChild>
                                        <Link
                                            href={
                                                signedIn
                                                    ? dashboard()
                                                    : register()
                                            }
                                        >
                                            {signedIn
                                                ? 'Open your dashboard'
                                                : 'Set up your school'}
                                        </Link>
                                    </Button>
                                    {!signedIn && (
                                        <Button
                                            size="lg"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={login()}>
                                                I already have an account
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                                <p className="mt-4 text-sm text-muted-foreground">
                                    Sign in with your phone number, email or
                                    username.
                                </p>
                            </div>

                            <HeroIllustration className="mx-auto w-full max-w-xl" />
                        </div>
                    </section>

                    {/* Features */}
                    <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
                        <h2 className="max-w-2xl font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                            What Leseli does for your school
                        </h2>
                        <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            {features.map((feature) => (
                                <div
                                    key={feature.title}
                                    className="rounded-2xl border border-border bg-card p-6"
                                >
                                    <span
                                        className={`mb-4 inline-flex size-10 items-center justify-center rounded-xl ${feature.tone}`}
                                    >
                                        <feature.icon className="size-5" />
                                    </span>
                                    <h3 className="font-semibold">
                                        {feature.title}
                                    </h3>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {feature.body}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </section>

                    {/* Price */}
                    <section className="border-t border-border/60 bg-card">
                        <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:py-20">
                            <div>
                                <p className="mb-3 inline-flex items-center gap-2 rounded-full border border-border bg-background px-3 py-1 text-xs font-medium text-muted-foreground">
                                    <span className="size-2 rounded-full bg-sun" />
                                    Pilot
                                </p>
                                <h2 className="font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                                    Leseli is in its pilot
                                </h2>
                                <p className="mt-3 text-muted-foreground">
                                    We’re building Leseli together with our
                                    first schools. During the pilot each school
                                    pays a small amount that keeps Leseli
                                    running: the server, WhatsApp messages and
                                    email.
                                </p>
                            </div>
                            <div className="rounded-3xl border-2 border-primary/30 bg-background p-6 sm:p-8">
                                <p className="font-display text-2xl font-semibold">
                                    One small monthly amount per school
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Agreed with each school when it joins the
                                    pilot.
                                </p>
                                <ul className="mt-5 grid gap-2.5 text-sm">
                                    {included.map((item) => (
                                        <li key={item} className="flex gap-2">
                                            <Check className="mt-0.5 size-4 shrink-0 text-leaf" />
                                            {item}
                                        </li>
                                    ))}
                                </ul>
                                <p className="mt-5 text-xs text-muted-foreground">
                                    Prices after the pilot will be shared with
                                    schools well in advance.
                                </p>
                                <div className="mt-6 flex flex-wrap gap-3">
                                    <Button size="lg" asChild>
                                        <a
                                            href={talkToUs}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <MessageCircle /> Talk to us on
                                            WhatsApp
                                        </a>
                                    </Button>
                                    {!signedIn && (
                                        <Button
                                            size="lg"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={register()}>
                                                Set up your school
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Steps */}
                    <section className="bg-primary text-primary-foreground">
                        <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
                            <h2 className="font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                                Ready in an afternoon
                            </h2>
                            <ol className="mt-10 grid gap-8 md:grid-cols-3">
                                {steps.map((step, index) => (
                                    <li key={step.title}>
                                        <span className="mb-4 flex size-10 items-center justify-center rounded-full bg-sun font-display text-lg font-semibold text-ink">
                                            {index + 1}
                                        </span>
                                        <h3 className="text-lg font-semibold">
                                            {step.title}
                                        </h3>
                                        <p className="mt-1.5 text-primary-foreground/75">
                                            {step.body}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                            {!signedIn && (
                                <Button
                                    size="lg"
                                    variant="secondary"
                                    className="mt-10"
                                    asChild
                                >
                                    <Link href={register()}>
                                        Set up your school
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </section>
                </main>

                <footer className="mx-auto flex max-w-6xl flex-col items-start justify-between gap-3 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:px-6">
                    <span className="flex items-center gap-2">
                        <AppLogoIcon className="size-5 fill-current text-primary" />
                        {name}
                    </span>
                    <span>© {new Date().getFullYear()}</span>
                </footer>
            </div>
        </>
    );
}
