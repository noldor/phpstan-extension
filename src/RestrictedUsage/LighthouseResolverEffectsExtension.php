<?php

declare(strict_types = 1);

namespace Noldors\PHPStan\RestrictedUsage;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use Noldors\PHPStan\Configuration\ClassScope;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Rules\RestrictedUsage\RestrictedUsage;
use PHPStan\Rules\RestrictedUsage\RestrictedMethodUsageExtension;
use PHPStan\Rules\RestrictedUsage\RestrictedFunctionUsageExtension;

final class LighthouseResolverEffectsExtension implements RestrictedFunctionUsageExtension, RestrictedMethodUsageExtension
{
    private readonly ForbiddenApis $apis;

    /**
     * @param list<array{class: string, methods: list<string>}> $methods
     * @param list<string> $functions
     */
    public function __construct(
        private readonly ClassScope $resolvers,
        private readonly ClassScope $services,
        array $methods,
        array $functions,
    ) {
        $transactions = ['transaction', 'beginTransaction', 'commit', 'rollBack', 'afterCommit'];
        $methods[] = ['class' => \Illuminate\Database\ConnectionInterface::class, 'methods' => $transactions];
        $methods[] = ['class' => \Illuminate\Support\Facades\DB::class, 'methods' => $transactions];
        $this->apis = new ForbiddenApis($methods, $functions);
    }

    public function isRestrictedMethodUsage(ExtendedMethodReflection $methodReflection, Scope $scope): RestrictedUsage|null
    {
        if (! $this->resolvers->contains($scope->getClassReflection())) {
            return null;
        }

        $owner = $methodReflection->getDeclaringClass();

        if ($this->services->contains($owner)) {
            return RestrictedUsage::create('Call application services through the use case rather than directly from this resolver.', 'lighthouse.resolverService');
        }

        if (! $this->apis->matchesMethod($owner, $methodReflection->getName())) {
            return null;
        }

        return $this->restriction();
    }

    public function isRestrictedFunctionUsage(FunctionReflection $functionReflection, Scope $scope): RestrictedUsage|null
    {
        if (! $this->resolvers->contains($scope->getClassReflection()) || ! $this->apis->matchesFunction($functionReflection->getName())) {
            return null;
        }

        return $this->restriction();
    }

    private function restriction(): RestrictedUsage
    {
        return RestrictedUsage::create('Move transactions and effects from the resolver to the use case or a service it calls.', 'lighthouse.resolverEffect');
    }
}
