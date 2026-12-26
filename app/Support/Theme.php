<?php

namespace App\Support;

use App\Models\Teacher;

/**
 * A site's colours. Two are chosen (Settings -> Banner & colour):
 *
 *  main     buttons, links, highlights  -> --color-accent-* (the colour is 600)
 *  sidebar  panel menu, login panel, hero -> --color-ink-* (the colour is 900)
 *
 * Every other shade is mixed from it with white or black, and written as
 * CSS variables on <body>, so every Tailwind class follows the site.
 */
final class Theme
{
    public const DEFAULT_MAIN = '#dc2626';

    public const DEFAULT_SIDEBAR = '#370c14';

    /** Ready-made pairs: [name, main, sidebar]. */
    public const PRESETS = [
        'red' => ['Red', '#dc2626', '#370c14'],
        'blue' => ['Blue', '#2563eb', '#172554'],
        'green' => ['Green', '#059669', '#052e25'],
        'teal' => ['Teal', '#0d9488', '#042f2e'],
        'purple' => ['Purple', '#7c3aed', '#2e1065'],
        'pink' => ['Pink', '#db2777', '#500724'],
        'orange' => ['Orange', '#ea580c', '#431407'],
        'slate' => ['Dark', '#0891b2', '#0f172a'],
    ];

    /** Shade => [mix with, amount]: w = white, b = black. */
    private const MAIN_STEPS = [
        50 => ['w', 0.94], 100 => ['w', 0.88], 200 => ['w', 0.75], 300 => ['w', 0.58], 400 => ['w', 0.36], 500 => ['w', 0.16],
        600 => ['w', 0.0], 700 => ['b', 0.16], 800 => ['b', 0.3], 900 => ['b', 0.44], 950 => ['b', 0.6],
    ];

    private const SIDEBAR_STEPS = [
        50 => ['w', 0.96], 100 => ['w', 0.9], 200 => ['w', 0.76], 300 => ['w', 0.58], 400 => ['w', 0.42], 500 => ['w', 0.3],
        600 => ['w', 0.2], 700 => ['w', 0.12], 800 => ['w', 0.06], 900 => ['w', 0.0], 950 => ['b', 0.35],
    ];

    public function __construct(public readonly string $main, public readonly string $sidebar) {}

    public static function for(?Teacher $site): self
    {
        return new self(
            self::valid($site?->brand_color) ?? self::DEFAULT_MAIN,
            self::valid($site?->sidebar_color) ?? self::DEFAULT_SIDEBAR,
        );
    }

    /**
     * CSS variables for style="..." on <body>.
     */
    public function css(): string
    {
        $vars = ['--color-brand: '.$this->main];

        foreach (self::MAIN_STEPS as $shade => [$with, $amount]) {
            $vars[] = "--color-accent-{$shade}: ".self::mix($this->main, $with, $amount);
        }

        foreach (self::SIDEBAR_STEPS as $shade => [$with, $amount]) {
            $vars[] = "--color-ink-{$shade}: ".self::mix($this->sidebar, $with, $amount);
        }

        return implode('; ', $vars);
    }

    /**
     * White text needs a colour dark enough: WCAG relative luminance.
     */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * Contrast of white text on this colour (1 to 21).
     */
    public static function contrastWithWhite(string $hex): float
    {
        return 1.05 / (self::luminance($hex) + 0.05);
    }

    private static function valid(?string $hex): ?string
    {
        return is_string($hex) && preg_match('/^#[0-9a-f]{6}$/i', $hex) ? strtolower($hex) : null;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    private static function mix(string $hex, string $with, float $amount): string
    {
        $target = $with === 'w' ? 255 : 0;

        return '#'.implode('', array_map(
            fn (int $c) => str_pad(dechex((int) round($c + ($target - $c) * $amount)), 2, '0', STR_PAD_LEFT),
            self::rgb($hex),
        ));
    }
}
