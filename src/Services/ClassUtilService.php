<?php

namespace Soukar\Larepo\Services;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use Soukar\Larepo\Interfaces\DataObjectTransfer;

class ClassUtilService
{
    /**
     * @var array<class-string, array<int, array{property: string, type: ?string, isDto: bool}>>
     */
    private static array $propertiesCache = [];

    public static function propertyIsDto($property): bool
    {
        if (! $property instanceof ReflectionProperty) {
            return false;
        }

        return self::resolveDtoType($property) !== null;
    }

    public static function resolveDtoType(ReflectionProperty $property): ?string
    {
        $type = $property->getType();

        if ($type instanceof ReflectionNamedType) {
            return self::isDtoClassName($type->getName()) ? $type->getName() : null;
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $subType) {
                if ($subType instanceof ReflectionNamedType && self::isDtoClassName($subType->getName())) {
                    return $subType->getName();
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, array{property: string, type: ?string, isDto: bool}>
     */
    public static function getClassProperties(string $className)
    {
        if (isset(self::$propertiesCache[$className])) {
            return self::$propertiesCache[$className];
        }

        $cls = new ReflectionClass($className);
        $properties = [];

        foreach ($cls->getProperties() as $property) {
            $type = $property->getType();
            $dtoType = self::resolveDtoType($property);
            $typeName = $dtoType ?? ($type instanceof ReflectionNamedType ? $type->getName() : null);

            $properties[] = [
                'property' => $property->getName(),
                'type'     => $typeName,
                'isDto'    => $dtoType !== null,
            ];
        }

        return self::$propertiesCache[$className] = $properties;
    }

    private static function isDtoClassName(string $typeName): bool
    {
        if (! class_exists($typeName)) {
            return false;
        }

        $reflectionTypeClass = new ReflectionClass($typeName);

        return $reflectionTypeClass->isSubclassOf(DataObjectTransfer::class)
            || $typeName === DataObjectTransfer::class;
    }
}
