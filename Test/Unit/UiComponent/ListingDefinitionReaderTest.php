<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\ListingDefinitionReader;
use Loki\AdminComponents\UiComponent\OptionsNormalizer;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class ListingDefinitionReaderTest extends TestCase
{
    private const CUSTOM = 'Example_Module::grid/cell/custom.phtml';

    public function testAColumnComponentEndingWithAConfiguredSuffixGetsItsCellTemplate(): void
    {
        $column = $this->readColumn(['component' => 'Example_Module/js/grid/cell/custom'], [
            'grid/cell/custom' => self::CUSTOM,
        ]);

        self::assertSame(self::CUSTOM, $column['cell_template']);
    }

    public function testAConfiguredCellTemplateWinsOverTheBuiltInDetection(): void
    {
        $column = $this->readColumn(['component' => 'Magento_Ui/js/grid/columns/select', 'dataType' => 'select'], [
            'columns/select' => self::CUSTOM,
        ]);

        self::assertSame(self::CUSTOM, $column['cell_template']);
    }

    public function testColumnsWithoutAMatchingSuffixKeepTheBuiltInTemplate(): void
    {
        $column = $this->readColumn(['component' => 'Magento_Ui/js/grid/columns/select', 'dataType' => 'select'], [
            'grid/cell/custom' => self::CUSTOM,
        ]);

        self::assertSame(ListingDefinitionReader::CELL_TEMPLATE_SELECT, $column['cell_template']);
    }

    public function testAColumnWithoutAComponentNeverMatchesAnEmptySuffix(): void
    {
        $column = $this->readColumn([], ['' => self::CUSTOM]);

        self::assertSame('', $column['cell_template']);
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $cellTemplates
     */
    private function readColumn(array $config, array $cellTemplates): array
    {
        $column = $this->createStub(UiComponentInterface::class);
        $column->method('getName')->willReturn('example');
        $column->method('getData')->willReturnCallback(
            static fn (?string $key = null) => $key === 'config' ? $config : null
        );
        $optionsNormalizer = $this->createStub(OptionsNormalizer::class);
        $optionsNormalizer->method('normalize')->willReturn([]);

        $reader = new ListingDefinitionReader(
            $this->createStub(ObjectManagerInterface::class),
            $optionsNormalizer,
            $this->createStub(AuthorizationInterface::class),
            $cellTemplates
        );

        return (new ReflectionMethod($reader, 'readColumn'))->invoke($reader, $column, 0);
    }
}
