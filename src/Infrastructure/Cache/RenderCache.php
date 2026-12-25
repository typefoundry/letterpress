<?php

namespace Typefoundry\Letterpress\Infrastructure\Cache;

use Psr\Cache\CacheItemPoolInterface;
use Typefoundry\Letterpress\Cache\RenderCacheInterface;
use Typefoundry\Letterpress\TemplateSyntax;

/**
 * What is built after Twig, kept in a cache pool of the application (PSR-6: cache.app, a pool of
 * framework.cache.pools, Redis...):
 *
 * - the built e-mail by the output of Twig: the CSS, the inlining, the text version, the minification and the
 *   checks are made of it alone. Other data, another language, other UTM parameters, a changed template change
 *   that output, so a key never gives an e-mail of other data. The substitutions of the mail service are in it as they are
 *   ({{Name}}): an e-mail of substitutions is one HTML for all its recipients, it is built once;
 * - the CSS of Tailwind by the classes of the e-mail and its theme: the same for every recipient, whatever data.
 *
 * $version is in every key: the configuration and the stylesheets, so a changed theme or CSS is a new key, not a
 * stale e-mail. The pool is not cleared by itself: an old key is never read again and expires after $lifetime.
 */
final class RenderCache implements RenderCacheInterface
{
    private const KEY_PREFIX = 'letterpress.';

    /**
     * @param string   $version  of the configuration and the stylesheets: changed with them, it changes every key
     * @param string   $html     self::HTML_*: which built e-mails are kept
     * @param bool     $css      the CSS of Tailwind is kept
     * @param int|null $lifetime seconds; null: the default of the pool
     */
    public function __construct(
        private readonly CacheItemPoolInterface $pool,
        private readonly string $version = '',
        private readonly string $html = self::HTML_SUBSTITUTIONS,
        private readonly bool $css = true,
        private readonly ?int $lifetime = 86400,
    ) {
        if (!\in_array($html, [self::HTML_SUBSTITUTIONS, self::HTML_ALL, self::HTML_NONE], true)) {
            throw new \InvalidArgumentException(\sprintf('The html mode of the cache is "%s", "%s" or "%s", not "%s".', self::HTML_SUBSTITUTIONS, self::HTML_ALL, self::HTML_NONE, $html));
        }
    }

    public function cachesHtml(TemplateSyntax $syntax): bool
    {
        return match ($this->html) {
            self::HTML_ALL => true,
            self::HTML_SUBSTITUTIONS => TemplateSyntax::NONE !== $syntax,
            default => false,
        };
    }

    public function cachesCss(): bool
    {
        return $this->css;
    }

    /**
     * The value of the key made of $parts, built and kept when it is not in the pool.
     *
     * @template T
     *
     * @param self::KIND_*  $kind
     * @param list<mixed>   $parts what the value is made of: strings, numbers, booleans
     * @param callable(): T $build
     * @param bool|null     $hit   set: was it in the pool
     *
     * @param-out bool $hit
     *
     * @return T
     */
    public function get(string $kind, array $parts, callable $build, ?bool &$hit = null): mixed
    {
        $key = self::KEY_PREFIX.$kind.'.'.hash('xxh128', serialize([$this->version, $parts]));
        $item = $this->pool->getItem($key);
        if ($item->isHit()) {
            $hit = true;

            /** @var T */
            return $item->get();
        }

        $hit = false;
        $value = $build();
        $item->set($value);
        if (null !== $this->lifetime) {
            $item->expiresAfter($this->lifetime);
        }
        $this->pool->save($item);

        return $value;
    }
}
