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
        foreach (self::constructorProps($class) as $parameter) {
            $props[$parameter->getName()] = self::isBool($parameter->getType());
        }
        if ($reflection->hasMethod('mount')) {
            foreach ($reflection->getMethod('mount')->getParameters() as $parameter) {
                $props[$parameter->getName()] ??= self::isBool($parameter->getType());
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
     * The data a component takes in its constructor, __construct(public array $items): all its arguments are public
     * properties. Such a component is made in PHP too: new Cart($items). A constructor with anything else takes
     * services, it is of the factory.
     *
     * @param class-string $class
     *
     * @return list<\ReflectionParameter>
     */
    public static function constructorProps(string $class): array
    {
        $parameters = self::reflection($class)->getConstructor()?->getParameters() ?? [];
        foreach ($parameters as $parameter) {
            if (!$parameter->isPromoted() || !self::reflection($class)->getProperty($parameter->getName())->isPublic()) {
                return [];
            }
        }

        return $parameters;
    }

    /**
     * The object of a tag: its constructor takes the props of its arguments, they are removed from $props.
     *
     * @param class-string         $class
     * @param array<string, mixed> $props
     */
    public static function create(string $name, string $class, array &$props, ComponentFactoryInterface $factory): object
    {
        $arguments = [];
        $missing = null;
        $parameters = self::constructorProps($class);
        foreach ($parameters as $parameter) {
            if (\array_key_exists($parameter->getName(), $props)) {
                $arguments[$parameter->getName()] = $props[$parameter->getName()];
            } elseif (!$parameter->isDefaultValueAvailable()) {
                $missing ??= $parameter;
            }
        }
        if ([] === $parameters) {
            return $factory->create($class);
        }
        if (null !== $missing) {
            $required = \sprintf('E-mail component "%s" requires the "%s" prop', $name, PropsResolver::templateName($missing->getName()));
            // public readonly Prices $prices: a service, if the container knows it
            if ([] === $arguments && $missing->getType() instanceof \ReflectionNamedType && !$missing->getType()->isBuiltin()) {
                try {
                    return $factory->create($class);
                } catch (\Throwable $exception) {
                    throw new \InvalidArgumentException($required, 0, $exception);
                }
            }

            throw new \InvalidArgumentException($required);
        }
        try {
            $component = new $class(...$arguments);
        } catch (\TypeError $exception) {
            throw new \InvalidArgumentException(\sprintf('The props of e-mail component "%s": %s', $name, $exception->getMessage()), 0, $exception);
        }
        $props = array_diff_key($props, $arguments);

        return $component;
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

        self::checkRequired($name, $component);

        return $props;
    }

    /**
     * A public property without a default that no prop gave: a component whose prop has no default.
     */
    public static function checkRequired(string $name, object $component): void
    {
        foreach (self::reflection($component::class)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && !$property->isInitialized($component)) {
                throw new \InvalidArgumentException(\sprintf('E-mail component "%s" requires the "%s" prop', $name, PropsResolver::templateName($property->getName())));
            }
        }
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
