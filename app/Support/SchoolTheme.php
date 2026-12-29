<?php

namespace App\Support;

use App\Models\School;

/**
 * A school's colours, turned into the CSS variables the whole app uses.
 *
 * The main colour drives buttons, links and the active menu item. When it
 * is too light to read white text on (or to read as a link), a deeper
 * shade of it is used instead, so every school stays readable. The
 * highlight colour is used as chosen, with black or white text on it,
 * whichever reads better.
 */
final class SchoolTheme
{
    public const HEX = '/^#[0-9a-fA-F]{6}$/';

    /** Leseli's own colours, shown when a school has not chosen any. */
    public const DEFAULT_BRAND = '#2c3e6e';

    public const DEFAULT_ACCENT = '#e9b949';

    /** Close matches of the theme's surfaces in app.css. */
    private const WHITE = '#ffffff';

    private const PAPER = '#fbf9f4';

    private const INK = '#1d2536';

    private const DARK_CARD = '#1b2132';

    private const DARK_BG = '#141a2a';

    /** WCAG AA for normal text. */
    private const READABLE = 4.5;

    /**
     * @return array{brand: string|null, accent: string|null, css: string}|null
     */
    public static function for(?School $school): ?array
    {
        if ($school === null || ($school->brand_color === null && $school->accent_color === null)) {
            return null;
        }

        return [
            'brand' => $school->brand_color,
            'accent' => $school->accent_color,
            'css' => self::css($school->brand_color, $school->accent_color),
        ];
    }

    public static function css(?string $brand, ?string $accent): string
    {
        $light = [];
        $dark = [];

        if ($brand !== null && preg_match(self::HEX, $brand)) {
            $brand = strtolower($brand);
            $primary = self::readable($brand, self::WHITE);
            $darkPrimary = self::readable($brand, self::DARK_CARD);

            $light = [
                'brand' => $brand,
                'primary' => $primary,
                'primary-foreground' => self::WHITE,
                'ring' => self::mix($primary, self::WHITE, 0.4),
                'accent' => self::mix($brand, self::PAPER, 0.9),
                'sidebar-primary' => $primary,
                'sidebar-primary-foreground' => self::WHITE,
                'sidebar-accent' => self::mix($brand, self::PAPER, 0.86),
                'sidebar-ring' => self::mix($primary, self::WHITE, 0.4),
                'print-brand' => $primary,
            ];
            $dark = [
                'brand' => $brand,
                'primary' => $darkPrimary,
                'primary-foreground' => self::DARK_BG,
                'ring' => self::mix($darkPrimary, self::DARK_BG, 0.4),
                'accent' => self::mix($brand, self::DARK_CARD, 0.8),
                'sidebar-primary' => $darkPrimary,
                'sidebar-primary-foreground' => self::DARK_BG,
                'sidebar-accent' => self::mix($brand, self::DARK_CARD, 0.78),
                'sidebar-ring' => self::mix($darkPrimary, self::DARK_BG, 0.4),
                'print-brand' => $primary,
            ];
        }

        $accent = $accent !== null && preg_match(self::HEX, $accent) ? strtolower($accent) : null;

        // Without a highlight colour, or with one too pale to see on white
        // (a "green and white" school), buttons use the main colour rather
        // than Leseli's yellow.
        if (isset($light['primary']) && ($accent === null || self::contrast($accent, self::WHITE) < 1.5)) {
            $light['highlight'] = $light['primary'];
            $light['highlight-foreground'] = self::WHITE;
            $dark['highlight'] = $dark['primary'];
            $dark['highlight-foreground'] = self::DARK_BG;
        }

        if ($accent !== null) {
            if (! isset($light['highlight'])) {
                $light['highlight'] = $dark['highlight'] = $accent;
                $light['highlight-foreground'] = $dark['highlight-foreground'] = self::textOn($accent);
            }
            $light['print-accent'] = $dark['print-accent'] = $accent;
            $light['print-accent-text'] = $dark['print-accent-text'] = self::textOn($accent);
        }

        if ($light === []) {
            return '';
        }

        // The coloured stripe on printouts and ID cards: the school's colours
        // in place of Leseli's four crayons.
        if (isset($light['print-brand'])) {
            $stripe = [
                'print-stripe-1' => $light['print-brand'],
                'print-stripe-2' => $light['print-brand'],
                'print-stripe-3' => $light['print-brand'],
                'print-stripe-4' => $light['print-accent'] ?? $light['print-brand'],
            ];
            $light += $stripe;
            $dark += $stripe;
        }

        // Higher specificity than app.css (:root and .dark), whatever order
        // the stylesheets load in.
        return 'html:root{'.self::vars($light).'}html.dark:root{'.self::vars($dark).'}';
    }

    /**
     * The colour itself if text in it reads on $background, otherwise the
     * nearest shade (darker on light backgrounds, lighter on dark) that does.
     */
    public static function readable(string $hex, string $background, float $target = self::READABLE): string
    {
        $towards = self::luminance($background) > 0.5 ? '#000000' : '#ffffff';

        for ($step = 0; $step <= 20; $step++) {
            $shade = self::mix($hex, $towards, $step * 0.05);

            if (self::contrast($shade, $background) >= $target) {
                return $shade;
            }
        }

        return $towards;
    }

    /** Ink or white, whichever reads better on the colour. */
    public static function textOn(string $hex): string
    {
        return self::contrast($hex, self::INK) >= self::contrast($hex, self::WHITE) ? self::INK : self::WHITE;
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** $amount of $b mixed into $a (0 = all $a, 1 = all $b). */
    public static function mix(string $a, string $b, float $amount): string
    {
        [$ar, $ag, $ab] = self::rgb($a);
        [$br, $bg, $bb] = self::rgb($b);

        return sprintf(
            '#%02x%02x%02x',
            (int) round($ar + ($br - $ar) * $amount),
            (int) round($ag + ($bg - $ag) * $amount),
            (int) round($ab + ($bb - $ab) * $amount),
        );
    }

    private static function luminance(string $hex): float
    {
        $channel = function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        [$r, $g, $b] = self::rgb($hex);

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }

    /**
     * @return array{int, int, int}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /**
     * @param  array<string, string>  $vars
     */
    private static function vars(array $vars): string
    {
        return implode('', array_map(fn ($name, $value) => "--{$name}:{$value};", array_keys($vars), $vars));
    }
}
