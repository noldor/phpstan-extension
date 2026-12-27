<?php

declare(strict_types = 1);

namespace Noldors\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Rules\Rule;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Node\ClassMethodsNode;
use Noldors\PHPStan\Analysis\Calls;
use PHPStan\Node\Method\MethodCall;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Reflection\ReflectionProvider;
use Noldors\PHPStan\Configuration\ClassScope;

/**
 * @implements Rule<ClassMethodsNode>
 */
final class LighthouseOperationInputRule implements Rule
{
    private readonly Calls $calls;

    public function __construct(
        ReflectionProvider $reflectionProvider,
        private readonly ClassScope $resolvers,
        private readonly ClassScope $useCases,
        private readonly string|null $contract,
    ) {
        $this->calls = new Calls($reflectionProvider);
    }

    private static function fromInput(Node\Expr $value, string $input): bool
    {
        return match (true) {
            $value instanceof Node\Expr\Variable => $value->name === $input,
            $value instanceof Node\Expr\ArrayDimFetch => self::fromInput($value->var, $input),
            $value instanceof Node\Expr\Cast => self::fromInput($value->expr, $input),
            $value instanceof Node\Expr\BinaryOp\Coalesce => self::fromInput($value->left, $input) || self::fromInput($value->right, $input),
            $value instanceof Node\Expr\Array_ => \array_any($value->items, static fn ($item): bool => self::fromInput($item->value, $input)),
            default => false,
        };
    }

    public function getNodeType(): string
    {
        return ClassMethodsNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $resolver = $node->getClass()->getMethod('__invoke');

        if (null === $resolver || null === $resolver->stmts || ! $this->useCases->isConfigured()
            || ! $this->resolvers->contains($node->getClassReflection())) {
            return [];
        }

        $invocations = \array_filter($node->getMethodCalls(), $this->callsUseCase(...));

        if ([] === $invocations) {
            return [RuleErrorBuilder::message('Call handle() on a configured use case directly in the business resolver\'s __invoke() method.')
                ->identifier('lighthouse.operationOwner')->line($resolver->getStartLine())->build()];
        }

        $parameter = $resolver->params[1]->var ?? null;
        $input = $parameter instanceof Node\Expr\Variable && \is_string($parameter->name) ? $parameter->name : null;

        $errors = [];

        foreach ($invocations as $invocation) {
            $call = $invocation->getNode();

            if (! $call instanceof Node\Expr\MethodCall) {
                continue;
            }

            foreach ($call->getArgs() as $argument) {
                if ($this->structured($argument->value, $invocation->getScope(), $input)) {
                    $errors[] = RuleErrorBuilder::message('Prepare structured resolver input with validateToDto() and pass the DTO to the use case. Keep independent scalars and prepared query components separate.')
                        ->identifier('lighthouse.structuredInput')->line($argument->getStartLine())->build();

                    break;
                }
            }
        }

        return $errors;
    }

    private function callsUseCase(MethodCall $invocation): bool
    {
        $call = $invocation->getNode();
        $scope = $invocation->getScope();

        return $call instanceof Node\Expr\MethodCall && ! $call->isFirstClassCallable()
            && ! $scope->isInAnonymousFunction()
            && '__invoke' === \mb_strtolower($scope->getFunctionName() ?? '')
            && 'handle' === $this->calls->methodName($call, $scope)
            && \array_any($scope->getType($call->var)->getObjectClassReflections(), $this->useCases->contains(...));
    }

    private function structured(Node\Expr $value, Scope $scope, string|null $input): bool
    {
        if ($value instanceof Node\Expr\BinaryOp\Coalesce) {
            return $this->structured($value->left, $scope, $input) || $this->structured($value->right, $scope, $input);
        }

        $type = $scope->getType($value);

        if (! $type->isNull()->yes() && TypeCombinator::removeNull($type)->isArray()->yes()) {
            return true;
        }

        if ($value instanceof Node\Expr\Cast) {
            return $this->structured($value->expr, $scope, $input);
        }

        if (null === $input) {
            return false;
        }

        if ($value instanceof Node\Expr\New_ && null !== $this->contract && new ObjectType($this->contract)->isSuperTypeOf($type)->yes()) {
            return \array_any($value->getArgs(), static fn (Node\Arg $argument): bool => self::fromInput($argument->value, $input));
        }

        if (! self::fromInput($value, $input)) {
            return false;
        }

        if ($value instanceof Node\Expr\ArrayDimFetch && $value->var instanceof Node\Expr\ArrayDimFetch) {
            return ! TypeCombinator::removeNull($scope->getType($value->var))->isString()->yes();
        }

        return $value instanceof Node\Expr\Variable;
    }
}
