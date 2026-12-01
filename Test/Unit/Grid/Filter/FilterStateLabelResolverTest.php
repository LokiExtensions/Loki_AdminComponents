<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Filter;

use Loki\AdminComponents\Form\Field\FieldFactory;
use Loki\AdminComponents\Grid\Filter\Filter;
use Loki\AdminComponents\Grid\Filter\FilterInterface;
use Loki\AdminComponents\Grid\Filter\FilterStateLabelResolver;
use Loki\AdminComponents\Grid\State\FilterState;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FilterStateLabelResolverTest extends TestCase
{
    public function testGetLabelReturnsTheFilterLabel(): void
    {
        $filter = $this->getFilter('Store View', 'store_id');

        $this->assertSame('Store View', $this->getResolver()->getLabel(new FilterState('store_id', '1', ''), $filter));
    }

    public function testGetLabelFallsBackToTheFieldCode(): void
    {
        $resolver = $this->getResolver();

        $this->assertSame('store_id', $resolver->getLabel(new FilterState('store_id', '1', '')));
        $this->assertSame('store_id', $resolver->getLabel(new FilterState('store_id', '1', ''), $this->getFilter('', 'store_id')));
    }

    public function testGetValueLabelMapsFlatOptions(): void
    {
        $filter = $this->getFilter('Country', 'country_id', '', ['options' => $this->getOptionSource([
            ['value' => '', 'label' => 'All countries'],
            ['value' => 'NL', 'label' => new Phrase('Netherlands')],
            ['value' => 'BE', 'label' => 'Belgium'],
        ])]);

        $this->assertSame('Netherlands', $this->getResolver()->getValueLabel(new FilterState('country_id', 'NL', ''), $filter));
    }

    public function testGetValueLabelMapsNestedOptionGroups(): void
    {
        $filter = $this->getFilter('Store View', 'store_id', '', ['options' => $this->getOptionSource([
            ['value' => '', 'label' => 'All Store Views'],
            ['label' => 'Main Website [base]', 'value' => [
                ['label' => 'Main Store', 'value' => [
                    ['label' => 'Default Store View [default]', 'value' => '1'],
                    ['label' => 'Dutch [nl]', 'value' => '2'],
                ]],
            ]],
        ])]);

        $this->assertSame('Dutch [nl]', $this->getResolver()->getValueLabel(new FilterState('store_id', '2', ''), $filter));
    }

    public function testGetValueLabelResolvesAnOptionSourceClassName(): void
    {
        $optionSource = $this->getOptionSource([['value' => '1', 'label' => 'Yes'], ['value' => '0', 'label' => 'No']]);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())->method('get')->with('Vendor\\Options')->willReturn($optionSource);

        $filter = $this->getFilter('Active', 'is_active', '', ['options' => 'Vendor\\Options']);
        $resolver = new FilterStateLabelResolver($objectManager);

        $this->assertSame('No', $resolver->getValueLabel(new FilterState('is_active', '0', ''), $filter));
    }

    public function testGetValueLabelIgnoresAClassNameThatIsNoOptionSource(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn(new \stdClass());

        $filter = $this->getFilter('Active', 'is_active', '', ['options' => 'stdClass']);
        $resolver = new FilterStateLabelResolver($objectManager);

        $this->assertSame('0', $resolver->getValueLabel(new FilterState('is_active', '0', ''), $filter));
    }

    public function testGetValueLabelMapsListValues(): void
    {
        $filter = $this->getFilter('Country', 'country_id', 'in', ['options' => [
            ['value' => 'NL', 'label' => 'Netherlands'],
            ['value' => 'BE', 'label' => 'Belgium'],
        ]]);

        $this->assertSame(
            'Netherlands, Belgium, XX',
            $this->getResolver()->getValueLabel(new FilterState('country_id', ['NL', 'BE', 'XX'], 'in'), $filter)
        );
    }

    public function testGetValueLabelMapsSerializedListValues(): void
    {
        $filter = $this->getFilter('Country', 'country_id', 'nin', ['options' => [
            ['value' => 'NL', 'label' => 'Netherlands'],
            ['value' => 'BE', 'label' => 'Belgium'],
        ]]);

        $this->assertSame(
            'Netherlands, Belgium',
            $this->getResolver()->getValueLabel(new FilterState('country_id', 'NL,BE', 'nin'), $filter)
        );
    }

    public function testGetValueLabelFallsBackToTheRawValueForUnknownOptions(): void
    {
        $filter = $this->getFilter('Country', 'country_id', '', ['options' => [['value' => 'NL', 'label' => 'Netherlands']]]);

        $this->assertSame('XX', $this->getResolver()->getValueLabel(new FilterState('country_id', 'XX', ''), $filter));
    }

    public function testGetValueLabelReturnsTheRawValueWithoutOptions(): void
    {
        $resolver = $this->getResolver();

        $this->assertSame('foo', $resolver->getValueLabel(new FilterState('name', 'foo', 'like'), $this->getFilter('Name', 'name')));
        $this->assertSame('foo', $resolver->getValueLabel(new FilterState('name', 'foo', 'like')));
    }

    public function testGetValueLabelReturnsTheRawValueForOtherFilterImplementations(): void
    {
        $filter = $this->createStub(FilterInterface::class);

        $this->assertSame('1,2', $this->getResolver()->getValueLabel(new FilterState('ids', ['1', '2'], 'in'), $filter));
    }

    #[DataProvider('rangeValues')]
    public function testGetValueLabelFormatsRanges(string|array|null $value, string $expected): void
    {
        $filterState = new FilterState('created_at', $value, 'from_to');

        $this->assertSame($expected, $this->getResolver()->getValueLabel($filterState, $this->getFilter('Created', 'created_at', 'from_to')));
    }

    public static function rangeValues(): array
    {
        return [
            'from and to' => [['from' => '2026-01-01', 'to' => '2026-12-31'], '2026-01-01 – 2026-12-31'],
            'from only' => [['from' => '5', 'to' => ''], '≥ 5'],
            'to only' => [['from' => '', 'to' => '10'], '≤ 10'],
            'zero' => [['from' => '0', 'to' => null], '≥ 0'],
            'empty' => [['from' => '', 'to' => ''], ''],
            'non-scalar' => [['from' => ['x'], 'to' => '3'], '≤ 3'],
            'serialized from and to' => ['1,9', '1 – 9'],
            'serialized from only' => ['1,', '≥ 1'],
            'serialized to only' => [',9', '≤ 9'],
            'null' => [null, ''],
        ];
    }

    #[DataProvider('conditionTypes')]
    public function testGetConditionLabel(string $conditionType, string $expected): void
    {
        $this->assertSame($expected, $this->getResolver()->getConditionLabel(new FilterState('code', 'value', $conditionType)));
    }

    public static function conditionTypes(): array
    {
        return [
            'none' => ['', ''],
            'eq' => ['eq', ''],
            'from_to' => ['from_to', ''],
            'like' => ['like', 'contains'],
            'neq' => ['neq', 'is not'],
            'in' => ['in', 'is one of'],
            'nin' => ['nin', 'is not one of'],
            'unknown' => ['gteq', 'gteq'],
        ];
    }

    private function getResolver(): FilterStateLabelResolver
    {
        return new FilterStateLabelResolver($this->createStub(ObjectManagerInterface::class));
    }

    private function getFilter(string $label, string $code, string $conditionType = '', array $data = []): Filter
    {
        return new Filter(
            $this->createStub(LayoutInterface::class),
            $this->createStub(FieldFactory::class),
            $label,
            $code,
            $conditionType,
            $data,
        );
    }

    private function getOptionSource(array $options): OptionSourceInterface
    {
        $optionSource = $this->createStub(OptionSourceInterface::class);
        $optionSource->method('toOptionArray')->willReturn($options);

        return $optionSource;
    }
}
