<?php

namespace Typefoundry\Letterpress\Component;

/**
 * Creates the object of a component: a new one for each <…>, its properties are filled by the props.
 */
interface ComponentFactoryInterface
{
    /**
     * @param class-string $class
     */
    public function create(string $class): object;
}
