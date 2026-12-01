<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Integration\Grid;

use Loki\AdminComponents\Component\Grid\GridContext;
use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Component\Grid\GridViewModel;
use Loki\AdminComponents\Grid\StateManager;
use Loki\AdminComponents\Test\Integration\Stub\SensitiveArrayProvider;
use Loki\AdminComponents\ViewModel\Options\CountryOptions;
use Loki\Components\Component\Component;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class ActiveFiltersTemplateTest extends TestCase
{
    private static int $blockCounter = 0;

    public function testActiveSelectFilterShowsTheFilterLabelAndOptionLabel(): void
    {
        $html = $this->renderActiveFilters(
            ['country_id' => ['label' => 'Country', 'options' => CountryOptions::class]],
            ['country_id' => ['field' => 'country_id', 'value' => 'NL', 'condition_type' => '']]
        );

        $this->assertStringContainsString('<span class="label">Country</span>', $html);
        $this->assertStringContainsString('<span class="preview">Netherlands</span>', $html);
        $this->assertStringNotContainsString('<span class="label">country_id</span>', $html);
        $this->assertStringNotContainsString('<span class="preview">NL</span>', $html);
        $this->assertStringNotContainsString('class="condition-type"', $html);
        $this->assertStringContainsString('data-field="country_id"', $html);
    }

    public function testActiveListFilterShowsTheConditionAndAllOptionLabels(): void
    {
        $html = $this->renderActiveFilters(
            ['country_id' => ['label' => 'Country', 'condition_type' => 'in', 'options' => CountryOptions::class]],
            ['country_id' => ['field' => 'country_id', 'value' => ['NL', 'BE'], 'condition_type' => 'in']]
        );

        $this->assertStringContainsString('<span class="condition-type">is one of</span>', $html);
        $this->assertStringContainsString('<span class="preview">Netherlands, Belgium</span>', $html);
    }

    public function testActiveRangeFilterShowsTheRange(): void
    {
        $html = $this->renderActiveFilters(
            ['id' => ['label' => 'ID', 'condition_type' => 'from_to']],
            ['id' => ['field' => 'id', 'value' => ['from' => '2', 'to' => '5'], 'condition_type' => 'from_to']]
        );

        $this->assertStringContainsString('<span class="label">ID</span>', $html);
        $this->assertStringContainsString('<span class="preview">2 – 5</span>', $html);
        $this->assertStringNotContainsString('class="condition-type"', $html);
    }

    public function testActiveFilterLabelsAreEscaped(): void
    {
        $html = $this->renderActiveFilters(
            ['username' => ['label' => 'User <b>name</b>']],
            ['username' => ['field' => 'username', 'value' => '<script>alert(1)</script>', 'condition_type' => 'like']]
        );

        $this->assertStringNotContainsString('<b>name</b>', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('<span class="condition-type">contains</span>', $html);
    }

    private function renderActiveFilters(array $gridFilters, array $filterStates): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $layout = $objectManager->get(LayoutInterface::class);
        $blockName = 'loki_admin_components_test_filters_grid_'.(++self::$blockCounter);

        $gridBlock = $layout->createBlock(Template::class, $blockName);
        $gridBlock->addData([
            'namespace' => $blockName,
            'provider' => new SensitiveArrayProvider(),
            'grid_filters' => $gridFilters,
        ]);

        $component = $objectManager->create(Component::class, [
            'name' => $blockName,
            'viewModelClass' => GridViewModel::class,
            'repositoryClass' => GridRepository::class,
            'context' => $objectManager->create(GridContext::class),
        ]);

        /** @var GridViewModel $viewModel */
        $viewModel = $component->getViewModel();
        $objectManager->get(StateManager::class)->get($viewModel->getNamespace())->setFilters($filterStates);

        $filtersBlock = $layout->createBlock(Template::class, $blockName.'.filters', [
            'data' => [
                'template' => 'Loki_AdminComponents::grid/filters.phtml',
                'view_model' => $viewModel,
            ],
        ]);

        return (string)preg_replace('/ class="(?:[^"]* )?([^" ]+)"/', ' class="$1"', $filtersBlock->toHtml());
    }
}
