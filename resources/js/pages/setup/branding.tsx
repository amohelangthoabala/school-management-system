import { Form, Head } from '@inertiajs/react';
import { Check, RotateCcw, Sparkles } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import Field from '@/components/field';
import PageHeader, { PageBody } from '@/components/page-header';
import { schoolInitials } from '@/components/public-school-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { coloursFromImage, HEX, readable, themeVars } from '@/lib/colour';
import { cn } from '@/lib/utils';
import { branding as brandingPage } from '@/routes/setup';
import { update } from '@/routes/setup/branding';

type Props = {
    branding: {
        name: string;
        logo_url: string | null;
        brand_color: string | null;
        accent_color: string | null;
    };
    defaults: { brand: string; accent: string };
};

/** Colours that suit school uniforms and crests. */
const PRESETS = [
    '#1a9b47',
    '#0f766e',
    '#1d4ed8',
    '#1e3a5f',
    '#5b2a86',
    '#8b1e3f',
    '#c62828',
    '#e67e22',
    '#e9b949',
    '#38bdf8',
];

/** Colours suggested from the logo (an uploaded file or a saved URL). */
export function useLogoColours(logo: string | null): string[] {
    const [colours, setColours] = useState<string[]>([]);

    useEffect(() => {
        if (!logo) {
            setColours([]);

            return;
        }

        let cancelled = false;
        coloursFromImage(logo)
            .then((found) => !cancelled && setColours(found))
            .catch(() => !cancelled && setColours([]));

        return () => {
            cancelled = true;
        };
    }, [logo]);

    return colours;
}

export default function Branding({ branding, defaults }: Props) {
    const [brand, setBrand] = useState(branding.brand_color ?? '');
    const [accent, setAccent] = useState(branding.accent_color ?? '');
    const [logo, setLogo] = useState(branding.logo_url);
    const fromLogo = useLogoColours(logo);

    const shownBrand = HEX.test(brand) ? brand : defaults.brand;
    const shownAccent = HEX.test(accent) ? accent : defaults.accent;
    const deeper = readable(shownBrand, '#ffffff');

    return (
        <>
            <Head title="Your school’s look" />
            <PageBody>
                <PageHeader
                    title="Your school’s look"
                    description="Your logo and colours appear on your school page and application form, across Leseli for your staff and parents, and on everything you print."
                />

                <Form
                    {...update.form()}
                    options={{ preserveScroll: true }}
                    className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6">
                                <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                                    <h2 className="font-display text-lg font-semibold">
                                        Logo
                                    </h2>
                                    <div className="flex flex-wrap items-center gap-4">
                                        <LogoMark
                                            name={branding.name}
                                            url={logo}
                                            className="size-20"
                                        />
                                        <Field
                                            label="Change logo"
                                            htmlFor="logo"
                                            error={errors.logo}
                                            optional
                                            hint="PNG, JPG or WebP, up to 2 MB. A square logo looks best."
                                            className="min-w-0 flex-1"
                                        >
                                            <Input
                                                id="logo"
                                                name="logo"
                                                type="file"
                                                accept="image/png,image/jpeg,image/webp"
                                                onChange={(e) => {
                                                    const file =
                                                        e.target.files?.[0];

                                                    if (file) {
                                                        setLogo(
                                                            URL.createObjectURL(
                                                                file,
                                                            ),
                                                        );
                                                    }
                                                }}
                                            />
                                        </Field>
                                    </div>
                                </section>

                                <ColourChooser
                                    title="Main colour"
                                    description="Buttons, links, the selected menu item and headings on printouts."
                                    name="brand_color"
                                    value={brand}
                                    onChange={setBrand}
                                    fallback={defaults.brand}
                                    fromLogo={fromLogo}
                                    error={errors.brand_color}
                                    note={
                                        HEX.test(brand) &&
                                        deeper !== brand.toLowerCase() ? (
                                            <>
                                                White text is hard to read on
                                                this colour, so buttons and
                                                links use a deeper shade{' '}
                                                <Swatch colour={deeper} small />{' '}
                                                of it.
                                            </>
                                        ) : null
                                    }
                                />

                                <ColourChooser
                                    title="Highlight colour"
                                    description="The Apply button on your school page and other things that should stand out. Text on it turns black or white, whichever reads better."
                                    name="accent_color"
                                    value={accent}
                                    onChange={setAccent}
                                    fallback={defaults.accent}
                                    fromLogo={fromLogo}
                                    error={errors.accent_color}
                                />

                                <div className="flex flex-wrap items-center gap-2">
                                    <Button type="submit" disabled={processing}>
                                        {processing && <Spinner />}
                                        Save
                                    </Button>
                                    {(brand || accent) && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() => {
                                                setBrand('');
                                                setAccent('');
                                            }}
                                        >
                                            <RotateCcw />
                                            Use Leseli’s colours
                                        </Button>
                                    )}
                                </div>
                            </div>

                            <Preview
                                name={branding.name}
                                logo={logo}
                                brand={shownBrand}
                                accent={shownAccent}
                            />
                        </>
                    )}
                </Form>
            </PageBody>
        </>
    );
}

export function ColourChooser({
    title,
    description,
    name,
    value,
    onChange,
    fallback,
    fromLogo,
    error,
    note,
}: {
    title: string;
    description: string;
    name: string;
    value: string;
    onChange: (colour: string) => void;
    fallback: string;
    fromLogo: string[];
    error?: string;
    note?: ReactNode;
}) {
    const current = value.toLowerCase();

    return (
        <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
            <div>
                <h2 className="font-display text-lg font-semibold">{title}</h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>

            {fromLogo.length > 0 && (
                <div className="grid gap-2">
                    <p className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                        <Sparkles className="size-3.5" /> From your logo
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {fromLogo.map((c) => (
                            <SwatchButton
                                key={c}
                                colour={c}
                                active={current === c}
                                onPick={() => onChange(c)}
                            />
                        ))}
                    </div>
                </div>
            )}

            <div className="grid gap-2">
                <p className="text-xs font-medium text-muted-foreground">
                    Popular school colours
                </p>
                <div className="flex flex-wrap gap-2">
                    {PRESETS.map((c) => (
                        <SwatchButton
                            key={c}
                            colour={c}
                            active={current === c}
                            onPick={() => onChange(c)}
                        />
                    ))}
                </div>
            </div>

            <Field
                label="Or choose any colour"
                htmlFor={name}
                error={error}
                hint={value ? undefined : 'Leave empty to use Leseli’s colour.'}
            >
                <div className="flex items-center gap-2">
                    <input
                        type="color"
                        aria-label={`${title} picker`}
                        value={HEX.test(value) ? value : fallback}
                        onChange={(e) => onChange(e.target.value)}
                        className="h-9 w-12 shrink-0 cursor-pointer rounded-md border border-input bg-card p-1"
                    />
                    <Input
                        id={name}
                        name={name}
                        value={value}
                        onChange={(e) => onChange(e.target.value.trim())}
                        placeholder={fallback}
                        maxLength={7}
                        className="max-w-32 font-mono uppercase"
                    />
                </div>
            </Field>

            {note && <p className="text-sm text-muted-foreground">{note}</p>}
        </section>
    );
}

function SwatchButton({
    colour,
    active,
    onPick,
}: {
    colour: string;
    active: boolean;
    onPick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onPick}
            aria-pressed={active}
            aria-label={`Use ${colour}`}
            title={colour}
            className={cn(
                'grid size-9 place-items-center rounded-full border border-black/10 transition hover:scale-110',
                active &&
                    'ring-2 ring-foreground ring-offset-2 ring-offset-card',
            )}
            style={{ backgroundColor: colour }}
        >
            {active && (
                <Check className="size-4 text-white mix-blend-difference" />
            )}
        </button>
    );
}

export function Swatch({ colour, small }: { colour: string; small?: boolean }) {
    return (
        <span
            className={cn(
                'inline-block rounded-full border border-black/10 align-middle',
                small ? 'size-3.5' : 'size-5',
            )}
            style={{ backgroundColor: colour }}
        />
    );
}

function LogoMark({
    name,
    url,
    className,
}: {
    name: string;
    url: string | null;
    className?: string;
}) {
    return url ? (
        <img
            src={url}
            alt=""
            className={cn('rounded-xl bg-white object-contain p-1', className)}
        />
    ) : (
        <span
            className={cn(
                'grid place-items-center rounded-xl bg-primary font-display font-semibold text-primary-foreground',
                className,
            )}
        >
            {schoolInitials(name)}
        </span>
    );
}

/** A small look at the school page, the app and a printout in these colours. */
function Preview({
    name,
    logo,
    brand,
    accent,
}: {
    name: string;
    logo: string | null;
    brand: string;
    accent: string;
}) {
    const dark =
        typeof document !== 'undefined' &&
        document.documentElement.classList.contains('dark');
    // Paper is always white, so printouts use the light-mode shade.
    const print = readable(brand, '#ffffff');
    const style = useMemo(() => {
        // Tailwind's colour classes read --color-*, which is fixed at the
        // page root, so set those too for this box.
        const vars = themeVars(brand, accent, dark);

        return Object.fromEntries(
            Object.entries(vars).flatMap(([name, value]) => [
                [name, value],
                [name.replace('--', '--color-'), value],
            ]),
        ) as CSSProperties;
    }, [brand, accent, dark]);

    return (
        <aside
            style={style}
            aria-label="Preview"
            className="grid gap-4 lg:sticky lg:top-6"
        >
            <p className="text-xs font-medium tracking-wider text-muted-foreground uppercase">
                Preview
            </p>

            <div className="overflow-hidden rounded-2xl border border-border bg-background">
                <div className="h-1.5 bg-brand" />
                <div className="flex items-center gap-3 px-4 py-3">
                    <LogoMark
                        name={name}
                        url={logo}
                        className="size-9 text-sm"
                    />
                    <p className="min-w-0 flex-1 truncate font-display font-semibold text-primary">
                        {name}
                    </p>
                    <span className="rounded-md bg-highlight px-3 py-1.5 text-xs font-semibold text-highlight-foreground">
                        Apply
                    </span>
                </div>
                <p className="px-4 pb-3 text-xs text-muted-foreground">
                    Your school page
                </p>
            </div>

            <div className="grid grid-cols-[7.5rem_1fr] overflow-hidden rounded-2xl border border-border bg-background text-sm">
                <div className="grid content-start gap-1 bg-sidebar p-2">
                    <span className="rounded-md px-2 py-1.5 text-sidebar-foreground">
                        Dashboard
                    </span>
                    <span className="rounded-md bg-sidebar-accent px-2 py-1.5 font-medium text-sidebar-accent-foreground">
                        Students
                    </span>
                    <span className="rounded-md px-2 py-1.5 text-sidebar-foreground">
                        Marks
                    </span>
                </div>
                <div className="grid content-start gap-3 p-3">
                    <p className="font-medium">Grade 8A</p>
                    <div className="flex flex-wrap gap-2">
                        <span className="rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground">
                            Save marks
                        </span>
                        <span className="rounded-md border border-border bg-card px-3 py-1.5 text-xs">
                            Cancel
                        </span>
                    </div>
                    <span className="text-xs text-primary underline underline-offset-4">
                        Open learner
                    </span>
                </div>
            </div>

            <div className="overflow-hidden rounded-2xl border border-border bg-white p-4 text-[11px] text-neutral-900">
                <p
                    className="text-center font-display text-sm font-bold uppercase"
                    style={{ color: print }}
                >
                    {name}
                </p>
                <p className="mb-2 text-center text-neutral-600">
                    Report card · Term 1
                </p>
                <div
                    className="grid grid-cols-[1fr_3rem_3rem] font-medium text-white"
                    style={{ backgroundColor: print }}
                >
                    <span className="px-2 py-1">Subject</span>
                    <span className="px-2 py-1">Mark</span>
                    <span className="px-2 py-1">Grade</span>
                </div>
                {[
                    ['Mathematics', '74', 'B'],
                    ['English', '81', 'A'],
                ].map(([s, m, g]) => (
                    <div
                        key={s}
                        className="grid grid-cols-[1fr_3rem_3rem] border-b border-neutral-200"
                    >
                        <span className="px-2 py-1">{s}</span>
                        <span className="px-2 py-1 tabular-nums">{m}</span>
                        <span className="px-2 py-1">{g}</span>
                    </div>
                ))}
            </div>

            <p className="text-xs text-muted-foreground">
                Once saved, everyone at your school sees these colours.
            </p>
        </aside>
    );
}

Branding.layout = {
    breadcrumbs: [{ title: 'Your school’s look', href: brandingPage() }],
};
