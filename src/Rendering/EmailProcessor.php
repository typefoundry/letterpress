<?php

namespace Typefoundry\Letterpress\Rendering;

use Typefoundry\Letterpress\Css\CornerRadii;
use Typefoundry\Letterpress\Css\CssProviderInterface;
use Typefoundry\Letterpress\Css\CssUnits;
use Typefoundry\Letterpress\Css\CssWarningsInterface;
use Typefoundry\Letterpress\Css\GapDeclarations;
use Typefoundry\Letterpress\Css\HeadCssInterface;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Css\LongWords;
use Typefoundry\Letterpress\Css\ResponsiveCssProvider;
use Typefoundry\Letterpress\Css\SafeClassNames;
use Typefoundry\Letterpress\Infrastructure\Css\CssInliner;
use Typefoundry\Letterpress\Inspection\Lint\EmailLinter;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\Inspection\Profile\RenderProfile;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\Syntax\SyntaxGuard;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Text\HtmlToTextConverter;

/**
 * What is made of the HTML a template engine rendered, whatever engine: the constructions of the template engine of
 * the e-mail guarded → the CSS (the stylesheets, Tailwind), its rem in px → inlined → the text version → the CSS of
 * <head> → the class names safe for Gmail → the constructions restored → minified → checked (EmailLinter).
 *
 * The adapter of an engine (letterpress-bundle, a Blade one) renders the template, then gives the HTML here.
 */
final readonly class EmailProcessor
{
    /**
     * @param iterable<CssProviderInterface> $cssProviders
     */
    public function __construct(
        private iterable $cssProviders = [],
        private SyntaxGuard $syntaxGuard = new SyntaxGuard(),
        private CssInliner $cssInliner = new CssInliner(),
        private HtmlToTextConverter $textConverter = new HtmlToTextConverter(),
        private ?HtmlMinifier $minifier = new HtmlMinifier(),
        private EmailLinter $linter = new EmailLinter(),
        /** mobile:mt-0 → mobile-mt-0 in the HTML and <style>: Gmail drops a selector with \:; null keeps the names */
        private ?SafeClassNames $safeClassNames = new SafeClassNames(),
        /** rem of the stylesheets and of <style> → px of this root font size; null keeps rem */
        private ?int $remToPx = 16,
    ) {
    }

    public function minifies(): bool
    {
        return null !== $this->minifier;
    }

    /**
     * @param list<EmailWarning>   $warnings of the components, put first
     * @param array<string, float> $steps    gets the milliseconds of each step (RenderProfile::STEP_*)
     */
    public function process(string $html, TemplateSyntax $syntax, bool $withText = true, array $warnings = [], array &$steps = []): RenderedEmail
    {
        $start = hrtime(true);
        $step = static function (string $name) use (&$steps, &$start): void {
            $now = hrtime(true);
            $steps[$name] = ($steps[$name] ?? 0) + ($now - $start) / 1e6;
            $start = $now;
        };

        // <Raw>: out of the way of the CSS, the DOM and the minifier
        $raw = new RawBlocks();
        $html = $raw->protect($html);
        if (null !== $this->remToPx) {
            $html = CssUnits::remToPxInStyleTags($html, $this->remToPx);
        }
        $guarded = $this->syntaxGuard->protect($html, $syntax);

        $css = [];
        $headCss = [];
        $props = [];
        foreach ($this->cssProviders as $cssProvider) {
            $css[] = $cssProvider->getCss($guarded->html);
            if ($cssProvider instanceof ResponsiveCssProvider) {
                // The dark colors of the props (dark:color) win over the ones of the classes: last
                $props[] = $cssProvider->getHeadCss($guarded->html);
            } elseif ($cssProvider instanceof HeadCssInterface) {
                $headCss[] = $cssProvider->getHeadCss($guarded->html);
            }
            if ($cssProvider instanceof CssWarningsInterface) {
                $warnings = [...$warnings, ...$cssProvider->getWarnings()];
            }
        }
        // gap of a box is read when it is rendered (Rendering\Stack): no CSS of the mail clients
        $css = GapDeclarations::strip(implode("\n", $css));
        $headCss = GapDeclarations::strip(trim(implode("\n", [...$headCss, ...$props])));
        if (null !== $this->remToPx) {
            $css = CssUnits::remToPx($css, $this->remToPx);
            $headCss = CssUnits::remToPx($headCss, $this->remToPx);
        }
        $step(RenderProfile::STEP_CSS);
        // What the inliner drops without a word: @import
        $sourceWarnings = $this->linter->lintSource($guarded->html, $css);
        $inlined = CornerRadii::toLonghand($this->cssInliner->inline($guarded->html, $css));
        // The inliner makes a bgcolor of any background. transparent, a gradient and rgb() are not a color there, a client makes
        // a random one of them
        $inlined = (string) preg_replace('/ bgcolor="(?:transparent|[a-z-]+\([^"]*)"/i', '', $inlined);
        $inlined = LongWords::breakable($inlined);
        $step(RenderProfile::STEP_INLINE);

        // From the inlined HTML: the elements hidden by the CSS are known there
        $text = $withText
            ? DataEscaper::markersToText($this->syntaxGuard->restoreText($this->textConverter->convert($raw->restore($inlined)), $guarded))
            : '';
        $step(RenderProfile::STEP_TEXT);

        // Not inlined: put into <head> as it is
        $headEnd = '' !== $headCss ? stripos($inlined, '</head>') : false;
        if (false !== $headEnd) {
            $inlined = substr_replace($inlined, "<style>\n".$headCss."\n</style>\n", $headEnd, 0);
        }
        if (null !== $this->safeClassNames) {
            $inlined = $this->safeClassNames->rename($inlined);
        }

        $html = $raw->beforeMinify(DataEscaper::markersToHtml($this->syntaxGuard->restore($inlined, $guarded)));
        if (null !== $this->minifier) {
            $html = $this->minifier->minify($html, $raw->afterMinify($html));
        }
        $html = $raw->afterMinify($html);
        $step(RenderProfile::STEP_MINIFY);

        $mediaDropped = (str_contains($css, '@media') || '' !== $headCss) && 1 !== preg_match('/<head[\s>]/i', $html);
        $lint = $this->linter->lint($html, $syntax, $mediaDropped);
        $messages = array_map(static fn (EmailWarning $warning): string => $warning->message, $lint);
        $warnings = [...$warnings, ...array_filter($sourceWarnings, static fn (EmailWarning $warning): bool => !\in_array($warning->message, $messages, true)), ...$lint];
        $step(RenderProfile::STEP_LINT);

        return new RenderedEmail($html, $text, $syntax, $warnings);
    }
}
