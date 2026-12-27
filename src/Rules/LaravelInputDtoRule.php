<?php

declare(strict_types = 1);

namespace Noldors\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Rules\Rule;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Reflection\ClassReflection;
use Noldors\PHPStan\Configuration\ClassScope;

/**
 * @implements Rule<InClassMethodNode>
 */
final class LaravelInputDtoRule implements Rule
{
    public function __construct(
        private readonly ClassScope $validators,
        private readonly string|null $contract,
    ) {}

    private static function isInput(ClassReflection $class, string $contract): bool
    {
        if (! $class->isFinalByKeyword() || ! $class->is($contract)) {
            return false;
        }

        foreach ($class->getNativeReflection()->getProperties() as $property) {
            if ($property->isPrivate() && $property->isReadOnly() && ! $property->isVirtual()
                && $class->getNativeProperty($property->getName())->getNativeType()->isArray()->yes()) {
                return true;
            }
        }

        return false;
    }

    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $method = $node->getMethodReflection();

        if (null === $this->contract || 'validatetodto' !== \mb_strtolower($method->getName())
            || ! $this->validators->contains($node->getClassReflection()) || null === $node->getOriginalNode()->stmts) {
            return [];
        }

        $type = $method->getNativeReturnType();
        $classes = $type->getObjectClassReflections();

        $contract = \mb_ltrim($this->contract, '\\');

        if ([] !== $classes && $type->isObject()->yes() && \array_all($classes, static fn (ClassReflection $class): bool => self::isInput($class, $contract))) {
            return [];
        }

        return [RuleErrorBuilder::message('Return a final operation-specific DTO implementing ' . $this->contract . ' from validateToDto(). Keep the validated array in a private readonly property.')
            ->identifier('architecture.inputDto')->build()];
    }
}
