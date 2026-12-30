<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\UiComponent;

use Loki\AdminComponents\UiComponent\EditorValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EditorValidatorTest extends TestCase
{
    public function testOnlySupportedEnabledRulesAreReturned(): void
    {
        $editor = [
            'editorType' => 'text',
            'validation' => [
                'required-entry' => true,
                'validate-number' => false,
                'validate-email' => true,
                'no-marginal-whitespace' => true,
            ],
        ];

        $this->assertSame(['required-entry' => true], (new EditorValidator())->getRules($editor));
    }

    #[DataProvider('getEditorsWithoutRules')]
    public function testEditorsWithoutValidationHaveNoRules(mixed $editor): void
    {
        $this->assertSame([], (new EditorValidator())->getRules($editor));
    }

    public static function getEditorsWithoutRules(): array
    {
        return [
            [false],
            [[]],
            [['editorType' => 'select']],
            [['validation' => 'required-entry']],
            [['validation' => []]],
        ];
    }

    #[DataProvider('getValues')]
    public function testValues(array $rules, mixed $value, bool $valid): void
    {
        $error = (new EditorValidator())->validate($rules, $value);

        $this->assertSame($valid, $error === null, var_export($value, true));
    }

    public static function getValues(): array
    {
        $required = ['required-entry' => true];
        $number = ['validate-number' => true];

        return [
            'empty string required' => [$required, '', false],
            'null required' => [$required, null, false],
            'whitespace required' => [$required, " \t\n", false],
            'array required' => [$required, ['a'], false],
            'text required' => [$required, 'foo/bar', true],
            'zero required' => [$required, '0', true],
            'integer required' => [$required, 0, true],
            'empty without rules' => [[], '', true],
            'empty number' => [$number, '', true],
            'integer number' => [$number, '12', true],
            'negative decimal number' => [$number, '-12.5', true],
            'leading dot number' => [$number, '.5', true],
            'trailing dot number' => [$number, '5.', true],
            'float number' => [$number, 3.5, true],
            'text number' => [$number, 'abc', false],
            'mixed number' => [$number, '12abc', false],
            'lone dot number' => [$number, '.', false],
            'lone minus number' => [$number, '-', false],
            'both rules empty' => [$required + $number, '', false],
            'both rules valid' => [$required + $number, '7', true],
        ];
    }

    public function testErrorMessageIsReturnedPerRule(): void
    {
        $validator = new EditorValidator();

        $this->assertSame('This is a required field.', $validator->validate(['required-entry' => true], ''));
        $this->assertSame('Please enter a valid number.', $validator->validate(['validate-number' => true], 'x'));
    }

    public function testMessagesCoverAllSupportedRules(): void
    {
        $messages = (new EditorValidator())->getMessages();

        $this->assertSame(['required-entry', 'validate-number'], array_keys($messages));
        $this->assertContainsOnly('string', $messages);
    }
}
