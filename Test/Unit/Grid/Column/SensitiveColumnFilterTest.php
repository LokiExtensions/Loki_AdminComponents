<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Column;

use Loki\AdminComponents\Grid\Column\Column;
use Loki\AdminComponents\Grid\Column\SensitiveColumnFilter;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SensitiveColumnFilterTest extends TestCase
{
    private const PATTERNS = ['*password*', '*passwd*', '*_hash', '*token*', '*secret*', '*api_key*', '*private_key*'];

    #[DataProvider('getColumnCodes')]
    public function testIsSensitive(string $columnCode, bool $expected): void
    {
        $this->assertSame($expected, (new SensitiveColumnFilter(self::PATTERNS))->isSensitive($columnCode));
    }

    public static function getColumnCodes(): array
    {
        return [
            ['password', true],
            ['password_hash', true],
            ['PASSWORD', true],
            ['rp_token', true],
            ['rp_token_created_at', true],
            ['client_secret', true],
            ['api_key', true],
            ['stripe_private_key', true],
            ['old_passwd', true],
            ['name', false],
            ['email', false],
            ['hashed', false],
            ['url_key', false],
        ];
    }

    public function testWithoutPatternsNothingIsSensitive(): void
    {
        $this->assertFalse((new SensitiveColumnFilter())->isSensitive('password'));
    }

    public function testHiddenColumnsFromBlock(): void
    {
        $block = $this->createPartialMock(Template::class, []);
        $block->setData('hidden_columns', ['email']);

        $filter = new SensitiveColumnFilter(self::PATTERNS);
        $this->assertTrue($filter->isSensitive('email', $block));
        $this->assertSame(['name'], $filter->filterCodes(['name', 'email', 'password'], $block));
    }

    public function testFilterColumnsKeepsExplicitBlockColumnsUnlessHidden(): void
    {
        $block = $this->createPartialMock(Template::class, []);
        $block->setData('columns', ['api_key' => [], 'rp_token' => []]);
        $block->setData('hidden_columns', ['rp_token']);

        $columns = (new SensitiveColumnFilter(self::PATTERNS))->filterColumns([
            new Column(['code' => 'name']),
            new Column(['code' => 'api_key']),
            new Column(['code' => 'rp_token']),
            new Column(['code' => 'password']),
        ], $block);

        $this->assertSame(['name', 'api_key'], array_values(array_map(fn (Column $column) => $column->getCode(), $columns)));
    }
}
