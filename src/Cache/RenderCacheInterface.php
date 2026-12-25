<?php

namespace Typefoundry\Letterpress\Cache;

use Typefoundry\Letterpress\TemplateSyntax;

/**
 * What is built after the template engine, kept between the renders: the built e-mail and the CSS of Tailwind.
 * The storage is infrastructure (Infrastructure\Cache\RenderCache: a PSR-6 pool).
 */
interface RenderCacheInterface
{
    /** The e-mails of a template engine of the mail service: one HTML for all the recipients */
    public const HTML_SUBSTITUTIONS = 'substitutions';
    /** Every e-mail: an e-mail with the data of each recipient in it is a key for each one */
    public const HTML_ALL = 'all';
    public const HTML_NONE = 'none';

    public const KIND_HTML = 'html';
    public const KIND_TAILWIND = 'tailwind';

    public function cachesHtml(TemplateSyntax $syntax): bool;

    public function cachesCss(): bool;

    /**
     * The value of the key made of $parts, built and kept when it is not in the cache.
     *
     * @template T
     *
     * @param self::KIND_*  $kind
     * @param list<mixed>   $parts what the value is made of: strings, numbers, booleans
     * @param callable(): T $build
     * @param bool|null     $hit   set: was it in the cache
     *
     * @param-out bool $hit
     *
     * @return T
     */
    public function get(string $kind, array $parts, callable $build, ?bool &$hit = null): mixed;
}
