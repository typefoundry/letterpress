<?php

namespace Typefoundry\Letterpress\Tests\Utm;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Utm\UtmTagger;

final class UtmTaggerTest extends TestCase
{
    private const PARAMETERS = ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => '{email}'];

    public function testLinks(): void
    {
        $html = (new UtmTagger(self::PARAMETERS))->tag(
            '<a class="btn" href="https://shop.test/cart">Cart</a> <a href=\'https://shop.test/?page=2&amp;sort=price#top\'>Next</a>',
            [],
            'App\Email\OrderPaidEmail',
        );

        self::assertSame(
            '<a class="btn" href="https://shop.test/cart?utm_source=newsletter&amp;utm_medium=email&amp;utm_campaign=order-paid">Cart</a> '
            .'<a href=\'https://shop.test/?page=2&amp;sort=price&amp;utm_source=newsletter&amp;utm_medium=email&amp;utm_campaign=order-paid#top\'>Next</a>',
            $html,
        );
    }

    public function testParametersOfTheEmail(): void
    {
        $tagger = new UtmTagger(self::PARAMETERS);

        // Over the configuration; an empty value removes a parameter
        self::assertSame(
            'https://shop.test/?utm_source=newsletter&utm_campaign=black-friday',
            html_entity_decode($this->href($tagger->tag('<a href="https://shop.test/">x</a>', ['utm_campaign' => 'black-friday', 'utm_medium' => ''], 'App\Email\SaleEmail'))),
        );
    }

    public function testParameterOfTheLinkIsKept(): void
    {
        self::assertSame(
            'https://shop.test/?utm_source=sms',
            (new UtmTagger(['utm_source' => 'newsletter']))->tagUrl('https://shop.test/?utm_source=sms', ['utm_source' => 'newsletter']),
        );
    }

    public function testLinksLeftAsTheyAre(): void
    {
        $tagger = new UtmTagger(self::PARAMETERS);
        $html = '<a href="mailto:help@shop.test">a</a><a href="tel:+100">b</a><a href="#top">c</a>'
            .'<a href="{{ UnsubscribeUrl }}">d</a><a href="https://shop.test/o/$!{order}">e</a><a href="https://shop.test/[[Id]]">f</a>';

        self::assertSame($html, $tagger->tag($html, [], 'App\Email\OrderPaidEmail'));
    }

    public function testDomains(): void
    {
        $tagger = new UtmTagger(['utm_source' => 'newsletter'], ['shop.test']);

        self::assertSame('https://blog.shop.test/a?utm_source=newsletter', $tagger->tagUrl('https://blog.shop.test/a', ['utm_source' => 'newsletter']));
        self::assertSame('https://facebook.com/shop', $tagger->tagUrl('https://facebook.com/shop', ['utm_source' => 'newsletter']));
        self::assertSame('https://notshop.test/', $tagger->tagUrl('https://notshop.test/', ['utm_source' => 'newsletter']));
    }

    public function testWithoutAnEmailClass(): void
    {
        // renderString(): no name for "{email}", so no empty utm_campaign
        self::assertSame(
            '<a href="https://shop.test/?utm_source=newsletter&amp;utm_medium=email">x</a>',
            (new UtmTagger(self::PARAMETERS))->tag('<a href="https://shop.test/">x</a>'),
        );
    }

    public function testNothingToAdd(): void
    {
        $html = '<a href="https://shop.test/">x</a>';

        self::assertSame($html, (new UtmTagger())->tag($html, [], 'App\Email\OrderPaidEmail'));
    }

    public function testEmailName(): void
    {
        self::assertSame('order-paid', UtmTagger::emailName('App\Email\OrderPaidEmail'));
        self::assertSame('verify', UtmTagger::emailName('VerifyEmail'));
    }

    private function href(string $html): string
    {
        self::assertSame(1, preg_match('/href="([^"]*)"/', $html, $match));

        return $match[1];
    }
}
