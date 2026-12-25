<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Css\Stylesheets;
use Typefoundry\Letterpress\Infrastructure\Markdown\MarkdownRenderer;
use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;

/**
 * What a component rendered in PHP (RendersHtml) gets from the engine that renders the e-mail:
 * - its attributes: the props that are not its properties (class, style, id...);
 * - the theme of the e-mail, the escaping of the data, the warnings;
 * - what the components around it set for it, inherited() (the context of React): the content width of the Container,
 *   Section or Column it is in, the Row its columns are in, the color of the box. It gives its own to its children:
 *   children(['contentWidth' => 552]);
 * - its children: the content between its tags, rendered by the engine when asked.
 */
final class RenderContext
{
    /** The width in px the content has: of the Container, the Section, the Column it is in */
    public const CONTENT_WIDTH = 'contentWidth';

    /** The Row the columns are in: a State\RowContext */
    public const ROW = 'row';

    /** The Grid the columns are in: a State\GridContext */
    public const GRID = 'grid';

    /** The gap of the box around between the components right inside it: a State\StackContext (Rendering\Stack) */
    public const STACK = 'stack';

    /** The defaults of the boxes around for the components inside: <Section defaults="Button: big"> */
    public const DEFAULTS = 'defaults';

    /** The color of the text of the box around: the Text, H1…H6 and list items take it */
    public const COLOR = 'color';

    /** The alignment of the content of the box around: a Button without an align of its own takes it */
    public const ALIGN = 'align';

    /** The language of the document, ['lang' => 'ru', 'dir' => 'ltr'] of <Html>: <Body> repeats it inside */
    public const LANGUAGE = 'language';

    /** Inside a VML shape of Outlook (<Background>): Word shows no shape in the text of another, so no VML there */
    public const IN_VML = 'inVml';

    /**
     * @param array<string, mixed>                   $inherited what the components around set for their children
     * @param \Closure(array<string, mixed>): string $children  renders the content with what is set for it
     */
    public function __construct(
        public readonly string $component,
        private readonly ComponentAttributes $attributes,
        private readonly Theme $theme,
        private readonly DataEscaper $escaper,
        private readonly WarningCollector $warnings,
        private readonly array $inherited,
        private readonly \Closure $children,
        private readonly ?TemplateSyntax $syntax = null,
        private readonly MarkdownRenderer $markdown = new MarkdownRenderer(),
        private readonly ?Stylesheets $stylesheets = null,
        /** @var (\Closure(string): ?array{0: string, 1: string})|null the CSS the CSS frameworks make of a class */
        private readonly ?\Closure $frameworks = null,
    ) {
    }

    /**
     * The stylesheets of the e-mail being built: <Style href="..."> adds one.
     */
    public function stylesheets(): ?Stylesheets
    {
        return $this->stylesheets;
    }

    public function attributes(): ComponentAttributes
    {
        return $this->attributes;
    }

    /**
     * The same context with other children, attributes or inherited values: a component that renders another one with its
     * own content around (a Column of a Grid → a Column of its row → Section).
     *
     * @param \Closure(array<string, mixed>): string|null $children
     * @param array<string, mixed>                        $inherited what changes in what the components around set
     */
    public function with(?\Closure $children = null, ?ComponentAttributes $attributes = null, array $inherited = []): self
    {
        return new self(
            $this->component,
            $attributes ?? $this->attributes,
            $this->theme,
            $this->escaper,
            $this->warnings,
            [...$this->inherited, ...$inherited],
            $children ?? $this->children,
            $this->syntax,
            $this->markdown,
            $this->stylesheets,
            $this->frameworks,
        );
    }

    /**
     * A class of the list gives the color of the text, by the CSS of the CSS frameworks: text-primary, text-white/80,
     * text-[rgb(…)], an @utility with a color; not text-sm. Without a framework, none does.
     */
    public function classGivesColor(string $class): bool
    {
        if (null === $this->frameworks) {
            return false;
        }
        foreach (preg_split('/\s+/', trim($class)) ?: [] as $item) {
            $css = '' !== $item ? ($this->frameworks)($item) : null;
            if (null !== $css && '' === $css[0] && 1 === preg_match('/(?:^|;)\s*color\s*:/i', $css[1])) {
                return true;
            }
        }

        return false;
    }

    public function theme(): Theme
    {
        return $this->theme;
    }

    /**
     * The content between the tags of the component, HTML.
     *
     * @param array<string, mixed> $inherited what changes for the children: self::CONTENT_WIDTH, self::ROW (null: none)
     */
    public function children(array $inherited = []): string
    {
        return ($this->children)($inherited);
    }

    /**
     * A value a component around set for the ones inside: self::CONTENT_WIDTH, self::ROW, self::COLOR….
     */
    public function inherited(string $name): mixed
    {
        return $this->inherited[$name] ?? null;
    }

    public function contentWidth(): int
    {
        $width = $this->inherited(self::CONTENT_WIDTH);

        return null === $width ? $this->theme->containerWidth : (int) $width;
    }

    /**
     * A value of the data into the HTML: escaped, and the constructions of the template engine of the e-mail in it
     * neutralized ("{{x}}" in the name of a customer is no substitution). A string written by the template is
     * trusted, as it is in the engine.
     */
    public function e(mixed $value): string
    {
        $escaped = $this->escaper->escapeHtml($value);

        return \is_string($escaped) ? $escaped : (string) (\is_scalar($escaped) || $escaped instanceof \Stringable ? $escaped : '');
    }

    /**
     * The constructions of the template engine of the e-mail in a data string → markers, not escaped as HTML.
     */
    public function neutralize(string $value): string
    {
        return $this->escaper->neutralize($value);
    }

    /**
     * The children rendered without keeping them, nor their warnings: to count what they are made of.
     *
     * @param array<string, mixed> $inherited
     */
    public function probeChildren(array $inherited = []): void
    {
        $this->warnings->quietly(fn (): string => $this->children($inherited));
    }

    public function warn(string $message, string $hint = ''): void
    {
        $this->warnings->add($message, $hint);
    }

    public function hasSyntax(): bool
    {
        return null !== $this->syntax;
    }

    public function syntax(): TemplateSyntax
    {
        return $this->syntax ?? throw new \LogicException('The template engine of the e-mail is unknown: render it with EmailRenderer::render() or set "email_syntax"');
    }

    public function markdown(): MarkdownRenderer
    {
        return $this->markdown;
    }

    /**
     * padding="24 32", "md" (the spacing scale of the theme) → "24px 32px".
     */
    public function cssPadding(mixed $padding): string
    {
        return Sizes::cssPadding($this->lengths($padding));
    }

    /**
     * Tokens, rem, em and % in px: % of the width of the box around, as CSS counts the padding.
     */
    public function lengths(mixed $value): string
    {
        return Sizes::toPx($this->theme->space($value), $this->contentWidth(), $this->theme->fontSize);
    }

    /**
     * The padding on the left and on the right together, px.
     */
    public function paddingX(mixed $padding): int
    {
        return Sizes::horizontalPadding($this->lengths($padding));
    }

    /**
     * The class of the padding on phones: "16" → "lp-mp-16".
     */
    public function mobilePaddingClass(mixed $padding): string
    {
        // % of a phone screen is not known: such a padding is left to the CSS of the class
        $padding = $this->theme->space($padding);

        return str_contains($padding, '%') ? '' : Sizes::mobilePaddingClass(Sizes::toPx($padding, 0, $this->theme->fontSize));
    }

    /**
     * class="a {{ b }}" of a list: the empty ones dropped.
     *
     * @param list<mixed> $classes
     */
    public static function classes(array $classes): string
    {
        return implode(' ', array_filter($classes, static fn (mixed $class): bool => (bool) $class));
    }
}
