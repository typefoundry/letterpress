<?php

namespace Typefoundry\Letterpress\Component;

use Typefoundry\Letterpress\Components\Main;
use Typefoundry\Letterpress\Rendering\BoxComponent;
use Typefoundry\Letterpress\Rendering\SizedComponent;
use Typefoundry\Letterpress\Rendering\TextComponent;

/**
 * Components shipped with the engine, the set of React Email: <Html>, <Head>, <Body>, <Preview>,
 * <Font>, <Container>, <Section>, <Row>, <Column>, <Heading>, <Text>,
 * <Anchor> (the <Link> of React Email), <Button>, <Img>, <Hr>, <Code>;
 * from MJML and Foundation for Emails: <Br>, <MobileOnly>, <DesktopOnly>,
 * <Mso>, <NotMso>; <DarkOnly>, <LightOnly>; <Markdown>; for the mail service: <Substitution>;
 * the primitives that are hard to write by hand for every mail client: <Grid>, <List>,
 * <Table>, <Background>, <Raw>, <Hidden>.
 *
 * The classes are the props and the logic of the components, the same for every template engine; the templates
 * belong to the engine (letterpress: BuiltinTemplates). Their defaults are in a stylesheet inlined first.
 * A component of the application with the same name replaces the built-in one: a class with #[AsEmailComponent]
 * or a template in the directory of the anonymous components.
 */
final class BuiltinComponents
{
    /** The classes of the built-in components: Typefoundry\Letterpress\Components\Main\Button */
    public const CLASS_NAMESPACE = 'Typefoundry\\Letterpress\\Components\\Main\\';

    /** The classes of the built-in components, in the order of the documentation of the props; the name of each is
     * the one of its #[AsEmailComponent] */
    public const CLASSES = [
        Main\Html::class,
        Main\Head::class,
        Main\Body::class,
        Main\Preview::class,
        Main\Font::class,
        Main\Container::class,
        Main\Section::class,
        Main\Row::class,
        Main\Column::class,
        Main\Heading::class,
        Main\Text::class,
        Main\Anchor::class,
        Main\Button::class,
        Main\Img::class,
        Main\Hr::class,
        Main\Code::class,
        Main\Mso::class,
        Main\NotMso::class,
        Main\Substitution::class,
        Main\MobileOnly::class,
        Main\DesktopOnly::class,
        Main\DarkOnly::class,
        Main\LightOnly::class,
        Main\Markdown::class,
        Main\Table::class,
        Main\Background::class,
        Main\Raw::class,
        Main\Hidden::class,
        Main\Style::class,
        Main\Meta::class,
    ];

    /** The props of the look the classes give a built-in component: its tag has none of them, the CSS gives them */
    public const LOOK = ['gap', 'mobileGap', 'padding', 'mobilePadding', 'background', 'darkBackground', 'color', 'darkColor', 'border', 'darkBorder', 'radius', 'headBackground', 'headColor'];

    /** @var array<class-string, list<string>> more props that are CSS, by component: the height of a section, the width of a row */
    public const COMPONENT_LOOK = [Main\Section::class => ['height', 'mobileHeight'], Main\Background::class => ['height', 'mobileHeight'], Main\Row::class => ['width', 'align', 'valign'], Main\Column::class => ['width', 'mobileWidth', 'marginLeft']];

    /** The alignment of the text of a box or of a text: CSS too */
    public const ALIGN = ['align', 'mobileAlign', 'valign'];

    /** @var array<string, class-string>|null name → class */
    private static ?array $classes = null;

    /**
     * The built-in components.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::classes());
    }

    public static function stylesheet(): string
    {
        return \dirname(__DIR__, 2).'/resources/styles/components.css';
    }

    /**
     * @return array<string, class-string> name → class
     */
    public static function classes(): array
    {
        if (null === self::$classes) {
            self::$classes = [];
            foreach (self::CLASSES as $class) {
                self::$classes[ComponentRegistry::metadataOf($class)->name] = $class;
            }
        }

        return self::$classes;
    }

    /**
     * The classes of the component are read as its props: a box (BoxComponent) or a component with a size
     * (SizedComponent), of the engine or of the application.
     *
     * @param class-string|null $class
     */
    /**
     * The props of the look a built-in component has but its tag never takes: the CSS of a class gives them.
     *
     * @param class-string|null $class
     *
     * @return list<string> their names in the class: mobilePadding
     */
    public static function lookProps(?string $class): array
    {
        if (null === $class || !self::isBuiltinClass($class)) {
            return [];
        }
        $alignIsLook = is_a($class, BoxComponent::class, true) || is_a($class, TextComponent::class, true);

        return [...self::LOOK, ...($alignIsLook ? self::ALIGN : []), ...self::COMPONENT_LOOK[$class] ?? []];
    }

    public static function readsClasses(?string $class): bool
    {
        return null !== $class && (is_a($class, BoxComponent::class, true) || is_a($class, SizedComponent::class, true));
    }

    /**
     * Its props of a width or a height that the classes give: h-6 of a Br.
     *
     * @param class-string|null $class
     *
     * @return list<string>
     */
    public static function sizeProps(?string $class): array
    {
        return null !== $class && is_a($class, SizedComponent::class, true) ? $class::sizeProps() : [];
    }

    /**
     * A class of a built-in component: it keeps the "this" of the template it is used in.
     */
    public static function isBuiltinClass(?string $class): bool
    {
        return null !== $class && str_starts_with($class, self::CLASS_NAMESPACE);
    }
}
