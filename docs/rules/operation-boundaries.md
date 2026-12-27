# Operation boundaries

These opt-in PHPStan checks belong to the [Laravel set](../README.md).
Select classes by their actual responsibility using the
[application scopes](../laravel-application.md). All new scopes start empty
and the DTO interface defaults to null.

```neon
parameters:
    noldors:
        laravel:
            operationServices:
                namespaces: [Company\Services]
            operationResolvers:
                namespaces: [Company\Api\Mutations, Company\Api\Queries]
                excludedClasses: [Company\Api\Queries\Health]
            useCases:
                namespaces: [Company\Application]
            validators:
                namespaces: [Company\Validation]
            inputDtoInterface: Company\Contracts\InputData
            transportFree:
                namespaces: [Company\Application, Company\Domain]
```

## Resolver delegation and input

Select only business operations in `operationResolvers`. Keep technical fields,
ordinary output projections and framework relationship helpers outside this
scope. Keep the [invokable class check](lighthouse-class-contracts.md) enabled
for the larger set of Lighthouse field handlers.

- `lighthouse.operationOwner` expects a direct `handle()` call on a configured
  use case inside the declared `__invoke` method. Both scopes must be set. PHPStan must know
  the receiver type, for example through a typed dependency or Larastan.
  A first-class callable or a callback body does not count as direct delegation.
- `lighthouse.structuredInput` checks arguments of those calls. It flags the
  resolver's entire second parameter, unpacking that bag, direct nested
  input offsets and any inferred array or nullable array, including aliases,
  rebuilt arrays and array-returning validators. With `inputDtoInterface` set,
  inline construction of a DTO directly from resolver arguments is also flagged.
  Use this scope for operations
  with an object contract for structured data. Scalar casts and coalescing
  do not hide raw input.
  Use a validator to prepare a specific DTO. Independent scalar arguments,
  including an ID with a version, and prepared query objects remain valid.

```php
// Rejected for an array-shaped input field.
$this->store->handle($actor, $args['input']);

// Accepted.
$input = $this->validator->validateToDto($args['input']);
$this->store->handle($actor, $input);
$this->remove->handle($actor, $args['id'], $args['version']);
```

This is a local call check. It cannot prove execution on every branch or track
input through arbitrary aliases, helper calls, dynamically resolved services
and unknown field types. Verify those cases through review and behavior tests.

## Validator result

With `validators` and `inputDtoInterface` configured, `architecture.inputDto`
checks the native result of each concrete `validateToDto` method. Each
alternative must be a final implementation of the configured contract with
a native private readonly array for validated data. Unions of valid DTOs are allowed.
This checks storage structure, not which data the constructor actually saves.
Plain validators and query component preparation keep their own contracts.

## Effects and HTTP

`lighthouse.resolverService` flags direct calls from operation resolvers to
methods declared by configured `operationServices`. Move application service
calls into the use case. Leave validator and framework adapters outside this
service scope.

`lighthouse.resolverEffect` rejects direct writes, delivery and external
effects in selected operation resolvers, plus transaction APIs on Laravel
database connections and the DB facade. It reuses the configured
[validation side-effect selectors](laravel-validation-side-effects.md).
For example, move a call to `$connection->transaction(...)` or
`$model->save()` into the use case or its service.

`architecture.httpTransport` flags Symfony HTTP exception and response types,
Laravel HTTP response exceptions, and global abort, response and redirect helpers
inside `transportFree`. Return an application result or raise a domain exception.
Translate it in the HTTP adapter. Select only transport-independent classes.
The [use-case transport rule](laravel-dependency-access.md) separately covers
request and GraphQL context types configured for use cases.

These are direct API restrictions. Test authorization after waits, transaction
rollback, audit durability and safe retries against the actual application.
