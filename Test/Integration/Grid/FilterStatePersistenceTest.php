<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Grid;

use Loki\AdminComponents\Grid\Filter\Filter;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\StateManager;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Test\Fixture\User;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class FilterStatePersistenceTest extends TestCase
{
    #[DbIsolation(true)]
    #[DataFixture(User::class, as: 'owner')]
    public function testRangeFiltersKeepTheirShapeInTheBackendSession(): void
    {
        $om = Bootstrap::getObjectManager();
        $session = $om->get(Session::class);
        $previousUser = $session->getUser();
        $session->setUser(DataFixtureStorageManager::getStorage()->get('owner'));
        try {
            $this->assertRangeFiltersKeepTheirShape();
        } finally {
            $session->setUser($previousUser);
        }
    }

    private function assertRangeFiltersKeepTheirShape(): void
    {
        $om = Bootstrap::getObjectManager();
        $state = $om->get(StateManager::class)->get('loki_filter_state_persistence_test');
        $this->assertInstanceOf(State::class, $state);

        $state->setFilter('customer_group_id', ['from' => '1', 'to' => '1'], 'from_to');
        $state->setFilter('tax_class_id', '3', 'eq');
        $state->setFilter('customer_count', ['from' => '0', 'to' => '0'], 'from_to');
        $state->setFilter('website_id', ['1', '2'], 'in');
        $state->removeFilter('tax_class_id');

        $this->assertSame(['from' => '1', 'to' => '1'], $state->getFilterState('customer_group_id')->getValue());
        $this->assertSame(['from' => '0', 'to' => '0'], $state->getFilterState('customer_count')->getValue());
        $this->assertSame(['1', '2'], $state->getFilterState('website_id')->getValue());
        $this->assertNull($state->getFilterState('tax_class_id'));
    }

    public function testZeroValuesAndZeroRangesCountAsSet(): void
    {
        $om = Bootstrap::getObjectManager();
        $filter = fn (string $conditionType): Filter => $om->create(Filter::class, [
            'layout' => $om->get(LayoutInterface::class),
            'label' => 'Label',
            'code' => 'code',
            'conditionType' => $conditionType,
        ]);

        $this->assertFalse($filter('from_to')->isEmpty(['from' => '0', 'to' => '0']));
        $this->assertFalse($filter('eq')->isEmpty('0'));
        $this->assertTrue($filter('from_to')->isEmpty(['from' => '', 'to' => '']));
    }
}
