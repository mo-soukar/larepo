<?php

namespace Soukar\Larepo\Tests\Unit;

use Illuminate\Foundation\Http\FormRequest;
use Soukar\Larepo\Interfaces\DataObjectTransfer;
use Soukar\Larepo\Tests\TestCase;

class DataObjectTransferTest extends TestCase
{
    public function test_supports_nested_dtos_union_types_protected_properties_and_setters(): void
    {
        $dto = SamplePostDTO::fromArray([
            'title'          => 'hello world',
            'identifier'     => 42,
            'protected_note' => 'visible-in-array',
            'internal_state' => 'do-not-leak',
            'author'         => ['name' => 'Mohammad'],
            'tags'           => [
                SampleTagDTO::fromArray(['label' => 'laravel']),
                SampleTagDTO::fromArray(['label' => 'php']),
            ],
        ]);

        $this->assertInstanceOf(SamplePostDTO::class, $dto);
        $this->assertSame('HELLO WORLD', $dto->title);
        $this->assertSame(42, $dto->identifier);
        $this->assertInstanceOf(SampleAuthorDTO::class, $dto->author);
        $this->assertSame('Mohammad', $dto->author->name);

        // Private helper properties must NOT leak into toArray() (preserves existing get_object_vars BC!)
        $array = $dto->toArray();
        $this->assertArrayNotHasKey('internal_state', $array);
        $this->assertSame([
            'title'          => 'HELLO WORLD',
            'identifier'     => 42,
            'protected_note' => 'visible-in-array',
            'author'         => ['name' => 'Mohammad'],
            'tags'           => [
                ['label' => 'laravel'],
                ['label' => 'php'],
            ],
        ], $array);
    }

    public function test_supports_dto_with_required_constructor_parameters(): void
    {
        $dto = StrictConstructorDTO::fromArray([
            'name' => 'Larepo',
            'age'  => 3,
        ]);

        $this->assertSame('Larepo', $dto->name);
        $this->assertSame(3, $dto->age);
        $this->assertSame(['name' => 'Larepo', 'age' => 3], $dto->toArray());
    }

    public function test_from_request_uses_late_static_binding_and_preserves_override_bc(): void
    {
        $request = new class extends FormRequest {
            public function validated($key = null, $default = null): array
            {
                return ['name' => 'Custom'];
            }
        };

        $dto = OverriddenFromArrayDTO::fromRequest($request);

        $this->assertInstanceOf(OverriddenFromArrayDTO::class, $dto);
        $this->assertSame('overridden:Custom', $dto->name);
        $this->assertSame(['name' => 'overridden:Custom', 'extra' => true], $dto->toArray());
    }

    public function test_backward_compatibility_with_legacy_dto_signature(): void
    {
        $dto = LegacySignatureDTO::fromArray(['title' => 'Legacy']);
        $this->assertSame(['title' => 'Legacy'], $dto->toArray());
        $this->assertSame(['title' => 'required'], LegacySignatureDTO::addRules());
    }
}

class SampleAuthorDTO extends DataObjectTransfer
{
    public string $name;

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class SampleTagDTO extends DataObjectTransfer
{
    public string $label;

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class SamplePostDTO extends DataObjectTransfer
{
    public string $title;

    public string|int|null $identifier = null;

    protected string $protected_note;

    private string $internal_state = 'default';

    public ?SampleAuthorDTO $author = null;

    public array $tags = [];

    public function setTitle(string $title): void
    {
        $this->title = strtoupper($title);
    }

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class StrictConstructorDTO extends DataObjectTransfer
{
    public function __construct(
        public string $name,
        public int $age
    ) {
    }

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class OverriddenFromArrayDTO extends DataObjectTransfer
{
    public string $name;

    // Deliberately uses the legacy `: DataObjectTransfer` return type and untyped `toArray()` to assert 100% BC!
    public static function fromArray(array $data): DataObjectTransfer
    {
        $data['name'] = 'overridden:' . ($data['name'] ?? '');

        return parent::fromArray($data);
    }

    public function toArray()
    {
        return array_merge(parent::toArray(), ['extra' => true]);
    }

    public static function addRules(?FormRequest $request = null): array
    {
        return [];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}

class LegacySignatureDTO extends DataObjectTransfer
{
    public string $title;

    public static function addRules(?FormRequest $request = null): array
    {
        return ['title' => 'required'];
    }

    public static function updateRules(?FormRequest $request = null): array
    {
        return [];
    }
}
