<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\ProviderHandler\Stub;

use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchResultsInterface;
use Magento\Framework\Model\AbstractModel;

class TestRepository
{
    public function __construct(
        private readonly SearchResultsInterface $searchResults
    ) {
    }

    public function getList(SearchCriteria $searchCriteria): SearchResultsInterface
    {
        return $this->searchResults;
    }

    public function save(AbstractModel $model): AbstractModel
    {
        return $model;
    }
}
