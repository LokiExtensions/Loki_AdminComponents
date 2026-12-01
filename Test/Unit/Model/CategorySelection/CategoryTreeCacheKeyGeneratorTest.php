<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Model\CategorySelection;

use Loki\AdminComponents\Model\CategorySelection\CategoryTreeCacheKeyGenerator;
use Magento\Backend\Model\Auth\Session;
use PHPUnit\Framework\TestCase;

class CategoryTreeCacheKeyGeneratorTest extends TestCase
{
    public function testFilterIsHashed(): void
    {
        $generator = new CategoryTreeCacheKeyGenerator($this->createStub(Session::class));
        $cacheKey = $generator->generate(1, "foo bar/\0{baz}");

        $this->assertSame(
            CategoryTreeCacheKeyGenerator::CACHE_TAG_PREFIX.'_1_'.sha1("foo bar/\0{baz}"),
            $cacheKey
        );
        $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $cacheKey);
        $this->assertNotSame($cacheKey, $generator->generate(1, 'other'));
    }

    public function testEmptyFilterIsOmitted(): void
    {
        $generator = new CategoryTreeCacheKeyGenerator($this->createStub(Session::class));

        $this->assertSame(CategoryTreeCacheKeyGenerator::CACHE_TAG_PREFIX.'_2', $generator->generate(2, null));
        $this->assertSame(CategoryTreeCacheKeyGenerator::CACHE_TAG_PREFIX.'_2', $generator->generate(2, ''));
    }
}
