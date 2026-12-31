<?php

declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\UiComponent\EditorValidator;
use PHPUnit\Framework\TestCase;

final class EditorValidatorTest extends TestCase
{
    use TestTrait;

    public function testBlankValuesNeverPassRequiredEntry(): void
    {
        $this->forAll(Generators::seq(Generators::elements(' ', "\t", "\n", "\r")))->then(
            function (array $whitespace): void {
                $error = (new EditorValidator())->validate(['required-entry' => true], implode('', $whitespace));
                self::assertNotNull($error);
            }
        );
    }

    public function testValuesWithAVisibleCharacterPassRequiredEntry(): void
    {
        $this->forAll(Generators::string(), Generators::elements('a', '0', '/', '-'))->then(
            function (string $text, string $visible): void {
                self::assertNull((new EditorValidator())->validate(['required-entry' => true], $text . $visible));
            }
        );
    }

    public function testRulesAreIgnoredWhenNotEnabled(): void
    {
        $this->forAll(Generators::string())->then(function (string $text): void {
            self::assertNull((new EditorValidator())->validate([], $text));
        });
    }

    public function testNumbersAlwaysPassValidateNumber(): void
    {
        $this->forAll(Generators::int(), Generators::nat())->then(function (int $whole, int $fraction): void {
            self::assertNull((new EditorValidator())->validate(['validate-number' => true], $whole . '.' . $fraction));
        });
    }
}
