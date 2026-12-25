<?php

namespace Typefoundry\Letterpress\Component;

/**
 * The props given to an object of a component with a class: mount() takes the ones of its arguments, the public
 * properties the ones of their names, the rest is returned (the attributes of the HTML). A required prop that is not
 * given, a prop of a wrong type: an error that names the component and the prop. The same for every template
 * engine and for the components written in PHP (ElementRenderer).
 */
final class PropsMounter
{
    /** @var array<class-string, \ReflectionClass<object>> */
    private static array $reflections = [];

    /** @var array<class-string, array<string, bool>> */
    private static array $props = [];

    /**
     * The props of a class: the arguments of mount() and the public properties it can set, name → whether it is bool.
     *
     * @param class-string $class
     *
     * @return array<string, bool>
     */
    public static function propsOf(string $class): array
    {
        if (isset(self::$props[$class])) {
            return self::$props[$class];
        }
        $reflection = self::reflection($class);

        $props = [];
        if ($reflection->hasMethod('mount')) {
            foreach ($reflection->getMethod('mount')->getParameters() as $parameter) {
                $props[$parameter->getName()] = self::isBool($parameter->getType());
            }
        }
        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && !$property->isReadOnly()) {
                $props[$property->getName()] ??= self::isBool($property->getType());
            }
        }

        return self::$props[$class] = $props;
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed> props that are neither mount() arguments nor public properties
     */
    public static function mount(string $name, object $component, array $props): array
    {
        $class = self::reflection($component::class);

        if ($class->hasMethod('mount')) {
            $method = $class->getMethod('mount');
            $arguments = [];
            foreach ($method->getParameters() as $parameter) {
                $parameterName = $parameter->getName();
                if (\array_key_exists($parameterName, $props)) {
                    $arguments[$parameterName] = $props[$parameterName];
                    unset($props[$parameterName]);
                } elseif (!$parameter->isDefaultValueAvailable()) {
                    throw new \InvalidArgumentException(\sprintf('E-mail component "%s" requires the "%s" prop', $name, $parameterName));
                }
            }
            $method->invokeArgs($component, $arguments);
        }

        foreach ($props as $propName => $value) {
            if (!$class->hasProperty($propName)) {
                continue;
            }
            $property = $class->getProperty($propName);
            if (!$property->isPublic() || $property->isStatic() || $property->isReadOnly()) {
                continue;
            }

            try {
                $property->setValue($component, $value);
            } catch (\TypeError $exception) {
                throw new \InvalidArgumentException(\sprintf('Prop "%s" of e-mail component "%s": %s', $propName, $name, $exception->getMessage()), 0, $exception);
            }
            unset($props[$propName]);
        }

        // A public property without a default that no prop gave: a component whose prop has no default
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && !$property->isInitialized($component)) {
                throw new \InvalidArgumentException(\sprintf('E-mail component "%s" requires the "%s" prop', $name, PropsResolver::templateName($property->getName())));
            }
        }

        return $props;
    }

    /**
     * @param class-string $class
     *
     * @return \ReflectionClass<object>
     */
    private static function reflection(string $class): \ReflectionClass
    {
        return self::$reflections[$class] ??= new \ReflectionClass($class);
    }

    private static function isBool(?\ReflectionType $type): bool
    {
        return $type instanceof \ReflectionNamedType && \in_array($type->getName(), ['bool', 'true', 'false'], true);
    }
}
