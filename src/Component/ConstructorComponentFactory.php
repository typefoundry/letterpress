<?php

namespace Typefoundry\Letterpress\Component;

/**
 * Components without dependencies: "new $class()". The Symfony bundle takes them from the container instead.
 */
final class ConstructorComponentFactory implements ComponentFactoryInterface
{
    public function create(string $class): object
    {
        return new $class();
    }
}
