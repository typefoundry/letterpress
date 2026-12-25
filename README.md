# Letterpress

[![CI](https://github.com/typefoundry/letterpress/actions/workflows/ci.yml/badge.svg)](https://github.com/typefoundry/letterpress/actions/workflows/ci.yml) [![PHPStan level 6](https://img.shields.io/badge/PHPStan-level%206-brightgreen.svg)](phpstan.dist.neon) [![PHP 8.2 | 8.3 | 8.4](https://img.shields.io/badge/PHP-8.2%20%7C%208.3%20%7C%208.4-777BB4.svg?logo=php&logoColor=white)](composer.json)

HTML emails as components, for Twig and Blade. The idea is the one of React Email, in PHP: you write `<Button>` and
`<Section>`, and Letterpress writes the tables and inline styles that Outlook and Gmail need, with a text version.

**What it does, with examples: [for Symfony](https://typefoundry.github.io/letterpress-preview/symfony/), [for Laravel](https://typefoundry.github.io/letterpress-preview/laravel/)**

[![The preview: an email beside its Twig code](https://typefoundry.github.io/letterpress-preview/screenshot.png)](https://typefoundry.github.io/letterpress-preview/)

```twig
<Html>
    <Body>
        <Container>
            <Heading>Welcome, {{ name }}!</Heading>
            <Button :href="url">Open the dashboard</Button>
        </Container>
    </Body>
</Html>
```

## Which package to install

| You use | Install | Documentation |
|---|---|---|
| Symfony | `composer require typefoundry/letterpress-bundle` | [Twig](https://typefoundry.github.io/letterpress-twig-docs/) |
| Laravel | `composer require typefoundry/letterpress-laravel` | [Blade](https://typefoundry.github.io/letterpress-blade-docs/) |
| Twig without a framework | `composer require typefoundry/letterpress-twig` | [Twig](https://typefoundry.github.io/letterpress-twig-docs/) |
| Blade without a framework | `composer require typefoundry/letterpress-blade` | [Blade](https://typefoundry.github.io/letterpress-blade-docs/) |

An independent open source package, not affiliated with React Email, Symfony, Twig or Laravel.

## This package: the core

You do not install it yourself, the packages above bring it. A template engine adapter renders the template, and this
package does everything after that:

- **CSS**: stylesheets, themes, Tailwind (`Infrastructure\Css\Tailwind\TailwindCssProvider`), inlining
  (`Infrastructure\Css\CssInliner`),
  mobile CSS kept in `<head>`, minification;
- **the text version** of the e-mail (`Text\HtmlToTextConverter`);
- **substitutions of the mail service**: `{{Name}}`, `${Name}` are guarded while the CSS is processed (`Syntax\*`);
- **the components**: props and logic of the built-in components (`Components\Main`), the registry and the
  context of a component (`Component\*`), the resolution of the props (`Component\PropsResolver`) and the cell of
  a box (`Rendering\Box`);
- **the checks**: lint, Can I email compatibility, accessibility, render profile (`Inspection\*`);
- **the cache** of built e-mails in a PSR-6 pool (`Infrastructure\Cache\RenderCache`);
- **PHPUnit assertions** for e-mails (`Infrastructure\Testing\EmailAssertions`).

`Infrastructure\` holds what talks to the world outside the package: the files (`FileCssProvider`, `CanIEmail`)
and the adapters of the libraries
(Emogrifier: `CssInliner`, tailwindphp: `Tailwind\*`, league/commonmark: `MarkdownRenderer`, PSR-6: `RenderCache`,
PHPUnit: `EmailAssertions`). The rest is the logic of the e-mails, with the interfaces these implement
(`Cache\RenderCacheInterface`, `Css\CssProviderInterface`…).

It has no dependency on Twig, Blade, Symfony or Laravel.

## Components are written in PHP

The built-in components work the way they do in React Email: a component is a class, its props are public
properties, and `render()` writes the HTML. The content between its tags comes in as `children()`. Because the HTML
is written once, `<Button>` in Twig and a Blade button produce the same output.

```php
#[AsEmailComponent(name: 'Badge')]
final class Badge implements RendersHtml
{
    public string $color = 'primary';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...); // escapes the data and neutralizes {{x}} of the mail service in it

        return '<span '.$context->attributes()->defaults(['class' => 'badge']).' style="color: '
            .$e($context->theme()->color($this->color)).'">'.$context->children().'</span>';
    }
}
```

`RenderContext` gives a component:

- `attributes()`: the props that are not its properties (`class`, `style`, `id`...);
- `theme()`: the theme of the e-mail;
- `e()`: escapes and neutralizes the data;
- `warn()`: adds a warning to the checks;
- the layout around it, which works like React context. `contentWidth()` is the width of the Container, Section or
  Column the component sits in, and `layout(RenderContext::ROW)` is the Row its columns belong to. A component
  passes its own layout down to its children: `children([RenderContext::CONTENT_WIDTH => 552])`. A box with a `gap`
  passes `RenderContext::STACK`, and the adapter puts `Rendering\Stack::before()` (a cell of the height of the gap)
  before each component right inside it.

`tests/Rendering/RenderContextTest.php` renders a tree of components without any template engine.

## Props

`Component\PropsResolver::resolve()` turns the props a template gives into the props of the class, each step over
the ones before:

1. the defaults of the theme, `components: { '*': {...}, Button: {...} }`, then the rule of the name of a box in
   the CSS, `.Button { … }`;
2. the defaults of the boxes around: `<Section defaults="Button: wide; Img: hero">`;
3. the variants, attributes without a value: `<Button wide>`, of the component or of `'*'`;
4. on a box (`BuiltinComponents::readsClasses()`), its classes that are props: the CSS of the application
   (`Css\CssClassProps`: `.card { padding: 32px; gap: 16px; }`), then Tailwind (`class="p-8 mobile:p-4 bg-soft
   rounded-xl border"`). The look (`padding`, `background`, `color`, `border`, `radius`, `align`) is internal props
   of the class: a tag cannot give them, only a class, `components:` and the variants;
5. the props of the tag.

`dark:src` in a template is the property `darkSrc` of the class. A true/false prop takes `"true"` and `"false"` as
written, and `no<prop>` without a value is false: `<Row nostack>` (`PropsPipeline`, `PropsChecker::booleans()`). A box
renders its cell with `Rendering\Box::cell()`: the padding, `bgcolor`, colors, border, radius and alignment where
Outlook reads them, the mobile and dark rules by `Css\ResponsiveCssProvider`.

## Adapters

| Package | Engine / framework |
|---|---|
| `typefoundry/letterpress-twig` | Twig, without a framework (`EmailRendererBuilder`) |
| `typefoundry/letterpress-bundle` | Symfony bundle, over the Twig one |
| `typefoundry/letterpress-dev-bundle` | Its tools for dev: the preview, the profiler panel, the commands |
| `typefoundry/letterpress-blade` | Blade, without a framework (`EmailRendererBuilder`) |
| `typefoundry/letterpress-laravel` | Laravel, over the Blade one |
| `typefoundry/letterpress-laravel-dev` | Its tools for dev: the preview, the commands |
| `typefoundry/letterpress-preview` | The page of the preview, for both of the dev packages |

An adapter:

1. parses the tags of its engine (`<Button>`, `<x-email::button>`...), resolves the props with
   `PropsResolver::resolve()` and fills the props of the component class. For a `RendersHtml` component, it calls `render()` with a `RenderContext` whose `children()` renders the
   body in the engine. The Twig adapter does this in `EmailComponentNode` and `EmailComponentExtension::renderPhpComponent()`;
2. gives the HTML to `Rendering\EmailProcessor`:

```php
use Typefoundry\Letterpress\Infrastructure\Css\FileCssProvider;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Rendering\EmailProcessor;
use Typefoundry\Letterpress\TemplateSyntax;

$processor = new EmailProcessor([
    new FileCssProvider([BuiltinComponents::stylesheet()]), // the defaults of the components
    // new TailwindCssProvider(...), new ThemeCssProvider(...)
]);

$email = $processor->process($html, TemplateSyntax::SIMPLE);
$email->html;     // inlined, minified
$email->text;     // the text version
$email->warnings; // what mail clients would show wrong
```

Template files of anonymous components get the suffix of the engine:
`new ComponentRegistry(..., templateSuffix: '.blade.php')`.

## Data

`data/caniemail.json` is from [Can I email](https://www.caniemail.com) (MIT). To update it, run
`php bin/update-caniemail.php`.
