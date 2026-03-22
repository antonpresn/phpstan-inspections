<?php declare(strict_types=1);

// Test cases for StaticInvocationViaThisLaravelRule
// Laravel-optimized version that detects static method calls using -> instead of ::,
// with enhanced skipping for Laravel Facades, Eloquent models, builders, and where* methods.

class AppService
{
    public static function configure(): string
    {
        return 'configured';
    }

    public static function reset(): void
    {
    }

    public function instanceMethod(): string
    {
        return 'instance';
    }

    // Positive cases - should trigger errors

    public function testThisStaticCall(): void
    {
        // Should trigger: 'self::configure(...)' should be used instead.
        $result = $this->configure();
    }

    public function testThisStaticCallReset(): void
    {
        // Should trigger: 'self::reset(...)' should be used instead.
        $this->reset();
    }

    public function testExpressionStaticCall(): void
    {
        $svc = new self();

        // Should trigger: '...::configure(...)' should be used instead.
        $result = $svc->configure();
    }

    public function testVariableStaticCall(): void
    {
        $service = new AppService();

        // Should trigger: '...::reset(...)' should be used instead.
        $service->reset();
    }

    // Negative cases - should NOT trigger errors

    public function testInstanceMethodCall(): void
    {
        // Should NOT trigger - this is an instance method
        $result = $this->instanceMethod();
    }

    public function testParameterStaticCall(AppService $param): void
    {
        // Should NOT trigger - $param is a function parameter
        $result = $param->configure();
    }

    public function testCorrectStaticCall(): void
    {
        // Should NOT trigger - already using ::
        $result = self::configure();
        AppService::reset();
    }
}

// Negative cases - Laravel Facade usage should be skipped
// (These would only trigger if the Illuminate classes are available for reflection.)

class LaravelFacadeExample
{
    public function testFacadeCall(): void
    {
        // Should NOT trigger - Facade methods are skipped
        // In a real Laravel project, Cache::get() etc. are resolved via Facades
    }
}

// Negative cases - Eloquent where* methods should be skipped

class EloquentWhereExample
{
    public function testWhereMethodsSkipped(): void
    {
        // Should NOT trigger - any method starting with "where" is skipped
        // e.g. $this->where(...), $this->whereNull(...), $this->whereNotNull(...)
    }
}

// Negative cases - Eloquent core methods should be skipped

class EloquentCoreExample
{
    public function testEloquentCoreMethodsSkipped(): void
    {
        // Should NOT trigger - Eloquent Model/Builder/Query\Builder/Collection methods are skipped
        // e.g. $this->find(...), $this->first(...), $this->get(...), $this->create(...)
    }
}

// Negative cases - classes under Illuminate namespace are skipped

class IlluminateClassExample
{
    public function testIlluminateClassSkipped(): void
    {
        // Should NOT trigger - declaring class in Illuminate\* namespace is skipped
    }
}

// Edge case: non-Laravel static calls on a variable inside a closure

class ClosureEdgeCase
{
    public static function compute(): int
    {
        return 42;
    }

    public function testClosureUseVariable(): void
    {
        $obj = new self();

        $closure = function () use ($obj) {
            // Should NOT trigger - $obj is a use variable (parameter-like)
            return $obj->compute();
        };
    }

    public function testDirectStaticInClosure(): void
    {
        $closure = function () {
            // Should trigger: 'self::compute(...)' should be used instead.
            return $this->compute();
        };
    }
}
