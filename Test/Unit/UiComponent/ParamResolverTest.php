<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\ParamResolver;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class ParamResolverTest extends TestCase
{
    public function testRequestRowAndLiteralValuesAreResolved(): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(fn ($name) => ['id' => '5', 'array' => ['x']][$name] ?? null);

        $params = (new ParamResolver($request))->resolve([
            'parent_id' => 'request:id',
            'entity_id' => 'row:entity_id',
            'type' => 'literal',
            'number' => 3,
            'missing' => 'request:missing',
            'not_scalar' => 'request:array',
            'missing_row' => 'row:missing',
        ], new DataObject(['entity_id' => 12]));

        $this->assertSame(['parent_id' => '5', 'entity_id' => '12', 'type' => 'literal', 'number' => 3], $params);
    }

    public function testRowValuesWithoutARowAreSkipped(): void
    {
        $this->assertSame([], (new ParamResolver($this->createStub(RequestInterface::class)))->resolve(['id' => 'row:id']));
    }
}
