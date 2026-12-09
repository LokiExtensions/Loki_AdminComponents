<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\OptionsNormalizer;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OptionsNormalizerTest extends TestCase
{
    #[DataProvider('getOptions')]
    public function testNormalize(mixed $options, array $expected): void
    {
        $this->assertSame($expected, (new OptionsNormalizer())->normalize($options));
    }

    public static function getOptions(): array
    {
        return [
            'no options' => [null, []],
            'string' => ['foo', []],
            'value label pairs' => [
                [['value' => 1, 'label' => 'Enabled'], ['value' => 0, 'label' => new Phrase('Disabled')]],
                [['value' => '1', 'label' => 'Enabled'], ['value' => '0', 'label' => 'Disabled']],
            ],
            'key value map' => [
                ['a' => 'Apple', 'b' => 'Banana'],
                [['value' => 'a', 'label' => 'Apple'], ['value' => 'b', 'label' => 'Banana']],
            ],
            'option groups' => [
                [['label' => 'Main Website', 'value' => [['value' => 1, 'label' => 'Default Store View']]]],
                [['value' => '1', 'label' => 'Default Store View']],
            ],
            'extra keys for dependent fields' => [
                [['value' => '33', 'label' => 'Michigan', 'country_id' => 'US', 'title' => 'ignored']],
                [['value' => '33', 'label' => 'Michigan', 'country_id' => 'US']],
            ],
            'missing label' => [[['value' => 'x']], [['value' => 'x', 'label' => 'x']]],
            'invalid value' => [[['value' => new \stdClass(), 'label' => 'x'], ['label' => 'y']], []],
        ];
    }

    public function testNormalizeOptionSource(): void
    {
        $optionSource = $this->createStub(OptionSourceInterface::class);
        $optionSource->method('toOptionArray')->willReturn([['value' => 'one_column', 'label' => '1 column']]);

        $normalizer = new OptionsNormalizer();

        $this->assertSame([['value' => 'one_column', 'label' => '1 column']], $normalizer->normalize($optionSource));
        $this->assertSame(['one_column' => '1 column'], $normalizer->toMap($optionSource));
    }
}
