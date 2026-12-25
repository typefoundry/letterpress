<?php

namespace Typefoundry\Letterpress\Infrastructure\Css;

use Typefoundry\Letterpress\Css\CssClassProps;
use Typefoundry\Letterpress\Css\CssProviderInterface;
use Typefoundry\Letterpress\Css\HeadCssInterface;
use Typefoundry\Letterpress\Css\Stylesheets;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;

/**
 * Stylesheets of the e-mails: classes in the templates, the rules in .css files.
 *
 * A path is a file or a directory: a directory gives every *.css in it and in its subdirectories, in the order of
 * their paths (00-base.css, 10-buttons.css, promo/banner.css), so the later ones override the earlier ones.
 */
final class FileCssProvider implements CssProviderInterface, HeadCssInterface
{
    private ?string $css = null;

    /** The themes: var(--color-x) of the stylesheets is the color of the theme of the e-mail */
    private readonly ?Themes $themes;

    /**
     * @param list<string> $paths files and directories of stylesheets
     */
    public function __construct(
        private readonly array $paths,
        Theme|Themes|null $theme = null,
    ) {
        $this->themes = null !== $theme ? Themes::of($theme) : null;
    }

    /**
     * The files and directories it reads.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        return $this->paths;
    }

    public function getCss(string $html): string
    {
        // var(--color-surface): the color of the theme of the e-mail, mail clients know no CSS variables
        $css = $this->css();

        return null !== $this->themes ? $this->themes->current()->resolveVariables($css) : $css;
    }

    /**
     * The dark mode of the rules with a token color (var(--color-x)) the e-mail uses (Theme::darkCssOf()).
     */
    public function getHeadCss(string $html): string
    {
        return null !== $this->themes ? $this->themes->current()->darkCssOf(CssInliner::usedRules($html, $this->css())) : '';
    }

    /**
     * The CSS of the files, its variables as they are.
     */
    private function css(): string
    {
        if (null !== $this->css) {
            return $this->css;
        }

        $css = [];
        foreach (self::files($this->paths) as $file) {
            $content = is_file($file) ? file_get_contents($file) : false;
            if (false === $content) {
                throw new \RuntimeException(\sprintf('Cannot read the e-mail stylesheet "%s"', $file));
            }
            $css[] = $content;
        }

        // .a > .b as .a .b: the boxes are in tables in the HTML, as CssClassProps reads it
        return $this->css = CssClassProps::childToDescendant(implode("\n", $css));
    }

    /**
     * The stylesheets of the paths: a file as it is, a directory as its *.css sorted by their path. A path that is
     * neither stays as it is, so that reading it says what is missing.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    public static function files(array $paths): array
    {
        $files = [];
        foreach ($paths as $path) {
            if (!is_dir($path)) {
                $files[] = $path;
                continue;
            }
            $found = [];
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile() && 'css' === strtolower($file->getExtension())) {
                    $found[] = $file->getPathname();
                }
            }
            sort($found, \SORT_STRING);
            array_push($files, ...$found);
        }

        return array_values(array_unique($files));
    }
}
