<?php

namespace Typefoundry\Letterpress\Email;

/**
 * An e-mail that is a template alone, without a class with #[AsEmail]: found by its syntax (an adapter's finder:
 * the template starts with <Html>, or with a component that renders it), wherever it is among the templates.
 *
 * Its id, "template:emails/promo/black-friday.html.twig", stands for a class where the classes are named: EmailPreview,
 * EmailMetadata and the preview take it. Its data for the preview are in the file next to it, of the same name:
 * black-friday.preview.json, {"name": "Ann", "subject": "..."}; its folder in the preview is the folder of the template.
 */
final class TemplateEmail
{
    public const PREFIX = 'template:';

    /** Of a file or a name of a template: what is not its name */
    public const SUFFIX = '/(\.html)?\.twig$|\.blade\.php$/';

    /** @var array<string, string> template → its file, given by the finder */
    private static array $files = [];

    /**
     * @param array<string, mixed> $data the variables of the template
     */
    public function __construct(
        public readonly string $template,
        public readonly array $data = [],
    ) {
    }

    /**
     * The file of a template the finder found: where its data for the preview are.
     */
    public static function register(string $template, string $file): void
    {
        self::$files[$template] = $file;
    }

    public static function id(string $template): string
    {
        return self::PREFIX.$template;
    }

    /**
     * Whether a "class" of the e-mails is the id of a template.
     */
    public static function is(string $class): bool
    {
        return str_starts_with($class, self::PREFIX);
    }

    public static function templateOf(string $id): string
    {
        return substr($id, \strlen(self::PREFIX));
    }

    /**
     * Its #[AsEmail]: the template; the folder in the preview is the one of the template.
     */
    public static function metadata(string $template): AsEmail
    {
        return new AsEmail(template: $template);
    }

    /**
     * The e-mail of an id with the data of the file next to its template, if there is one.
     */
    public static function create(string $id): self
    {
        $template = self::templateOf($id);
        $file = self::$files[$template] ?? null;
        $data = [];
        if (null !== $file) {
            $preview = (string) preg_replace(self::SUFFIX, '', $file).'.preview.json';
            if (is_file($preview)) {
                $data = json_decode((string) file_get_contents($preview), true, flags: \JSON_THROW_ON_ERROR);
                if (!\is_array($data)) {
                    throw new \InvalidArgumentException(\sprintf('"%s": the data of the preview are an object, {"name": "Ann"}', $preview));
                }
            }
        }

        return new self($template, $data);
    }

    /**
     * {{ this.subject }}: "subject" of the data, or the name of the template.
     */
    public function getSubject(): string
    {
        if (\is_string($this->data['subject'] ?? null)) {
            return $this->data['subject'];
        }
        $name = (string) preg_replace(self::SUFFIX, '', basename($this->template));

        return ucfirst(str_replace(['-', '_'], ' ', $name));
    }
}
