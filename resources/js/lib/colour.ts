/*
 * The same colour rules as App\Support\SchoolTheme, for the live preview
 * on the branding page. Keep the two in step.
 */

export const HEX = /^#[0-9a-fA-F]{6}$/;

const WHITE = '#ffffff';
const PAPER = '#fbf9f4';
const INK = '#1d2536';
const DARK_CARD = '#1b2132';
const DARK_BG = '#141a2a';
const READABLE = 4.5;

function rgb(hex: string): [number, number, number] {
    const h = hex.replace('#', '');

    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16)) as [
        number,
        number,
        number,
    ];
}

function luminance(hex: string): number {
    const channel = (value: number) => {
        const c = value / 255;

        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    const [r, g, b] = rgb(hex);

    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

export function contrast(a: string, b: string): number {
    const la = luminance(a);
    const lb = luminance(b);

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export function mix(a: string, b: string, amount: number): string {
    const [ar, ag, ab] = rgb(a);
    const [br, bg, bb] = rgb(b);
    const part = (x: number, y: number) =>
        Math.round(x + (y - x) * amount)
            .toString(16)
            .padStart(2, '0');

    return `#${part(ar, br)}${part(ag, bg)}${part(ab, bb)}`;
}

/** The colour, or the nearest shade of it that text reads in on `background`. */
export function readable(hex: string, background: string): string {
    const towards = luminance(background) > 0.5 ? '#000000' : '#ffffff';

    for (let step = 0; step <= 20; step++) {
        const shade = mix(hex, towards, step * 0.05);

        if (contrast(shade, background) >= READABLE) {
            return shade;
        }
    }

    return towards;
}

export function textOn(hex: string): string {
    return contrast(hex, INK) >= contrast(hex, WHITE) ? INK : WHITE;
}

/** The CSS variables a school's colours produce (as SchoolTheme::css). */
export function themeVars(
    brand: string,
    accent: string,
    dark: boolean,
): Record<string, string> {
    const surface = dark ? DARK_CARD : WHITE;
    const primary = readable(brand, surface);

    return {
        '--brand': brand,
        '--primary': primary,
        '--primary-foreground': dark ? DARK_BG : WHITE,
        '--ring': mix(primary, dark ? DARK_BG : WHITE, 0.4),
        '--accent': mix(brand, dark ? DARK_CARD : PAPER, dark ? 0.8 : 0.9),
        '--sidebar-primary': primary,
        '--sidebar-primary-foreground': dark ? DARK_BG : WHITE,
        '--sidebar-accent': mix(
            brand,
            dark ? DARK_CARD : PAPER,
            dark ? 0.78 : 0.86,
        ),
        '--highlight': accent,
        '--highlight-foreground': textOn(accent),
    };
}

/**
 * The main colours in an image (e.g. the school's logo): strong, frequent
 * colours first, leaving out white, black and greys.
 */
export async function coloursFromImage(
    src: string,
    count = 4,
): Promise<string[]> {
    const image = new Image();
    image.crossOrigin = 'anonymous';
    image.src = src;
    await image.decode();

    const size = 64;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d', { willReadFrequently: true });

    if (!context) {
        return [];
    }

    context.drawImage(image, 0, 0, size, size);
    const { data } = context.getImageData(0, 0, size, size);
    const buckets = new Map<
        string,
        { n: number; r: number; g: number; b: number }
    >();

    for (let i = 0; i < data.length; i += 4) {
        const [r, g, b, a] = [data[i], data[i + 1], data[i + 2], data[i + 3]];
        const max = Math.max(r, g, b);
        const min = Math.min(r, g, b);

        // Skip see-through, near-white, near-black and grey pixels.
        if (a < 200 || max < 40 || min > 225 || max - min < 40) {
            continue;
        }

        const key = `${r >> 5}-${g >> 5}-${b >> 5}`;
        const bucket = buckets.get(key) ?? { n: 0, r: 0, g: 0, b: 0 };
        bucket.n++;
        bucket.r += r;
        bucket.g += g;
        bucket.b += b;
        buckets.set(key, bucket);
    }

    const hex = (v: number) => Math.round(v).toString(16).padStart(2, '0');
    const picked: string[] = [];

    for (const bucket of [...buckets.values()].sort((x, y) => y.n - x.n)) {
        const colour = `#${hex(bucket.r / bucket.n)}${hex(bucket.g / bucket.n)}${hex(bucket.b / bucket.n)}`;

        if (picked.every((p) => contrast(p, colour) > 1.4)) {
            picked.push(colour);
        }

        if (picked.length === count) {
            break;
        }
    }

    return picked;
}
