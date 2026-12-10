<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Fixture;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\PageFactory;
use Magento\Framework\DataObject;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;

/**
 * CMS page fixture that works with Magento 2.4.8 (core CmsPage) and 2.4.9+ (core Page) alike
 */
class CmsPage implements RevertibleDataFixtureInterface
{
    private const DEFAULT_DATA = [
        PageInterface::IDENTIFIER => 'page%uniqid%',
        PageInterface::TITLE => 'Page%uniqid%',
        PageInterface::CONTENT => 'PageContent%uniqid%',
        PageInterface::PAGE_LAYOUT => '1column',
        PageInterface::IS_ACTIVE => 1,
        'stores' => [0],
    ];

    public function __construct(
        private readonly PageFactory $pageFactory,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly ProcessorInterface $dataProcessor
    ) {
    }

    public function apply(array $data = []): ?DataObject
    {
        if (array_key_exists('active', $data)) {
            $data[PageInterface::IS_ACTIVE] = (int)(bool)$data['active'];
            unset($data['active']);
        }

        $data = $this->dataProcessor->process($this, array_merge(self::DEFAULT_DATA, $data));
        $page = $this->pageFactory->create();
        $page->addData($data);
        $this->pageRepository->save($page);

        return $page;
    }

    public function revert(DataObject $data): void
    {
        $this->pageRepository->deleteById((int)$data->getId());
    }
}
