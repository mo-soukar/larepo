<?php

namespace Soukar\Larepo\Interfaces;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Soukar\Larepo\Services\ClassUtilService;

abstract class DataObjectTransfer
{
    abstract public static function addRules(?FormRequest $request = null): array;

    abstract public static function updateRules(?FormRequest $request = null): array;

    /**
     * @return static
     */
    public static function fromRequest(?FormRequest $request = null): DataObjectTransfer
    {
        if ($request) {
            return static::fromArray($request->validated());
        }

        return static::fromArray(request()->all());
    }

    /**
     * @return static
     */
    public static function fromArray(array $data): DataObjectTransfer
    {
        $properties = ClassUtilService::getClassProperties(static::class);
        $reflection = new ReflectionClass(static::class);
        $constructor = $reflection->getConstructor();
        $hasReadonlyInput = self::hasReadonlyInputProperty($reflection, $data);

        $object = ($constructor === null || ($constructor->getNumberOfRequiredParameters() === 0 && ! $hasReadonlyInput))
            ? new static
            : $reflection->newInstanceWithoutConstructor();

        if ($hasReadonlyInput && $constructor !== null) {
            self::hydratePromotedDefaults($reflection, $constructor, $object, $data);
        }

        foreach ($properties as $property) {
            $propertyName = $property['property'];

            if (! array_key_exists($propertyName, $data)) {
                continue;
            }

            $setterMethod = self::resolveSetterMethod($reflection, $propertyName);

            if ($setterMethod !== null) {
                $setterMethod->invoke($object, $data[$propertyName]);

                continue;
            }

            $dataValue = $data[$propertyName];

            if ($property['isDto'] && is_array($dataValue) && is_string($property['type'])) {
                $dataValue = $property['type']::fromArray($dataValue);
            }

            if ($reflection->hasProperty($propertyName)) {
                $reflectionProperty = $reflection->getProperty($propertyName);
                $reflectionProperty->setValue($object, $dataValue);
            } else {
                $object->{$propertyName} = $dataValue;
            }
        }

        return $object;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray()
    {
        $reflection = new ReflectionClass($this);
        $data = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC | ReflectionProperty::IS_PROTECTED) as $property) {
            if ($property->isStatic() || ! $property->isInitialized($this)) {
                continue;
            }

            $data[$property->getName()] = $this->serializeValue($property->getValue($this));
        }

        foreach (get_object_vars($this) as $key => $value) {
            if (! array_key_exists($key, $data)) {
                $data[$key] = $this->serializeValue($value);
            }
        }

        return $data;
    }

    private static function resolveSetterMethod(ReflectionClass $reflection, string $propertyName): ?ReflectionMethod
    {
        $studlySetter = 'set'.Str::studly($propertyName);
        if ($reflection->hasMethod($studlySetter)) {
            $method = $reflection->getMethod($studlySetter);
            if (! $method->isStatic()) {
                return $method;
            }
        }

        $headlineSetter = 'set'.Str::replace(' ', '', Str::headline($propertyName));
        if ($headlineSetter !== $studlySetter && $reflection->hasMethod($headlineSetter)) {
            $method = $reflection->getMethod($headlineSetter);
            if (! $method->isStatic()) {
                return $method;
            }
        }

        return null;
    }

    private static function hasReadonlyInputProperty(ReflectionClass $reflection, array $data): bool
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && $reflection->hasProperty($key) && $reflection->getProperty($key)->isReadOnly()) {
                return true;
            }
        }

        return false;
    }

    private static function hydratePromotedDefaults(
        ReflectionClass $reflection,
        ReflectionMethod $constructor,
        object $object,
        array $data
    ): void {
        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();

            if (! $parameter->isPromoted() || array_key_exists($name, $data) || ! $parameter->isDefaultValueAvailable()) {
                continue;
            }

            if ($reflection->hasProperty($name)) {
                $property = $reflection->getProperty($name);
                if (! $property->isInitialized($object)) {
                    $property->setValue($object, $parameter->getDefaultValue());
                }
            }
        }
    }

    private function serializeValue(mixed $value): mixed
    {
        if ($value instanceof DataObjectTransfer) {
            return $value->toArray();
        }

        if (is_array($value)) {
            return array_map(fn ($item) => $this->serializeValue($item), $value);
        }

        return $value;
    }
}
