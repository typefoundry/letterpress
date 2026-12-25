<?php

namespace Typefoundry\Letterpress\Email;

/**
 * #[AsEmail] of the e-mail classes, read once per class.
 */
final class EmailMetadata
{
    /** @var array<class-string, AsEmail> */
    private static array $attributes = [];

    public static function of(object $email): AsEmail
    {
        return $email instanceof TemplateEmail ? TemplateEmail::metadata($email->template) : self::ofClass($email::class);
    }

    /**
     * @param class-string $class
     */
    public static function ofClass(string $class): AsEmail
    {
        if (TemplateEmail::is($class)) {
            return TemplateEmail::metadata(TemplateEmail::templateOf($class));
        }

        return self::$attributes[$class] ??= self::read($class);
    }

    /**
     * The variables of the template: the public properties and "this".
     *
     * @return array<string, mixed>
     */
    public static function variables(object $email): array
    {
        // A template alone: its data; from outside a class: the public properties only
        return $email instanceof TemplateEmail ? [...$email->data, 'this' => $email] : [...get_object_vars($email), 'this' => $email];
    }

    /**
     * @param class-string $class
     */
    private static function read(string $class): AsEmail
    {
        $attributes = (new \ReflectionClass($class))->getAttributes(AsEmail::class);
        if ([] === $attributes) {
            throw new \InvalidArgumentException(\sprintf('Class "%s" is not an e-mail: add #[%s(template: "...")] to it', $class, AsEmail::class));
        }

        return $attributes[0]->newInstance();
    }
}
