<?php

declare(strict_types = 1);

namespace Noldors\PHPStan\RestrictedUsage;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\ClassNameUsageLocation;
use PHPStan\Reflection\FunctionReflection;
use Noldors\PHPStan\Configuration\ClassScope;
use PHPStan\Rules\RestrictedUsage\RestrictedUsage;
use PHPStan\Rules\RestrictedUsage\RestrictedFunctionUsageExtension;
use PHPStan\Rules\RestrictedUsage\RestrictedClassNameUsageExtension;

final class LaravelHttpTransportExtension implements RestrictedClassNameUsageExtension, RestrictedFunctionUsageExtension
{
    public function __construct(
        private readonly ClassScope $owners,
    ) {}

    public function isRestrictedClassNameUsage(ClassReflection $classReflection, Scope $scope, ClassNameUsageLocation $location): RestrictedUsage|null
    {
        if (! $this->owners->contains($scope->getClassReflection())) {
            return null;
        }

        $httpTypes = [
            \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface::class,
            \Symfony\Component\HttpFoundation\Response::class,
            \Illuminate\Http\Exceptions\HttpResponseException::class,
        ];

        foreach ($httpTypes as $type) {
            if ($classReflection->is($type)) {
                return $this->restriction();
            }
        }

        return null;
    }

    public function isRestrictedFunctionUsage(FunctionReflection $functionReflection, Scope $scope): RestrictedUsage|null
    {
        if (! $this->owners->contains($scope->getClassReflection())) {
            return null;
        }

        return \in_array(\mb_strtolower($functionReflection->getName()), ['abort', 'abort_if', 'abort_unless', 'response', 'redirect'], true)
            ? $this->restriction() : null;
    }

    private function restriction(): RestrictedUsage
    {
        return RestrictedUsage::create('Return an application result or throw a domain exception. Map to HTTP in the transport adapter.', 'architecture.httpTransport');
    }
}
