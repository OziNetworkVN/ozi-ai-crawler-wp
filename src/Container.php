<?php

declare(strict_types=1);

namespace OziCrawler;

use InvalidArgumentException;

/**
 * Lightweight Dependency Injection Container
 */
class Container
{
    private array $instances = [];
    private array $bindings = [];
    private array $singletons = [];

    /**
     * Bind a resolver for a class/interface
     */
    public function bind(string $abstract, callable $resolver): void
    {
        $this->bindings[$abstract] = $resolver;
    }

    /**
     * Bind a singleton resolver
     */
    public function singleton(string $abstract, callable $resolver): void
    {
        $this->singletons[$abstract] = $resolver;
    }

    /**
     * Get an instance from the container
     */
    public function get(string $abstract): mixed
    {
        // Check if we have a singleton instance already
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        // Check if it's a singleton binding
        if (isset($this->singletons[$abstract])) {
            $instance = ($this->singletons[$abstract])($this);
            $this->instances[$abstract] = $instance;
            return $instance;
        }

        // Check if it's a regular binding
        if (isset($this->bindings[$abstract])) {
            return ($this->bindings[$abstract])($this);
        }

        throw new InvalidArgumentException("Binding not found for: {$abstract}");
    }

    /**
     * Check if a binding exists
     */
    public function has(string $abstract): bool
    {
        return isset($this->instances[$abstract]) || 
               isset($this->singletons[$abstract]) || 
               isset($this->bindings[$abstract]);
    }
}
