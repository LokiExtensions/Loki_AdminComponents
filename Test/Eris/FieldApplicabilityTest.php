<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\Form\Field\Field;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

final class FieldApplicabilityTest extends TestCase
{
    use TestTrait;

    /**
     * @return void
     */
    public function testApplicabilityUsesTheNamedPropertyAndExactScalarText(): void
    {
        $this->forAll(Generators::nat(), Generators::nat())
            ->then(function (int $number, int $suffix): void {
                $name = 'property_' . $suffix;
                $text = (string) $number;
                $padded = '0' . $text;
                $field = new Field(data: [
                    'depends' => ['propertyName' => $name, 'propertyValue' => $text],
                ]);

                self::assertTrue($field->isApplicable(new DataObject([$name => $number, 'other' => $padded])));
                self::assertFalse($field->isApplicable(new DataObject([$name => $padded, 'other' => $number])));
                self::assertFalse($field->isApplicable(new DataObject(['other' => $number])));
                self::assertFalse($field->isApplicable(new DataObject([$name => [$number]])));
            });
    }

    /**
     * @return void
     */
    public function testBooleanAndItsDigitAreInterchangeableOnEitherSide(): void
    {
        $this->forAll(Generators::nat())->then(function (int $suffix): void {
            $name = 'property_' . $suffix;

            foreach ([['0', false], ['1', true]] as [$digit, $boolean]) {
                $boolCondition = new Field(data: [
                    'depends' => ['propertyName' => $name, 'propertyValue' => $boolean],
                ]);
                $digitCondition = new Field(data: [
                    'depends' => ['propertyName' => $name, 'propertyValue' => $digit],
                ]);

                self::assertTrue($boolCondition->isApplicable(new DataObject([$name => $digit])));
                self::assertTrue($digitCondition->isApplicable(new DataObject([$name => $boolean])));
                self::assertFalse($digitCondition->isApplicable(new DataObject([$name => !$boolean])));
                self::assertFalse($boolCondition->isApplicable(new DataObject([$name => ''])));
            }
        });
    }
}
