<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Loki\AdminComponents\Test\Unit\Traits\ReadValueMap;
use PHPUnit\Framework\TestCase;

final class FormDefinitionValueMapTest extends TestCase
{
    use TestTrait;
    use ReadValueMap;

    public function testScalarMapsPreserveTheirWireRepresentation(): void
    {
        $this->forAll(Generators::int(), Generators::string())
            ->then(function (int $number, string $text): void {
                self::assertSame(
                    ['true' => (string)$number, 'false' => $text],
                    $this->readValueMap(['true' => $number, 'false' => $text])
                );
            });
    }
}
