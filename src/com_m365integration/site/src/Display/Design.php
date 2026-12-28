<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Site\Display;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The design of the front end, as chosen in the options: a look for each part
 * of the page (classes on the page's wrapper, see site.css) and two colours.
 *
 * Plain PHP without Joomla calls, so that it is unit tested as it is.
 *
 * @since  0.4.0
 */
final class Design
{
    /**
     * The look before 0.4.0: close to the template's own Bootstrap.
     *
     * @since  0.4.0
     */
    public const CLASSIC = 'classic';

    /**
     * Rounded cards with a soft shadow and round buttons.
     *
     * @since  0.4.0
     */
    public const SOFT = 'soft';

    /**
     * Rows separated by thin lines, no boxes.
     *
     * @since  0.4.0
     */
    public const MINIMAL = 'minimal';

    /**
     * Filled blocks in the accent colour.
     *
     * @since  0.4.0
     */
    public const BOLD = 'bold';

    /**
     * Every design, the default first.
     *
     * @since  0.4.0
     */
    public const ALL = [self::CLASSIC, self::SOFT, self::MINIMAL, self::BOLD];

    /**
     * Option value of a part that follows the option "Design".
     *
     * @since  0.4.0
     */
    public const INHERIT = 'inherit';

    /**
     * The parts of the page that take a design of their own, with the value
     * each has until one is saved: round buttons on an otherwise classic page.
     *
     * @since  0.4.0
     */
    public const PARTS = [
        'buttons' => self::SOFT,
        'cards'   => self::INHERIT,
        'filters' => self::INHERIT,
        'month'   => self::INHERIT,
    ];

    /**
     * The design for a stored option value: the default for anything unknown.
     *
     * @param   mixed  $value  Option value.
     *
     * @return  string
     *
     * @since   0.4.0
     */
    public static function name(mixed $value): string
    {
        $value = \is_string($value) ? strtolower(trim($value)) : '';

        return \in_array($value, self::ALL, true) ? $value : self::CLASSIC;
    }

    /**
     * The design of one part: its own when one is chosen, otherwise the page's.
     *
     * @param   string  $part    One of the keys of PARTS.
     * @param   mixed   $value   Option value of the part: null or '' when never saved (Joomla's
     *                           Registry does not tell them apart), "inherit" for "as the design".
     * @param   mixed   $design  Option "Design".
     *
     * @return  string
     *
     * @since   0.4.0
     */
    public static function part(string $part, mixed $value, mixed $design): string
    {
        if ($value === null || $value === '') {
            $value = self::PARTS[$part] ?? self::INHERIT;
        }

        $value = \is_string($value) ? strtolower(trim($value)) : '';

        return \in_array($value, self::ALL, true) ? $value : self::name($design);
    }

    /**
     * The classes of the page's wrapper: the design of the page and of each part.
     *
     * @param   mixed                 $design  Option "Design".
     * @param   array<string, mixed>  $parts   Option values by part (see PARTS); parts left out were never saved.
     *
     * @return  string
     *
     * @since   0.4.0
     */
    public static function classes(mixed $design, array $parts = []): string
    {
        $classes = ['m365integration-design-' . self::name($design)];

        foreach (array_keys(self::PARTS) as $part) {
            $classes[] = 'm365integration-d-' . $part . '-' . self::part($part, $parts[$part] ?? null, $design);
        }

        return implode(' ', $classes);
    }

    /**
     * A colour as "#rrggbb", or an empty string when the value is not one
     * ("#rgb" is written out; anything else, names included, is refused).
     *
     * @param   mixed  $value  Option value.
     *
     * @return  string
     *
     * @since   0.4.0
     */
    public static function colour(mixed $value): string
    {
        $value = \is_string($value) ? strtolower(trim($value)) : '';

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }

        return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : '';
    }

    /**
     * The text colour to read on a colour: white, or near black on light colours
     * (whichever has the higher WCAG contrast).
     *
     * @param   string  $hex  Colour as "#rrggbb".
     *
     * @return  string
     *
     * @since   0.4.0
     */
    public static function textOn(string $hex): string
    {
        $hex = self::colour($hex);

        if ($hex === '') {
            return '#ffffff';
        }

        $channels = [];

        foreach ([1, 3, 5] as $offset) {
            $value      = hexdec(substr($hex, $offset, 2)) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }

        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        // Contrast with white against contrast with #1b1b1b (luminance 0.0109).
        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.0609) ? '#ffffff' : '#1b1b1b';
    }

    /**
     * The style rules that set the colours chosen in the options.
     *
     * Without an accent colour none is set: site.js then reads the colour the
     * template gives its primary buttons. Without a second colour the accent
     * colour is used for it (see site.css).
     *
     * @param   mixed  $accent     Option "Accent colour".
     * @param   mixed  $highlight  Option "Second colour".
     *
     * @return  string
     *
     * @since   0.4.0
     */
    public static function colourCss(mixed $accent, mixed $highlight): string
    {
        $accent    = self::colour($accent);
        $highlight = self::colour($highlight);
        $rules     = '';

        if ($accent !== '') {
            // "!important" so that it wins over the colour site.js sets on the element.
            $rules .= '--m365integration-accent:' . $accent . ' !important;'
                . '--m365integration-on-accent:' . self::textOn($accent) . ' !important;';
        }

        if ($highlight !== '') {
            $rules .= '--m365integration-highlight:' . $highlight . ';'
                . '--m365integration-on-highlight:' . self::textOn($highlight) . ';';
        }

        return $rules === '' ? '' : '.m365integration{' . $rules . '}';
    }
}
