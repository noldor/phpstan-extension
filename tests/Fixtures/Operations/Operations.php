<?php

declare(strict_types = 1);

namespace OperationFixture;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException as Missing;

interface Input {}

final class Prepared implements Input
{
    public function __construct(private readonly array $values) {}
}

class MutableInput implements Input {}

final class Sort {}

final class Store
{
    public function handle(mixed ...$arguments): void {}

    public function fail(): void
    {
        throw new Missing();
    }
}

final class Worker
{
    public function run(): void
    {
        \abort_if(false, 404);
        throw new \DomainException();
    }
}

final class Controller
{
    public function run(): void
    {
        throw new Missing();
    }
}

namespace OperationFixture\Validation;

use OperationFixture\Prepared;
use OperationFixture\MutableInput;

final class Prepare
{
    public function validateToDto(array $input): Prepared
    {
        return new Prepared($input);
    }
}

final class Wrong
{
    public function validateToDto(array $input): array
    {
        return $input;
    }
}

final class Mutable
{
    public function validateToDto(array $input): MutableInput
    {
        return new MutableInput();
    }
}

namespace OperationFixture\Api;

use OperationFixture\Sort;
use OperationFixture\Store;
use OperationFixture\Validation\Prepare;
use Illuminate\Database\ConnectionInterface;

final class Change
{
    public function __construct(
        private readonly Store $store,
        private readonly Prepare $validator,
        private readonly ConnectionInterface $db,
    ) {}

    /** @param array{id:int, version:int, input:array{name:string}, items?:list<int>} $payload */
    public function __invoke(mixed $root, array $payload): void
    {
        $this->store->handle($payload['id'], $payload['version'], new Sort());
        $dto = $this->validator->validateToDto($payload['input']);
        $this->store->handle($payload['id'], $dto);
        $this->store->handle($payload);
        $this->store->handle($payload['input']);
        $this->store->handle($payload['items'] ?? []);
        $this->store->handle(name: $payload['input']['name']);
        $this->store->handle(...$payload);
        $this->db->transaction(static fn () => true);
        $this->db->statement('select 1');
        \file_put_contents('example', 'data');
        $this->store->handle(...);
    }
}

final class Technical
{
    public function __invoke(Store $store, array $args): void
    {
        $store->handle($args);
    }
}

namespace OperationFixture\Validation;

use OperationFixture\Input;
use OperationFixture\Prepared;

final class Another implements Input
{
    public function __construct(private readonly array $values) {}
}

final class Choice
{
    public function validateToDto(array $input): Prepared|Another
    {
        return isset($input['name']) ? new Prepared($input) : new Another($input);
    }
}

final class WrongStorage implements Input
{
    public function __construct(public array $values) {}
}

final class Broken
{
    public function validateToDto(array $input): WrongStorage
    {
        return new WrongStorage($input);
    }
}

namespace OperationFixture\Api;

use OperationFixture\Store;

final class MissingOwner
{
    public function __invoke(Store $store, array $args): int
    {
        $store->handle(...);

        return 42;
    }
}

final class Selected
{
    /** @param array{id:int, name:string, items:list<int>} $args */
    public function __invoke(Store $store, array $args): void
    {
        $store->handle($args['name'][0]);
        $store->handle(['id' => $args['id']]);
        $store->handle((int) $args['items'][0]);
        $store->handle($args['id'], $args['name']);
    }
}

final class Helper
{
    public function __invoke(Store $store, array $args): void
    {
        $store->fail();
        $unused = static fn () => $store->handle();
    }
}

final class Wrapped
{
    /** @param array{id:int, name:string|null, items:list<int>} $args */
    public function __invoke(Store $store, array $args): void
    {
        $method = 'handle';
        $store->$method((int) $args['id'], $args['name'][0] ?? '');
        $store->handle(['id' => (int) $args['id']]);
        $store->handle(['label' => $args['name'] ?? '']);
        $store->handle(['data' => ['id' => $args['id']]]);
        $callback = static fn (int $args) => $store->handle($args);
        \Illuminate\Support\Facades\DB::transaction(static fn () => true);
    }
}

namespace OperationFixture\Validation;

final class Wide
{
    /** @return \OperationFixture\Prepared */
    public function validateToDto(array $input): \OperationFixture\Input
    {
        return new \OperationFixture\Prepared($input);
    }
}

final class Raw
{
    public function validate(array $data): array
    {
        return $data;
    }
}

namespace OperationFixture\Internal;

final class Writer
{
    public function perform(): void {}
}

namespace OperationFixture\Api;

final class PassThrough
{
    /** @param array{input:array{id:int}} $args */
    public function __invoke(\OperationFixture\Store $store, array $args): void
    {
        $validator = new \OperationFixture\Validation\Raw();
        $store->handle($validator->validate($args['input']));
        $array = $args['input'];
        $store->handle($array);
        $store->handle(null, 123, 'test');
        (new \OperationFixture\Internal\Writer())->perform();
    }
}

interface BusinessField
{
    public function __invoke(mixed $root, array $args): void;
}

namespace OperationFixture\Validation;

interface ValidatorContract
{
    public function validateToDto(array $values): \OperationFixture\Input;
}

namespace OperationFixture\Api;

final class RawInput
{
    /** @param array{id:int, input:array{name:string}} $args */
    public function __invoke(\OperationFixture\Store $store, array $args): void
    {
        $store->handle((array) $args['id']);
        $store->handle(new \OperationFixture\Prepared($args['input']));
        $store->handle(new \OperationFixture\Sort());
        $store->handle(new \OperationFixture\Prepared($args['input'] ?? []));
        $store->handle(new \OperationFixture\Prepared((array) $args['input']));
        $store->handle(new \OperationFixture\Prepared(['id' => $args['id']]));
        $validated = new \OperationFixture\Validation\Raw();
        $store->handle(new \OperationFixture\Prepared($validated->validate($args['input'])));
    }
}

final class NoInput
{
    public function __construct(private readonly \OperationFixture\Store $store) {}

    public function __invoke(): void
    {
        $this->store->handle();
        $this->store->handle([]);
    }
}
