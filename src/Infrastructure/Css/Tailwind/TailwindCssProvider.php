<?php

namespace Typefoundry\Letterpress\Infrastructure\Css\Tailwind;

use Typefoundry\Letterpress\Cache\RenderCacheInterface;
use Typefoundry\Letterpress\Css\CssFrameworkInterface;
use Typefoundry\Letterpress\Css\CssParser;
use Typefoundry\Letterpress\Css\CssWarningsInterface;
use Typefoundry\Letterpress\Css\HeadCssInterface;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * Tailwind utility classes of the e-mail templates (tailwindphp/tailwindphp, Tailwind 4 in PHP).
 *
 * The CSS of Tailwind 4 is made for browsers: CSS variables, oklch() colors, rem, @layer. Mail clients support
 * none of them reliably, so the rules are built from the resolved properties of each class instead:
 * - variables are resolved by Tailwind (computedProperties), a value it cannot resolve is skipped;
 * - oklch() / oklab() become #rrggbb, rem become px;
 * - the variants: mobile: → a media query (max-width: the mobileBreakpoint of the theme), dark: → a media query
 *   (prefers-color-scheme: dark), a breakpoint (sm:, md:...) → a media query (min-width), hover: / focus: / active:.
 *   Their rules stay in <style> and get !important, as the inlined styles would win otherwise. Other variants
 *   (group-hover:...) and stacked ones are skipped, with a warning.
 *
 * E-mails are desktop-first: Outlook ignores @media, so the classes without a variant are for the desktop and
 * mobile: changes them for phones: class="text-2xl mobile:text-xl".
 *
 * The theme is the @theme of Tailwind: bg-primary, text-muted, font-sans are the colors and fonts of the theme.
 */
final class TailwindCssProvider implements CssFrameworkInterface, CssWarningsInterface, HeadCssInterface
{
    /** @var array<string, EmailWarning> of the last getCss() */
    private array $warnings = [];

    private const PSEUDO_CLASSES = ['hover' => ':hover', 'focus' => ':focus', 'active' => ':active'];

    /** Values that mail clients do not support */
    private const UNSUPPORTED_VALUE_PATTERN = '/\b(?:var|color-mix|env|light-dark)\(/i';

    /** @var array<string, array{0: string, 1: string}|null> theme and class → declarationsOf() */
    private array $classDeclarations = [];

    /** @var array<string, object> theme → compiler: the theme is the @theme of Tailwind */
    private array $compilers = [];

    /** @var array<string, array<string, string>> theme → breakpoint → min-width */
    private array $breakpoints = [];

    private readonly Themes $themes;

    public const MOBILE_VARIANT = 'mobile';

    /** dark: → @media (prefers-color-scheme: dark): Apple Mail, iOS, Outlook for Mac and phones; not Gmail */
    public const DARK_VARIANT = 'dark';

    /**
     * @param string $css more configuration of Tailwind: @theme, @utility...; @import "tailwindcss" is added
     */
    public function __construct(
        private readonly string $css = '',
        private readonly ?string $stateCacheFile = null,
        private readonly bool $remToPx = true,
        private readonly int $rootFontSize = 16,
        Theme|Themes $theme = new Theme(),
        /** The CSS by the classes of the e-mail and the theme: the same for every recipient */
        private readonly ?RenderCacheInterface $cache = null,
    ) {
        $this->themes = Themes::of($theme);
    }

    public function getCss(string $html): string
    {
        if (null === $this->cache || !$this->cache->cachesCss()) {
            return $this->build($html);
        }

        // The utilities apply by the class="" of the tags: the CSS is built of them alone, so it is the CSS of
        // the key, whatever the text of the e-mail
        $classes = self::classes($html);
        [$css, $this->warnings] = $this->cache->get(
            RenderCacheInterface::KIND_TAILWIND,
            [$this->themes->currentName(), $this->css, $this->remToPx, $this->rootFontSize, $classes],
            fn (): array => [$this->build('<div class="'.htmlspecialchars(implode(' ', $classes), \ENT_QUOTES).'"></div>'), $this->warnings],
        );

        return $css;
    }

    /**
     * The dark: classes for Outlook.com and Outlook for Windows 365 too, which ignore prefers-color-scheme and mark
     * the elements they recolor: [data-ogsc] for the colors of the text and the borders, [data-ogsb] for the
     * backgrounds. In <head>: these selectors match nothing when the e-mail is built, the inliner would drop them.
     */
    public function getHeadCss(string $html): string
    {
        $rules = [];
        foreach (CssParser::rules($this->getCss($html)) as ['selectors' => $selector, 'declarations' => $body, 'media' => $media]) {
            if (1 !== preg_match('/prefers-color-scheme\s*:\s*dark/i', $media)) {
                continue;
            }
            $declarations = array_map('trim', explode(';', $body));
            $text = array_filter($declarations, static fn (string $declaration): bool => 1 === preg_match('/^(?:color|border(?:-(?:top|right|bottom|left))?-color)\s*:/', $declaration));
            $background = array_filter($declarations, static fn (string $declaration): bool => 1 === preg_match('/^background(?:-color)?\s*:/', $declaration));
            if ([] !== $text) {
                $rules[] = '[data-ogsc] '.$selector.' { '.implode('; ', $text).' }';
            }
            if ([] !== $background) {
                $rules[] = '[data-ogsb] '.$selector.' { '.implode('; ', $background).' }';
            }
        }

        return implode("\n", $rules);
    }

    /**
     * The classes of the tags, each once, sorted; without the placeholders of the substitutions (SyntaxGuard),
     * which are new at each render.
     *
     * @return list<string>
     */
    public static function classes(string $html): array
    {
        preg_match_all('/\sclass\s*=\s*(["\'])(.*?)\1/is', $html, $matches);
        $classes = [];
        foreach ($matches[2] as $value) {
            foreach (preg_split('/\s+/', html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $class) {
                if (1 !== preg_match('/lpph[0-9a-f]{8}x/', $class)) {
                    $classes[$class] = true;
                }
            }
        }
        $classes = array_keys($classes);
        sort($classes, \SORT_STRING);

        return array_map('strval', $classes);
    }

    private function build(string $html): string
    {
        $compiler = $this->compiler();

        $rules = [];
        $pseudoRules = [];
        $mediaRules = [];
        $mobileRules = [];
        $darkRules = [];

        $this->warnings = [];

        /** @var list<string> $candidates */
        $candidates = $compiler->extractCandidates($html);
        foreach (array_unique($candidates) as $candidate) {
            $variants = self::splitVariants($candidate);
            $utility = (string) array_pop($variants);
            $variant = $variants[0] ?? null;

            $declarations = $this->declarations($compiler, $utility, null !== $variant);
            if ('' === $declarations) {
                continue;
            }
            if (\count($variants) > 1 || null !== $variant && !$this->isSupportedVariant($variant)) {
                $this->skip($candidate);

                continue;
            }
            $selector = '.'.self::escapeClassName($candidate);

            if (null === $variant) {
                $rules[] = $selector.' { '.$declarations.' }';
            } elseif (isset(self::PSEUDO_CLASSES[$variant])) {
                $pseudoRules[] = $selector.self::PSEUDO_CLASSES[$variant].' { '.$declarations.' }';
            } elseif (self::MOBILE_VARIANT === $variant) {
                $mobileRules[] = $selector.' { '.$declarations.' }';
            } elseif (self::DARK_VARIANT === $variant) {
                $darkRules[] = $selector.' { '.$declarations.' }';
            } elseif (isset($this->breakpoints()[$variant])) {
                $mediaRules[$variant][] = $selector.' { '.$declarations.' }';
            }
        }

        $css = [...$rules, ...$pseudoRules];
        // In the order of the breakpoints: the wider one wins
        foreach ($this->breakpoints() as $breakpoint => $minWidth) {
            if (isset($mediaRules[$breakpoint])) {
                $css[] = \sprintf("@media (min-width: %s) {\n%s\n}", $minWidth, implode("\n", $mediaRules[$breakpoint]));
            }
        }
        // Last: the phone wins
        if ([] !== $mobileRules) {
            $css[] = \sprintf(
                "@media only screen and (max-width: %dpx) {\n%s\n}",
                $this->themes->current()->mobileBreakpoint,
                implode("\n", $mobileRules),
            );
        }
        if ([] !== $darkRules) {
            $css[] = \sprintf("@media (prefers-color-scheme: dark) {\n%s\n}", implode("\n", $darkRules));
        }

        return implode("\n", $css);
    }

    /**
     * The CSS Tailwind makes of one class, for the box props (CssClassProps reads it): [mode, declarations], the mode
     * '' for no variant, 'mobile' or 'dark'; null for a class that is not of Tailwind or of another variant.
     * With the @theme of the current theme: p-8, p-md, rounded-xl, an @utility of the theme.
     *
     * @return array{0: string, 1: string}|null
     */
    public function declarationsOf(string $candidate): ?array
    {
        $key = $this->themes->currentName()."\0".$candidate;
        if (\array_key_exists($key, $this->classDeclarations)) {
            return $this->classDeclarations[$key];
        }
        $variants = self::splitVariants($candidate);
        $utility = (string) array_pop($variants);
        $mode = match ($variants) {
            [] => '',
            [self::MOBILE_VARIANT] => 'mobile',
            [self::DARK_VARIANT] => 'dark',
            default => null,
        };
        $declarations = null !== $mode ? $this->declarations($this->compiler(), $utility, false) : '';

        // No declarations of another variant
        return $this->classDeclarations[$key] = '' !== $declarations ? [(string) $mode, $declarations] : null;
    }

    /**
     * "sm:hover:p-4" → ["sm", "hover", "p-4"]; ":" inside [] and () belongs to the value: "bg-[url(a:b)]".
     *
     * @return list<string>
     */
    public static function splitVariants(string $candidate): array
    {
        $parts = [];
        $depth = 0;
        $current = '';
        $length = \strlen($candidate);

        for ($i = 0; $i < $length; ++$i) {
            $char = $candidate[$i];
            if ('[' === $char || '(' === $char) {
                ++$depth;
            } elseif (']' === $char || ')' === $char) {
                $depth = max(0, $depth - 1);
            } elseif (':' === $char && 0 === $depth) {
                $parts[] = $current;
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;

        return $parts;
    }

    /**
     * A class name as a CSS selector, CSS.escape() of the CSSOM: "sm:w-1/2" → "sm\:w-1\/2".
     */
    public static function escapeClassName(string $name): string
    {
        $escaped = '';
        $characters = mb_str_split($name);

        foreach ($characters as $index => $char) {
            $isDigit = ctype_digit($char);
            if ($isDigit && (0 === $index || (1 === $index && '-' === $characters[0]))) {
                $escaped .= \sprintf('\\%x ', \ord($char));
            } elseif ($isDigit || ctype_alpha($char) || '-' === $char || '_' === $char || \strlen($char) > 1) {
                $escaped .= $char;
            } else {
                $escaped .= '\\'.$char;
            }
        }

        return $escaped;
    }

    private function declarations(object $compiler, string $utility, bool $important): string
    {
        try {
            /** @var array<string, string> $properties */
            $properties = $compiler->computedProperties($utility);
        } catch (\Throwable) {
            // Not a Tailwind class: any other class of the template
            return '';
        }

        $declarations = [];
        foreach ($properties as $property => $value) {
            if (str_starts_with((string) $property, '--')) {
                continue;
            }
            // border, border-t: the style of Tailwind is its @property, solid unless border-dashed... gives another
            $value = str_replace('var(--tw-border-style)', 'solid', (string) $value);
            $value = $this->emailValue($value);
            if (1 === preg_match(self::UNSUPPORTED_VALUE_PATTERN, $value)) {
                continue;
            }
            foreach (self::physical((string) $property, $value) as $physicalProperty => $physicalValue) {
                $declarations[] = $physicalProperty.': '.$physicalValue.($important ? ' !important' : '');
            }
        }

        return implode('; ', $declarations);
    }

    /**
     * The logical properties of Tailwind 4 as the physical ones, left to right: px-4 is padding-inline, which Gmail,
     * Outlook and Yahoo do not support (Can I email); padding-left and padding-right they do.
     *
     * @return array<string, string>
     */
    public static function physical(string $property, string $value): array
    {
        $sides = ['inline' => ['left', 'right'], 'block' => ['top', 'bottom']];
        $edges = ['inline-start' => 'left', 'inline-end' => 'right', 'block-start' => 'top', 'block-end' => 'bottom'];

        // padding-inline: 16px, margin-block: 8px 0, inset-inline: 0
        if (1 === preg_match('/^(padding|margin|inset|scroll-margin|scroll-padding)-(inline|block)$/', $property, $m)) {
            $values = preg_split('/\s+(?![^(]*\))/', trim($value)) ?: [$value];
            [$first, $second] = $sides[$m[2]];
            $prefix = 'inset' === $m[1] ? '' : $m[1].'-';

            return [$prefix.$first => $values[0], $prefix.$second => $values[1] ?? $values[0]];
        }
        // padding-inline-start, margin-block-end, inset-inline-start
        if (1 === preg_match('/^(padding|margin|inset|scroll-margin|scroll-padding)-((?:inline|block)-(?:start|end))$/', $property, $m)) {
            return [('inset' === $m[1] ? '' : $m[1].'-').$edges[$m[2]] => $value];
        }
        // border-inline-width, border-block-color, border-inline-start-width
        if (1 === preg_match('/^border-(inline|block)(?:-(start|end))?(?:-(width|color|style))?$/', $property, $m, \PREG_UNMATCHED_AS_NULL)) {
            $suffix = null !== $m[3] ? '-'.$m[3] : '';
            if (null !== $m[2]) {
                return ['border-'.$edges[$m[1].'-'.$m[2]].$suffix => $value];
            }

            return ['border-'.$sides[$m[1]][0].$suffix => $value, 'border-'.$sides[$m[1]][1].$suffix => $value];
        }
        // rounded-s-lg: border-start-start-radius
        if (1 === preg_match('/^border-(start|end)-(start|end)-radius$/', $property, $m)) {
            return ['border-'.('start' === $m[1] ? 'top' : 'bottom').'-'.('start' === $m[2] ? 'left' : 'right').'-radius' => $value];
        }
        // size-*, w-*: inline-size, block-size
        if (1 === preg_match('/^(min-|max-)?(inline|block)-size$/', $property, $m)) {
            return [$m[1].('inline' === $m[2] ? 'width' : 'height') => $value];
        }

        return [$property => $value];
    }

    private function emailValue(string $value): string
    {
        $value = OklchColorConverter::convertValue($value);
        if (!$this->remToPx) {
            return $value;
        }

        return (string) preg_replace_callback(
            '/(?<![\w.-])(-?\d*\.?\d+)rem\b/',
            fn (array $m): string => rtrim(rtrim(number_format((float) $m[1] * $this->rootFontSize, 2, '.', ''), '0'), '.').'px',
            $value,
        );
    }

    /**
     * @return array<string, string>
     */
    private function breakpoints(): array
    {
        $theme = $this->themes->currentName();
        if (!isset($this->breakpoints[$theme])) {
            /** @var array<string, string> $breakpoints */
            $breakpoints = $this->compiler()->breakpoints();
            $this->breakpoints[$theme] = array_map(fn (string $value): string => $this->emailValue($value), $breakpoints);
        }

        return $this->breakpoints[$theme];
    }

    private function compiler(): object
    {
        $theme = $this->themes->currentName();
        if (!isset($this->compilers[$theme])) {
            if (!class_exists(\TailwindPHP\tw::class)) {
                throw new \LogicException('Tailwind in e-mails requires "composer require tailwindphp/tailwindphp"');
            }
            // A state for each theme: tailwind-state.php, tailwind-state.dark.php
            $stateCacheFile = null === $this->stateCacheFile || $theme === $this->themes->getDefaultName()
                ? $this->stateCacheFile
                : (string) preg_replace('/(\.php)?$/', '.'.$theme.'$1', $this->stateCacheFile, 1);
            $options = null !== $stateCacheFile ? ['stateCacheFile' => $stateCacheFile] : [];
            $css = str_contains($this->css, '@import "tailwindcss"') ? $this->css : '@import "tailwindcss"; '.$this->css;
            // The theme after the import, so the @theme of the configuration can change it
            $css = (string) preg_replace('/@import "tailwindcss";/', '$0 '.addcslashes($this->themes->current()->tailwindTheme(), '\\$'), $css, 1);
            $this->compilers[$theme] = \TailwindPHP\tw::compile($css, $options);
        }

        return $this->compilers[$theme];
    }

    public function getWarnings(): array
    {
        return array_values($this->warnings);
    }

    private function isSupportedVariant(string $variant): bool
    {
        return self::MOBILE_VARIANT === $variant
            || self::DARK_VARIANT === $variant
            || isset(self::PSEUDO_CLASSES[$variant])
            || isset($this->breakpoints()[$variant]);
    }

    private function skip(string $candidate): void
    {
        $message = 'Tailwind classes with variants other than mobile:, dark:, sm:/md:/..., hover:, focus:, active: are skipped: '
            .'group-hover:, peer-*: and the like are not supported by mail clients, stacked variants (mobile:hover:) are not supported here';
        $previous = $this->warnings[$message] ?? null;
        $this->warnings[$message] = new EmailWarning(
            EmailWarning::WARNING,
            $message,
            $previous->hint ?? \sprintf('Found: class "%s".', $candidate),
            ($previous->count ?? 0) + 1,
        );
    }
}
