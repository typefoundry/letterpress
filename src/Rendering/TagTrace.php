<?php

namespace Typefoundry\Letterpress\Rendering;

/**
 * Which tag of which template made an element of the e-mail: the preview shows one on the other. Off, but in during():
 * the e-mails that are sent have no trace of it.
 *
 * The template engines give the place of each tag (id()) to the component when they compile the template. The elements
 * at the top of what the component has made get it in an attribute; a component inside a component of the application
 * may have made the same element, then it has both, the outer one first.
 */
final class TagTrace
{
    public const ATTRIBUTE = 'data-lp-tag';

    /** A comment (of Outlook too), an element of text, a tag with its attributes */
    private const TOKEN = '~<!--.*?-->|<(style|script|title|textarea|xmp)\b[^>]*>.*?</\1\s*>|<(?<close>/)?(?<name>[a-z][a-z0-9:-]*)(?<rest>(?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~is';

    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    private bool $on = false;

    /**
     * The place of a tag: the template by its code, "\n" at the ends of the lines, and the byte of its "<".
     */
    public static function id(string $code, int $offset): string
    {
        return hash('crc32b', $code).'-'.$offset;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $render
     *
     * @return T
     */
    public function during(\Closure $render): mixed
    {
        $outer = $this->on;
        $this->on = true;
        try {
            return $render();
        } finally {
            $this->on = $outer;
        }
    }

    public function isOn(): bool
    {
        return $this->on;
    }

    /**
     * @param string|null $id the place of the tag; null: a template compiled without it
     */
    public function mark(string $html, ?string $id): string
    {
        if (!$this->on || null === $id) {
            return $html;
        }
        $depth = 0;

        return preg_replace_callback(self::TOKEN, static function (array $token) use (&$depth, $id): string {
            $name = strtolower($token['name'] ?? '');
            if ('' === $name) {
                return $token[0];
            }
            if ('' !== $token['close']) {
                $depth = max(0, $depth - 1);

                return $token[0];
            }
            $top = 0 === $depth;
            if (!\in_array($name, self::VOID, true) && !str_ends_with($token['rest'], '/')) {
                ++$depth;
            }
            // <lp-mso>: a part for Outlook, EmailProcessor makes a conditional comment of it
            if (!$top || str_starts_with($name, 'lp-')) {
                return $token[0];
            }
            $mark = ' '.self::ATTRIBUTE.'="'.$id;
            $rest = str_starts_with($token['rest'], ' '.self::ATTRIBUTE.'="')
                ? ' '.substr($token['rest'], \strlen(' '.self::ATTRIBUTE.'="'))
                : '"'.$token['rest'];

            return '<'.$token['name'].$mark.$rest.'>';
        }, $html) ?? $html;
    }
}
