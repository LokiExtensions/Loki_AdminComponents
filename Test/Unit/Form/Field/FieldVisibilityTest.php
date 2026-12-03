<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Form\Field;

use Loki\AdminComponents\Form\Field\Field;
use Magento\Framework\DataObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FieldVisibilityTest extends TestCase
{
    #[DataProvider('conditions')]
    public function testApplicability(mixed $depends, array $data, bool $expected): void
    {
        $field = new Field(null, ['depends' => $depends]);
        self::assertSame($expected, $field->isApplicable(new DataObject($data)));
    }

    public static function conditions(): array
    {
        $zero = ['propertyName' => 'enabled', 'propertyValue' => '0'];
        return [
            'no dependency' => [null, [], true],
            'invalid dependency type' => ['enabled', [], true],
            'missing expected value' => [['propertyName' => 'enabled'], [], true],
            'empty controller name' => [['propertyName' => '', 'propertyValue' => 1], [], true],
            'invalid expected value' => [['propertyName' => 'enabled', 'propertyValue' => []], [], true],
            'unset is not zero' => [$zero, [], false],
            'false is zero' => [$zero, ['enabled' => false], true],
            'true is not zero' => [$zero, ['enabled' => true], false],
            'array is not scalar' => [$zero, ['enabled' => [0]], false],
            'numeric strings stay distinct' => [$zero, ['enabled' => '00'], false],
            'boolean expectation' => [['propertyName' => 'enabled', 'propertyValue' => true], ['enabled' => 1], true],
        ];
    }
}
