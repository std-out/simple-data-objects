<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects;

use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\LazyCollection;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidatorFactory;
use Illuminate\Validation\ValidationException;
use JsonSerializable;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;
use StdOut\SimpleDataObjects\Contracts\DataObject;
use StdOut\SimpleDataObjects\Exceptions\DataHydrationException;
use StdOut\SimpleDataObjects\Support\ClassMeta;
use StdOut\SimpleDataObjects\Support\ConfigurationErrors;
use StdOut\SimpleDataObjects\Support\Equivalence;
use StdOut\SimpleDataObjects\Support\HydratorCompiler;
use StdOut\SimpleDataObjects\Support\InputNormalizer;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\OutputOnlyParameter;
use StdOut\SimpleDataObjects\Support\PrivateProperty;
use StdOut\SimpleDataObjects\Support\RestrictedConstructor;
use StdOut\SimpleDataObjects\Support\SchemaGenerator;
use StdOut\SimpleDataObjects\Support\SerializerCompiler;
use StdOut\SimpleDataObjects\Support\ValueCaster;
use StdOut\SimpleDataObjects\Support\XmlStream;
use Stringable;

/** @implements Arrayable<string, mixed> */
abstract class BaseData implements Arrayable, DataObject, JsonSerializable, Stringable
{
    private static ?ValidatorFactory $validatorFactory = null;

    /** @var array<class-string, \ReflectionClass<BaseData>> */
    private static array $reflectors = [];

    /**
     * Universal factory: accepts an array, an Eloquent model or any
     * Arrayable, stdClass, JsonSerializable, any Traversable, a JSON string,
     * a plain object (public properties), or an existing instance of the
     * same class (returned as-is — instances are immutable).
     */
    public static function from(#[\SensitiveParameter] mixed $data): static
    {
        $hydrate = HydratorCompiler::$hydrators[static::class] ?? HydratorCompiler::compile(static::class);

        if (is_array($data)) {
            /** @var static */
            return $hydrate($data);
        }

        if ($data instanceof static) {
            return $data;
        }

        /** @var static */
        return $hydrate(InputNormalizer::normalize(static::class, $data));
    }

    /**
     * Returns an uninitialized lazy ghost (PHP 8.4): hydration cost is
     * deferred until the first property access. Use when many DTOs are
     * created but only some are ever read. Note that invalid input therefore
     * throws on first access, not here.
     */
    public static function fromLazy(#[\SensitiveParameter] mixed $data): static
    {
        if ($data instanceof static) {
            return $data;
        }

        $class = static::class;
        $reflector = self::$reflectors[$class] ??= new \ReflectionClass($class);

        // A ghost's class is fixed at creation, so a #[Discriminator] class
        // must resolve the concrete class eagerly; hydration stays deferred.
        if ($reflector->isAbstract()) {
            $meta = MetadataRegistry::get($class);

            if ($meta->discriminatorField !== null) {
                $normalized = is_array($data) ? $data : InputNormalizer::normalize($class, $data);

                return self::resolveDiscriminated($meta, $normalized)::fromLazy($normalized);
            }
        }

        /** @var static */
        return $reflector->newLazyGhost(static function (object $ghost) use ($class, $data): void {
            $normalized = is_array($data) ? $data : InputNormalizer::normalize($class, $data);

            // Kept inside the initializer (not hoisted into fromLazy()) so a
            // cold metadata cache is only ever built on first property access.
            $meta = MetadataRegistry::get($class);

            if (! $meta->hasConstructor) {
                (HydratorCompiler::$populators[$class] ?? HydratorCompiler::compilePopulate($class))($normalized, $ghost);

                return;
            }

            $args = (HydratorCompiler::$argResolvers[$class] ?? HydratorCompiler::compileArgs($class))($normalized);

            try {
                $ghost->__construct(...$args);
            } catch (\Throwable $e) {
                RestrictedConstructor::retry($e, $ghost, $args);
            }

            // Hybrid: the constructor only covers its own parameters — the
            // extra properties still need populating, same mechanism as the
            // constructor-less path above.
            if ($meta->hasExtraProperties) {
                (HydratorCompiler::$populators[$class] ?? HydratorCompiler::compilePopulate($class))($normalized, $ghost);
            }
        });
    }

    public static function tryFrom(#[\SensitiveParameter] mixed $data): ?static
    {
        try {
            return static::from($data);
        } catch (\Throwable $e) {
            return ConfigurationErrors::caused($e) ? throw $e : null;
        }
    }

    /**
     * Like from(), but input never makes it throw — every failure is collected
     * into the returned result instead of aborting on the first one. An error
     * in a data class itself is thrown, as from() and tryFrom() throw it.
     *
     * @return HydrationResult<static>
     */
    public static function fromResult(#[\SensitiveParameter] mixed $data): HydrationResult
    {
        $collect = HydratorCompiler::$collectingHydrators[static::class] ?? HydratorCompiler::compileCollecting(static::class);

        if (is_array($data)) {
            /** @var HydrationResult<static> */
            return $collect($data);
        }

        if ($data instanceof static) {
            return HydrationResult::success($data);
        }

        try {
            $data = InputNormalizer::normalize(static::class, $data);
        } catch (DataHydrationException $e) {
            return HydrationResult::failure(['$input' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ConfigurationErrors::rethrow($e);

            return HydrationResult::failure(['$input' => 'Input could not be normalized.']);
        }

        /** @var HydrationResult<static> */
        return $collect($data);
    }

    /**
     * @param  iterable<mixed>  $items
     * @return TypedDataCollection<static>
     */
    public static function collection(#[\SensitiveParameter] iterable $items): TypedDataCollection
    {
        return TypedDataCollection::of(static::class, $items);
    }

    /** @return array<string, mixed> */
    public static function jsonSchema(): array
    {
        return SchemaGenerator::generate(static::class);
    }

    /**
     * Like `collection()`, but hydrates one item at a time as the collection
     * is consumed instead of materializing the whole array upfront. Use this
     * for large iterables (a DB cursor, a generator reading a big CSV) where
     * holding every hydrated instance in memory at once would be wasteful.
     *
     * @param  iterable<mixed>  $items
     * @return LazyCollection<int, static>
     */
    public static function lazyCollection(#[\SensitiveParameter] iterable $items): LazyCollection
    {
        $class = static::class;

        return LazyCollection::make(static function () use ($items, $class): \Generator {
            $hydrate = HydratorCompiler::$hydrators[$class] ?? HydratorCompiler::compile($class);

            foreach ($items as $item) {
                yield $item instanceof $class
                    ? $item
                    : $hydrate(is_array($item) ? $item : InputNormalizer::normalize($class, $item));
            }
        });
    }

    /**
     * Streams the elements at `$path` (slash-separated element names from the
     * root) of an XML file, hydrating one at a time. Requires ext-xmlreader.
     *
     * @return LazyCollection<int, static>
     */
    public static function lazyXml(string $uri, string $path): LazyCollection
    {
        $class = static::class;

        return LazyCollection::make(static function () use ($class, $uri, $path): \Generator {
            $hydrate = HydratorCompiler::$hydrators[$class] ?? HydratorCompiler::compile($class);

            foreach (XmlStream::read($class, $uri, $path) as $row) {
                yield $hydrate($row);
            }
        });
    }

    /** Explicit alias of from() for JSON input — same decoding and errors. */
    public static function fromJson(#[\SensitiveParameter] string $json): static
    {
        return static::from($json);
    }

    public function with(#[\SensitiveParameter] mixed ...$overrides): static
    {
        $meta = MetadataRegistry::get(static::class);
        $current = get_object_vars($this);
        $ctorArgs = [];
        $extra = [];

        foreach ($meta->parameters as $param) {
            if ($param->xmlSource === OutputOnlyParameter::SOURCE) {
                continue;
            }

            if (array_key_exists($param->phpName, $overrides)) {
                $value = $overrides[$param->phpName];
                $value = match (true) {
                    $param->isPlain && $param->scalarType === null => $value,
                    $param->isSensitive => ValueCaster::castSensitive($param, $value, static::class),
                    default => ValueCaster::cast($param, $value),
                };
                unset($overrides[$param->phpName]);
            } else {
                if (! \array_key_exists($param->phpName, $current)) {
                    $current += PrivateProperty::values($this, $param->phpName);
                }

                $value = $current[$param->phpName];
            }

            if ($param->viaConstructor) {
                $ctorArgs[] = $value;
            } else {
                $extra[$param->phpName] = $value;
            }
        }

        if ($overrides !== []) {
            throw new \InvalidArgumentException(
                sprintf('Unknown propert%s [%s] for %s::with().', count($overrides) === 1 ? 'y' : 'ies', implode(', ', array_keys($overrides)), static::class),
            );
        }

        try {
            $instance = $meta->hasConstructor ? new static(...$ctorArgs) : new static;
        } catch (\Throwable $e) { // @phpstan-ignore catch.neverThrown
            $instance = RestrictedConstructor::retry($e, static::class, $ctorArgs);
        }

        // Extra (non-constructor) properties — constructor-less classes and
        // hybrid classes' extra fields.
        if ($extra !== []) {
            PrivateProperty::writeExtras($instance, $extra);
        }

        return $instance;
    }

    public static function fromValidated(#[\SensitiveParameter] mixed $data): static
    {
        if ($data instanceof static) {
            return $data;
        }

        $array = is_array($data) ? $data : InputNormalizer::normalize(static::class, $data);
        $meta = MetadataRegistry::get(static::class);

        // Delegate before validating so the concrete class's rules apply,
        // not the (usually empty) rules of the abstract base.
        if ($meta->discriminatorField !== null) {
            /** @var static */
            return self::resolveDiscriminated($meta, $array)::fromValidated($array);
        }

        $piped = self::validatedInput($meta, $array);

        if (! $meta->pipesBeforeValidation) {
            return static::from($piped);
        }

        if ($meta->rejectUnknownKeys && ($unknown = $meta->unknownKeys($array)) !== []) {
            throw DataHydrationException::unknownKeys(static::class, $unknown);
        }

        $hydrate = HydratorCompiler::$pipelessHydrators[static::class] ?? HydratorCompiler::compilePipeless(static::class);

        /** @var static */
        return $hydrate($piped);
    }

    /**
     * fromResult(), with Rules validation errors merged into the same map
     * (validation errors win on a key collision). Throws only for an error in
     * a data class itself, like fromResult().
     *
     * @return HydrationResult<static>
     */
    public static function fromValidatedResult(#[\SensitiveParameter] mixed $data): HydrationResult
    {
        if ($data instanceof static) {
            return HydrationResult::success($data);
        }

        if (! is_array($data)) {
            try {
                $data = InputNormalizer::normalize(static::class, $data);
            } catch (DataHydrationException $e) {
                return HydrationResult::failure(['$input' => $e->getMessage()]);
            } catch (\Throwable $e) {
                ConfigurationErrors::rethrow($e);

                return HydrationResult::failure(['$input' => 'Input could not be normalized.']);
            }
        }

        $meta = MetadataRegistry::get(static::class);

        // Same delegation as fromValidated(): the concrete class's rules apply
        if ($meta->discriminatorField !== null) {
            try {
                $target = self::resolveDiscriminated($meta, $data);
            } catch (DataHydrationException $e) {
                return HydrationResult::failure([(string) $meta->discriminatorField => $e->getMessage()]);
            }

            /** @var HydrationResult<static> */
            return $target::fromValidatedResult($data);
        }

        $pipeErrors = [];

        if ($meta->pipesBeforeValidation) {
            [$piped, $pipeErrors] = $meta->runPipes($data, static::class);

            if (isset($pipeErrors['$pipeline'])) {
                return HydrationResult::failure($pipeErrors);
            }

            if ($meta->rejectUnknownKeys && ($unknown = $meta->unknownKeys($data)) !== []) {
                $pipeErrors['$unknown'] = DataHydrationException::unknownKeys(static::class, $unknown)->getMessage();
            }

            $data = $piped;
        }

        try {
            [$input, $rules, $data] = $meta->validationInput($data);
        } catch (\Throwable $e) {
            ConfigurationErrors::rethrow($e);

            return HydrationResult::failure([...$pipeErrors, '$input' => 'Input could not be normalized.']);
        }

        if ($meta->pipesBeforeValidation) {
            $collect = HydratorCompiler::$pipelessCollectingHydrators[static::class] ?? HydratorCompiler::compilePipelessCollecting(static::class);
            /** @var HydrationResult<static> $result */
            $result = $collect($data);
        } else {
            $result = static::fromResult($data);
        }

        $errors = $rules === [] ? $pipeErrors : [...$pipeErrors, ...self::validationErrors($input, $rules)];

        return $errors === [] ? $result : HydrationResult::failure([...$result->errors(), ...$errors]);
    }

    /** @throws ValidationException */
    public static function validate(#[\SensitiveParameter] mixed $data): void
    {
        $meta = MetadataRegistry::get(static::class);

        // Same delegation as fromValidated(): the concrete class's rules apply
        if ($meta->discriminatorField !== null) {
            $array = is_array($data) ? $data : InputNormalizer::normalize(static::class, $data);
            self::resolveDiscriminated($meta, $array)::validate($array);

            return;
        }

        if ($meta->validationRules === [] && ! $meta->cascadesNestedRules && ! $meta->pipesBeforeValidation) {
            return;
        }

        self::validatedInput($meta, is_array($data) ? $data : InputNormalizer::normalize(static::class, $data));
    }

    /**
     * Pipes the input, validates the piped values and returns them.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     *
     * @throws ValidationException
     */
    private static function validatedInput(ClassMeta $meta, #[\SensitiveParameter] array $data): array
    {
        if ($meta->pipesBeforeValidation) {
            [$data, $pipeErrors] = $meta->runPipes($data, static::class);

            if ($pipeErrors !== []) {
                $validator = self::validatorFactory()->make([], []);

                foreach (array_keys($pipeErrors) as $key) {
                    $validator->errors()->add((string) $key, 'Input could not be processed.');
                }

                throw new ValidationException($validator);
            }
        }

        [$input, $rules, $hydratable] = $meta->validationInput($data);

        if ($rules !== []) {
            self::runValidation($input, $rules);
        }

        return $hydratable;
    }

    /**
     * @param  array<mixed>  $input
     * @param  array<mixed>  $rules
     * @return array<string, string>
     */
    private static function validationErrors(#[\SensitiveParameter] array $input, array $rules): array
    {
        try {
            $validator = self::validatorFactory()->make($input, $rules);

            if (! $validator->fails()) {
                return [];
            }
        } catch (\Throwable) {
            return ['$input' => 'Input could not be validated.'];
        }

        $errors = [];

        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors[$key] = $messages[0];
        }

        return $errors;
    }

    /**
     * @param  array<mixed>  $input
     * @param  array<mixed>  $rules
     *
     * @throws ValidationException
     */
    private static function runValidation(#[\SensitiveParameter] array $input, array $rules): void
    {
        $factory = self::validatorFactory();
        $validator = $factory->make($input, $rules);

        try {
            $failed = $validator->fails();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            $validator = $factory->make([], []);
            $validator->errors()->add('$input', 'Input could not be validated.');

            throw new ValidationException($validator);
        }

        if ($failed) {
            $exception = $validator->getException();

            throw new $exception($validator);
        }
    }

    /**
     * @param  array<mixed>  $data
     * @return class-string<static>
     *
     * @throws DataHydrationException
     */
    private static function resolveDiscriminated(ClassMeta $meta, #[\SensitiveParameter] array $data): string
    {
        /** @var class-string<static>|null $target */
        $target = $meta->resolveDiscriminatedClass($data);

        return $target ?? throw DataHydrationException::unresolvedDiscriminator(
            static::class,
            (string) $meta->discriminatorField,
            $data[$meta->discriminatorField] ?? null,
        );
    }

    public static function setValidatorFactory(ValidatorFactory $factory): void
    {
        self::$validatorFactory = $factory;
    }

    private static function validatorFactory(): ValidatorFactory
    {
        if (self::$validatorFactory !== null) {
            return self::$validatorFactory;
        }

        $container = Container::getInstance();
        if ($container->bound('validator')) {
            // Not memoized: long-running runtimes (Octane) may rebind the
            // container between requests; resolving a singleton is cheap.
            /** @var ValidatorFactory $factory */
            $factory = $container->make('validator');

            return $factory;
        }

        return self::$validatorFactory = new ValidatorFactory(
            new Translator(
                new ArrayLoader,
                'en',
            ),
        );
    }

    public function equals(self $other): bool
    {
        if ($other::class !== static::class) {
            return false;
        }

        $encryptions = EncryptedCast::$encryptions;
        $a = $this->toArray();

        if (EncryptedCast::$encryptions !== $encryptions) {
            return Equivalence::between(SerializerCompiler::comparable($this), SerializerCompiler::comparable($other))
                || $a === $other->toArray();
        }

        $b = $other->toArray();

        return $a === $b
            || (EncryptedCast::$encryptions === $encryptions
                ? Equivalence::between($a, $b)
                : Equivalence::between(SerializerCompiler::comparable($this), SerializerCompiler::comparable($other)));
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    public function diff(self $other): array
    {
        $encryptions = EncryptedCast::$encryptions;
        $a = $this->toArray();
        $b = $other->toArray();
        [$comparableA, $comparableB] = EncryptedCast::$encryptions === $encryptions
            ? [$a, $b]
            : [SerializerCompiler::comparable($this), SerializerCompiler::comparable($other)];

        $result = [];

        foreach (array_keys($a + $b) as $key) {
            if (! Equivalence::between($comparableA[$key] ?? null, $comparableB[$key] ?? null)) {
                $result[$key] = [$a[$key] ?? null, $b[$key] ?? null];
            }
        }

        return $result;
    }

    public function toArray(?string $context = null): array
    {
        if ($context === null) {
            return (SerializerCompiler::$serializers[static::class] ?? SerializerCompiler::compile(static::class))($this);
        }

        return (SerializerCompiler::$contextualSerializers[static::class][$context] ?? SerializerCompiler::compile(static::class, $context))($this, $context);
    }

    public function toJson(int $flags = 0, ?string $context = null): string
    {
        return json_encode($this->toArray($context), $flags | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function only(string ...$keys): array
    {
        return array_intersect_key($this->toArray(), array_flip($keys));
    }

    /** @return array<string, mixed> */
    public function except(string ...$keys): array
    {
        return array_diff_key($this->toArray(), array_flip($keys));
    }

    /** @return array<string, mixed> */
    public function definedOnly(?string $context = null): array
    {
        return $this->toArray($context);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->toJson();
    }
}
