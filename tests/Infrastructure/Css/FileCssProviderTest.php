<?php

namespace Typefoundry\Letterpress\Tests\Infrastructure\Css;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Infrastructure\Css\FileCssProvider;

final class FileCssProviderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/email-css-'.bin2hex(random_bytes(4));
        mkdir($this->directory.'/promo', recursive: true);
        file_put_contents($this->directory.'/10-buttons.css', '.b{}');
        file_put_contents($this->directory.'/00-base.css', '.a{}');
        file_put_contents($this->directory.'/promo/banner.css', '.c{}');
        file_put_contents($this->directory.'/notes.txt', 'not css');
    }

    protected function tearDown(): void
    {
        foreach (['promo/banner.css', '10-buttons.css', '00-base.css', 'notes.txt'] as $file) {
            @unlink($this->directory.'/'.$file);
        }
        @rmdir($this->directory.'/promo');
        @rmdir($this->directory);
    }

    public function testDirectoryGivesItsStylesheetsInTheOrderOfTheirPaths(): void
    {
        self::assertSame(
            [$this->directory.'/00-base.css', $this->directory.'/10-buttons.css', $this->directory.'/promo/banner.css'],
            FileCssProvider::files([$this->directory]),
        );
        self::assertSame(".a{}\n.b{}\n.c{}", (new FileCssProvider([$this->directory]))->getCss(''));
    }

    public function testFilesAndDirectoriesMix(): void
    {
        // A file named before its folder comes first, once
        self::assertSame(
            [$this->directory.'/10-buttons.css', $this->directory.'/00-base.css', $this->directory.'/promo/banner.css'],
            FileCssProvider::files([$this->directory.'/10-buttons.css', $this->directory]),
        );
    }

    public function testMissingPathIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);
        (new FileCssProvider([$this->directory.'/missing.css']))->getCss('');
    }
}
