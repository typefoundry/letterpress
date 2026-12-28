<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Component\ConstructorComponentFactory;
use Typefoundry\Letterpress\Component\PropsMounter;
use Typefoundry\Letterpress\Component\PropsPipeline;
use Typefoundry\Letterpress\Component\PropsResolver;
use Typefoundry\Letterpress\Components\Main\Column;
use Typefoundry\Letterpress\Components\Main\Row;
use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Css\CssProviderInterface;
use Typefoundry\Letterpress\Css\ResponsiveCssProvider;
use Typefoundry\Letterpress\Css\Stylesheets;
use Typefoundry\Letterpress\Css\StylesheetsCssProvider;
use Typefoundry\Letterpress\Css\ThemeCssProvider;
use Typefoundry\Letterpress\Infrastructure\Css\FileCssProvider;
use Typefoundry\Letterpress\Infrastructure\Markdown\MarkdownRenderer;
use Typefoundry\Letterpress\Inspection\Lint\WarningCollector;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * An e-mail written in PHP, without a template engine, as in React Email:
 *
 *     $email = h(Html::class, [],
 *         h(Body::class, [],
 *             h(Container::class, ['padding' => 32],
 *                 h(Heading::class, [], 'Hi, '.$name),
 *                 h(Button::class, ['href' => $url], 'Pay'),
 *             ),
 *         ),
 *     );
 *     $built = (new ElementRenderer($themes))->render($email, TemplateSyntax::SIMPLE);
 *
 * The tree is rendered (each component writes its HTML), then built as every e-mail is: the CSS of the components
 * and of the theme, inlined, the text version, minified, checked (EmailProcessor).
 */
final class ElementRenderer
{
    private readonly Themes $themes;

    private readonly EmailProcessor $processor;

    private readonly DataEscaper $escaper;

    private readonly WarningCollector $warnings;

    /** @var array<class-string, string> class → name of the component */
    private array $names = [];

    /** The layout key of the classes of the components around: .list .card of the stylesheets */
    private const CLASSES = 'classes';

    /** The classes of the stylesheets of the application that are box props */
    private readonly CssClassProps $cssClasses;

    /** The CSS frameworks among the CSS providers (Tailwind): their classes on a box are the props */
    private readonly ?\Closure $frameworks;

    /** The stylesheets the e-mail being built adds for itself: <Style href="..."> */
    private readonly Stylesheets $stylesheets;

    /** The props of a component, as every adapter resolves and checks them */
    private readonly PropsPipeline $propsPipeline;

    /**
     * @param iterable<CssProviderInterface>  $cssProviders     more CSS: the stylesheets of the application, Tailwind
     * @param (\Closure(string): string)|null $stylesheetLoader the CSS of <Style href>; by default the file of the href
     */
    public function __construct(
        Theme|Themes $theme = new Theme(),
        iterable $cssProviders = [],
        ?EmailProcessor $processor = null,
        private readonly MarkdownRenderer $markdown = new MarkdownRenderer(),
        ?\Closure $stylesheetLoader = null,
    ) {
        $this->themes = Themes::of($theme);
        $cssProviders = [...$cssProviders];
        $this->cssClasses = CssClassProps::ofProviders($cssProviders);
        $this->stylesheets = new Stylesheets($stylesheetLoader ?? static fn (string $href): string => is_file($href)
            ? (string) file_get_contents($href)
            : throw new \RuntimeException(\sprintf('No stylesheet "%s"', $href)));
        $this->cssClasses->setStylesheets($this->stylesheets);
        $this->frameworks = PropsResolver::frameworks($cssProviders);
        $this->processor = $processor ?? new EmailProcessor([
            new FileCssProvider([BuiltinComponents::stylesheet()]),
            new ThemeCssProvider($this->themes),
            new ResponsiveCssProvider($this->themes),
            ...$cssProviders,
            new StylesheetsCssProvider($this->stylesheets, $this->themes),
        ]);
        $this->escaper = new DataEscaper();
        $this->warnings = new WarningCollector();
        $this->propsPipeline = new PropsPipeline($this->themes, $this->warnings, $this->cssClasses, $this->frameworks);
    }

    /**
     * The built e-mail: HTML, the text version, the warnings.
     *
     * @param TemplateSyntax $syntax the template engine of the mail service the e-mail is sent with: its substitutions are kept
     * @param string|null    $theme  the name of the theme, the default one without it
     */
    public function render(Element $email, TemplateSyntax $syntax = TemplateSyntax::NONE, ?string $theme = null): RenderedEmail
    {
        return $this->themes->with($theme ?? $this->themes->getDefaultName(), function () use ($email, $syntax): RenderedEmail {
            $this->warnings->flush();
            $this->stylesheets->reset();
            if ('' !== $this->themes->current()->stylesheet) {
                $this->stylesheets->addCss('@theme', $this->themes->current()->stylesheet);
            }
            $this->escaper->begin($syntax);
            try {
                $html = $this->renderElement($email, [], $syntax);
            } finally {
                $this->escaper->end();
            }

            return $this->processor->process($html, $syntax, true, $this->warnings->flush());
        });
    }

    /**
     * The HTML of the tree alone, not built: no CSS, not inlined.
     */
    public function renderHtml(Element $element, TemplateSyntax $syntax = TemplateSyntax::NONE): string
    {
        $this->escaper->begin($syntax);
        try {
            return $this->renderElement($element, [], $syntax);
        } finally {
            $this->escaper->end();
        }
    }

    /**
     * @param array<string, mixed> $layout what the components around set
     */
    private function renderElement(Element $element, array $layout, TemplateSyntax $syntax): string
    {
        $class = $element->component;
        if (!is_a($class, RendersHtml::class, true)) {
            throw new \LogicException(\sprintf('"%s" does not write its HTML in PHP (%s): it needs a template engine.', $class, RendersHtml::class));
        }
        $name = $this->names[$class] ??= ComponentRegistry::metadataOf($class)->name;

        // The defaults of the theme and of the boxes around, the variants, the classes, as every adapter resolves them
        $classProps = PropsMounter::propsOf($class);
        $ancestors = (array) ($layout[self::CLASSES] ?? []);
        // A Row shares its width between its columns: counted here, as the Twig adapter counts the tags; their widths
        // are of their classes, read with the props
        $given = $element->props;
        $columns = Row::class === $class ? array_values(array_filter(self::flatten($element->children), static fn (mixed $child): bool => $child instanceof Element && Column::class === $child->component)) : [];
        // A class of an expression is known when the row is rendered: it counts them then (a probe)
        $dynamic = [] !== array_filter($columns, static fn (Element $column): bool => isset($column->props['class']) && !\is_scalar($column->props['class']));
        if (Row::class === $class && !$dynamic && !isset($given['columns'])) {
            $given['columns'] = \count($columns);
            $given['widths'] ??= array_map(static fn (Element $column): string => 'class:'.(\is_scalar($column->props['class'] ?? null) ? (string) $column->props['class'] : ''), $columns);
        }
        $resolved = $this->propsPipeline->resolve(
            $name,
            $class,
            $given,
            (array) ($layout[RenderContext::DEFAULTS] ?? []),
            array_values(array_map('strval', $ancestors)),
            isset($layout[RenderContext::COLOR]),
            $classProps,
        );
        $props = $resolved['props'];
        $layout[RenderContext::DEFAULTS] = $resolved['scoped'];
        $layout[self::CLASSES] = [...$ancestors, \is_scalar($props['class'] ?? null) ? (string) $props['class'] : ''];

        // The props of the object, as for the Twig adapter (a required one, a wrong type: an error); the rest are the
        // HTML attributes of the root tag, their data neutralized, escaped when printed
        $props = array_map(fn (mixed $value): mixed => $value instanceof Trusted ? $this->escaper->trust($value->value) : $value, $props);
        $component = PropsMounter::create($name, $class, $props, new ConstructorComponentFactory());
        $attributes = [...PropsMounter::mount($name, $component, $props), ...$resolved['attributes']];
        $this->propsPipeline->check($name, $class, array_map('strval', array_keys($attributes)), $props, $classProps);
        $attributes = array_map(fn (mixed $value): mixed => \is_string($value) ? $this->escaper->neutralize($value) : $value, $attributes);

        $children = function (array $changes) use ($element, $layout, $syntax, $class): string {
            $inner = [...$layout, ...$changes];
            // The components inside this one are not in the stack of the box around, unless it is transparent
            if (!\array_key_exists(RenderContext::STACK, $changes) && !Stack::keepsStack($class)) {
                $inner[RenderContext::STACK] = null;
            }
            $html = '';
            foreach (self::flatten($element->children) as $child) {
                $html .= match (true) {
                    $child instanceof Element => $this->renderElement($child, $inner, $syntax),
                    $child instanceof Raw => $child->html,
                    $child instanceof Trusted => (string) $this->escaper->escapeHtml($this->escaper->trust($child->value)),
                    null === $child, false === $child => '',
                    default => (string) $this->escaper->escapeHtml($child),
                };
            }

            return $html;
        };

        $html = $component->render(new RenderContext(
            $name,
            new ComponentAttributes($attributes),
            $this->themes->current(),
            $this->escaper,
            $this->warnings,
            $layout,
            $children,
            $syntax,
            $this->markdown,
            $this->stylesheets,
            $this->frameworks,
        ));

        // The gap of the box around above it
        return Stack::before($class, $layout[RenderContext::STACK] ?? null, $component).$html;
    }

    /**
     * @param list<mixed> $children
     *
     * @return list<mixed>
     */
    private static function flatten(array $children): array
    {
        $flat = [];
        foreach ($children as $child) {
            if (\is_array($child)) {
                array_push($flat, ...self::flatten(array_values($child)));
            } else {
                $flat[] = $child;
            }
        }

        return $flat;
    }
}
