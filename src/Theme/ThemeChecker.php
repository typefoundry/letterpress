<?php

namespace Typefoundry\Letterpress\Theme;

use Typefoundry\Letterpress\Component\PropsResolver;
use Typefoundry\Letterpress\Component\UnknownComponentException;
use Typefoundry\Letterpress\Inspection\Accessibility\AccessibilityChecker;

/**
 * The mistakes of a theme that would go unnoticed: a color mail clients cannot show, a typo of a token or of a
 * component, two tokens that are read one on the other and are too close.
 */
final class ThemeChecker
{
    /** The colors of the tokens: hex, what every mail client shows and what email_tint() and the dark mode compute with */
    private const HEX_PATTERN = '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i';

    /** The props of the built-in components that take a token or a color */
    public const COLOR_PROPS = ['background', 'color', 'darkBackground', 'darkColor', 'darkBorder'];

    /**
     * The tokens read one on the other: the text, the background, a description for the message.
     * The dark mode is checked with the dark colors over the light ones.
     */
    public const CONTRAST_PAIRS = [
        ['on-primary', 'primary', 'the text of the buttons'],
        ['on-secondary', 'secondary', 'the text on the secondary color'],
        ['text', 'surface', 'the text on the sheet'],
        ['text', 'background', 'the text on the background'],
        ['heading', 'surface', 'the headings on the sheet'],
        ['muted', 'surface', 'the muted text on the sheet'],
        ['muted', 'background', 'the muted text on the background'],
        ['link', 'surface', 'the links on the sheet'],
    ];

    /** WCAG 2, AA: normal text 4.5:1, large text and controls 3:1 */
    private const AA = 4.5;
    private const LARGE = 3.0;

    /** The named colors of CSS */
    private const NAMED_COLORS = ['aliceblue', 'antiquewhite', 'aqua', 'aquamarine', 'azure', 'beige', 'bisque', 'black', 'blanchedalmond', 'blue', 'blueviolet', 'brown', 'burlywood', 'cadetblue', 'chartreuse', 'chocolate', 'coral', 'cornflowerblue', 'cornsilk', 'crimson', 'cyan', 'darkblue', 'darkcyan', 'darkgoldenrod', 'darkgray', 'darkgreen', 'darkgrey', 'darkkhaki', 'darkmagenta', 'darkolivegreen', 'darkorange', 'darkorchid', 'darkred', 'darksalmon', 'darkseagreen', 'darkslateblue', 'darkslategray', 'darkslategrey', 'darkturquoise', 'darkviolet', 'deeppink', 'deepskyblue', 'dimgray', 'dimgrey', 'dodgerblue', 'firebrick', 'floralwhite', 'forestgreen', 'fuchsia', 'gainsboro', 'ghostwhite', 'gold', 'goldenrod', 'gray', 'green', 'greenyellow', 'grey', 'honeydew', 'hotpink', 'indianred', 'indigo', 'ivory', 'khaki', 'lavender', 'lavenderblush', 'lawngreen', 'lemonchiffon', 'lightblue', 'lightcoral', 'lightcyan', 'lightgoldenrodyellow', 'lightgray', 'lightgreen', 'lightgrey', 'lightpink', 'lightsalmon', 'lightseagreen', 'lightskyblue', 'lightslategray', 'lightslategrey', 'lightsteelblue', 'lightyellow', 'lime', 'limegreen', 'linen', 'magenta', 'maroon', 'mediumaquamarine', 'mediumblue', 'mediumorchid', 'mediumpurple', 'mediumseagreen', 'mediumslateblue', 'mediumspringgreen', 'mediumturquoise', 'mediumvioletred', 'midnightblue', 'mintcream', 'mistyrose', 'moccasin', 'navajowhite', 'navy', 'oldlace', 'olive', 'olivedrab', 'orange', 'orangered', 'orchid', 'palegoldenrod', 'palegreen', 'paleturquoise', 'palevioletred', 'papayawhip', 'peachpuff', 'peru', 'pink', 'plum', 'powderblue', 'purple', 'rebeccapurple', 'red', 'rosybrown', 'royalblue', 'saddlebrown', 'salmon', 'sandybrown', 'seagreen', 'seashell', 'sienna', 'silver', 'skyblue', 'slateblue', 'slategray', 'slategrey', 'snow', 'springgreen', 'steelblue', 'tan', 'teal', 'thistle', 'tomato', 'turquoise', 'violet', 'wheat', 'white', 'whitesmoke', 'yellow', 'yellowgreen', 'transparent', 'currentcolor', 'inherit'];

    public static function isHex(string $value): bool
    {
        return 1 === preg_match(self::HEX_PATTERN, $value);
    }

    /**
     * A color CSS understands: hex, rgb(), hsl(), a name. Not a token.
     */
    public static function isCssColor(string $value): bool
    {
        $value = strtolower(trim($value));

        return 1 === preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value)
            || 1 === preg_match('/^(?:rgb|rgba|hsl|hsla)\([^()]*\)$/', $value)
            || \in_array($value, self::NAMED_COLORS, true);
    }

    /**
     * The mistakes of the options of a theme, as the configuration gives them: colors that are not hex, dark colors
     * of tokens the theme does not have, levels of headings that do not exist.
     *
     * @param array<string, mixed>     $colors     all the colors of the theme, the defaults with them
     * @param array<string, mixed>     $darkColors
     * @param array<int|string, mixed> $headings
     *
     * @return list<string>
     */
    public static function optionErrors(array $colors, array $darkColors, array $headings = []): array
    {
        $errors = [];
        foreach (['colors' => $colors, 'dark_colors' => $darkColors] as $option => $values) {
            foreach ($values as $token => $value) {
                if (!\is_string($value) || !self::isHex($value)) {
                    $errors[] = \sprintf('%s.%s: "%s" is not a hex color (#4f46e5): mail clients do not all show rgb(), oklch(), names or CSS variables, and the tints and the dark mode are computed from hex', $option, $token, \is_scalar($value) ? $value : get_debug_type($value));
                }
            }
        }
        foreach (array_keys($darkColors) as $token) {
            if (!isset($colors[$token])) {
                $errors[] = \sprintf('dark_colors.%s: the theme has no color "%s"%s', $token, $token, self::didYouMean((string) $token, array_keys($colors)));
            }
        }
        foreach (array_keys($headings) as $level) {
            if (!\in_array((int) $level, [1, 2, 3, 4, 5, 6], true) || (string) (int) $level !== (string) $level) {
                $errors[] = \sprintf('headings.%s: the levels are 1 to 6', $level);
            }
        }

        return $errors;
    }

    /**
     * The mistakes of the defaults (components) and the variants of a theme: a component that does not exist, a prop
     * its class does not have, a color prop that is neither a token nor a color.
     *
     * @param array<string, array<string, mixed>>                $components
     * @param array<string, array<string, array<string, mixed>>> $variants
     * @param array<string, class-string|null>                   $known      name → class; null: a template without class
     * @param array<string, string>                              $colors     the tokens of the theme
     *
     * @return list<string>
     */
    public static function componentErrors(array $components, array $variants, array $known, array $colors): array
    {
        $errors = [];
        $check = static function (string $path, string $component, array $props) use (&$errors, $known, $colors): void {
            // Every component: its props are of some of them, a color prop is still a color
            if (PropsResolver::ANY === $component) {
                $all = [];
                foreach ($known as $class) {
                    if (null !== $class) {
                        array_push($all, ...self::props($class));
                    }
                }
                foreach ($props as $prop => $value) {
                    $prop = PropsResolver::internalName((string) $prop);
                    if (!\in_array($prop, $all, true) && !self::isAttribute($prop)) {
                        $errors[] = \sprintf('%s.%s: no component has the prop "%s"%s', $path, PropsResolver::templateName($prop), PropsResolver::templateName($prop), self::didYouMean($prop, array_values(array_unique($all))));
                    }
                }

                return;
            }
            if (!\array_key_exists($component, $known)) {
                $errors[] = \sprintf('%s: no component <%s>%s', $path, $component, self::didYouMean($component, array_keys($known), '<%s>'));

                return;
            }
            $class = $known[$component];
            $names = null !== $class ? self::props($class) : null;
            foreach ($props as $prop => $value) {
                $prop = PropsResolver::internalName((string) $prop);
                if (null !== $names && !\in_array($prop, $names, true) && !self::isAttribute($prop)) {
                    $errors[] = \sprintf('%s.%s: <%s> has no prop "%s"%s', $path, PropsResolver::templateName($prop), $component, PropsResolver::templateName($prop), self::didYouMean($prop, $names));

                    continue;
                }
                if (null !== $class && \in_array($prop, self::COLOR_PROPS, true) && \is_string($value) && '' !== $value
                    && !isset($colors[$value]) && !self::isCssColor($value)
                ) {
                    $errors[] = \sprintf('%s.%s: "%s" is neither a color token of the theme nor a CSS color%s', $path, $prop, $value, self::didYouMean($value, array_keys($colors)));
                }
            }
        };

        foreach ($components as $component => $props) {
            $check('components.'.$component, (string) $component, $props);
        }
        foreach ($variants as $component => $named) {
            foreach ($named as $variant => $props) {
                $check('variants.'.$component.'.'.$variant, (string) $component, $props);
            }
        }

        return $errors;
    }

    /**
     * A prop value of a built-in component that should be a color: "" when it is one, the message when not.
     */
    public static function colorPropError(Theme $theme, string $value): string
    {
        // A substitution ({{Color}}, $color) is filled when the e-mail is sent
        if ('' === $value || isset($theme->colors[$value]) || self::isCssColor($value) || 1 === preg_match('/\{\{|\{%|\$|\[\[/', $value)) {
            return '';
        }

        return \sprintf('"%s" is neither a color token of the theme nor a CSS color', $value).self::didYouMean($value, array_keys($theme->colors));
    }

    /**
     * The pairs of tokens of CONTRAST_PAIRS read one on the other with too little contrast, in the light colors and,
     * with a dark mode, in the dark ones.
     *
     * @return list<array{text: string, background: string, ratio: float, dark: bool, error: bool, description: string}>
     */
    public static function contrastIssues(Theme $theme): array
    {
        $issues = [];
        $modes = [false => $theme->colors];
        if ($theme->hasDarkMode()) {
            $modes[true] = [...$theme->colors, ...$theme->darkColors];
        }
        foreach ($modes as $dark => $colors) {
            foreach (self::CONTRAST_PAIRS as [$text, $background, $description]) {
                if (!isset($colors[$text], $colors[$background])) {
                    continue;
                }
                // In the dark mode, only the pairs it changes
                if ($dark && !isset($theme->darkColors[$text]) && !isset($theme->darkColors[$background])) {
                    continue;
                }
                $a = AccessibilityChecker::parseColor($colors[$text]);
                $b = AccessibilityChecker::parseColor($colors[$background]);
                if (null === $a || null === $b) {
                    continue;
                }
                $ratio = AccessibilityChecker::contrast($a, $b);
                if ($ratio < self::AA) {
                    $issues[] = ['text' => $text, 'background' => $background, 'ratio' => round($ratio, 2), 'dark' => (bool) $dark, 'error' => $ratio < self::LARGE, 'description' => $description];
                }
            }
        }

        return $issues;
    }

    /**
     * The public properties of a component class: its props.
     *
     * @param class-string $class
     *
     * @return list<string>
     */
    private static function props(string $class): array
    {
        if (!class_exists($class)) {
            return [];
        }
        $props = [];
        foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic()) {
                $props[] = $property->getName();
            }
        }

        return $props;
    }

    /** Given to the main tag of a component: class, style, id, data-*, aria-* */
    private static function isAttribute(string $name): bool
    {
        return \in_array($name, ['class', 'style', 'id', 'title', 'dir', 'lang'], true) || str_starts_with($name, 'data-') || str_starts_with($name, 'aria-');
    }

    /**
     * @param list<string> $names
     */
    private static function didYouMean(string $name, array $names, string $format = '"%s"'): string
    {
        $suggestions = UnknownComponentException::suggest($name, $names);

        return [] !== $suggestions ? '. Did you mean '.implode(', ', array_map(static fn (string $s): string => \sprintf($format, $s), $suggestions)).'?' : '';
    }
}
