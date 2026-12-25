<?php

namespace Typefoundry\Letterpress\Utm;

/**
 * Adds UTM parameters to the links of an e-mail, so the analytics know where a visit comes from:
 *
 *     utm_source=newsletter&utm_medium=email&utm_campaign=order-paid
 *
 * - only http(s) links, and only to $domains when they are given (your sites, not Facebook);
 * - a parameter already in a link is kept; an empty value removes a parameter of the configuration;
 * - "{email}" in a value is the name of the e-mail class: OrderPaidEmail → "order-paid";
 * - links with substitutions ({{ Url }}, $!{url}) are filled when the e-mail is sent: they are left as they are.
 */
final class UtmTagger
{
    private const SUBSTITUTION_PATTERN = '/\{\{|\{%|\$!?\{?[a-zA-Z_]|\[\[|\[%/';

    /**
     * @param array<string, string> $parameters utm_source, utm_medium, utm_campaign...
     * @param list<string>          $domains    the links tagged: "example.com" with its subdomains; empty: all
     */
    public function __construct(
        private readonly array $parameters = [],
        private readonly array $domains = [],
    ) {
    }

    /**
     * @param array<string, string> $parameters of the e-mail, <Html :utm="{...}">: over the ones of the configuration
     * @param string                $email      the class of the e-mail, for "{email}"
     */
    public function tag(string $html, array $parameters = [], string $email = ''): string
    {
        $name = self::emailName($email);
        // After "{email}" is replaced: without an e-mail class (renderString()) utm_campaign="{email}" is left out
        $parameters = array_filter(
            array_map(static fn (string $value): string => str_replace('{email}', $name, $value), [...$this->parameters, ...$parameters]),
            static fn (string $value): bool => '' !== $value,
        );
        if ([] === $parameters) {
            return $html;
        }

        return (string) preg_replace_callback(
            // <v:roundrect href> too: the bulletproof button of Outlook, in its conditional comment
            '/(<(?:a|v:roundrect)\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2/is',
            fn (array $match): string => $match[1].$match[2].htmlspecialchars($this->tagUrl(html_entity_decode($match[3], \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), $parameters), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8', false).$match[2],
            $html,
        );
    }

    /**
     * @param array<string, string> $parameters
     */
    public function tagUrl(string $url, array $parameters): string
    {
        if (1 !== preg_match('#^https?://#i', $url) || 1 === preg_match(self::SUBSTITUTION_PATTERN, $url)) {
            return $url;
        }
        $host = strtolower((string) parse_url($url, \PHP_URL_HOST));
        if ([] !== $this->domains && [] === array_filter($this->domains, static fn (string $domain): bool => $host === strtolower($domain) || str_ends_with($host, '.'.strtolower($domain)))) {
            return $url;
        }

        // The fragment stays last: https://example.com/a?b=1#c
        $fragment = '';
        if (false !== $position = strpos($url, '#')) {
            $fragment = substr($url, $position);
            $url = substr($url, 0, $position);
        }
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $added = array_diff_key($parameters, $query);
        if ([] === $added) {
            return $url.$fragment;
        }

        return $url.(str_contains($url, '?') ? (str_ends_with($url, '?') || str_ends_with($url, '&') ? '' : '&') : '?').http_build_query($added, '', '&', \PHP_QUERY_RFC3986).$fragment;
    }

    /** "App\Email\OrderPaidEmail" → "order-paid" */
    public static function emailName(string $class): string
    {
        $short = substr((string) strrchr('\\'.$class, '\\'), 1);
        $short = (string) preg_replace('/Email$/', '', $short);

        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '-', $short));
    }
}
