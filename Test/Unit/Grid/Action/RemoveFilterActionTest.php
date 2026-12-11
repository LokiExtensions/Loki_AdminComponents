<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Grid\Action;

use Loki\AdminComponents\Component\Grid\GridRepository;
use Loki\AdminComponents\Grid\Action\RemoveFilterAction;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\StateManager;
use PHPUnit\Framework\TestCase;

class RemoveFilterActionTest extends TestCase
{
    public function testFilterIsRemovedFromTheStateAndTheBookmark(): void
    {
        $state = $this->createMock(State::class);
        $state->expects($this->once())->method('removeFilter')->with('country_id');
        $state->expects($this->never())->method('setFilters');

        $this->execute($state, ['removeFilter' => 'country_id']);
    }

    public function testMissingOrInvalidValuesAreIgnored(): void
    {
        $state = $this->createMock(State::class);
        $state->expects($this->never())->method('removeFilter');

        $this->execute($state, []);
        $this->execute($state, ['removeFilter' => ['country_id']]);
    }

    private function execute(State $state, array $value): void
    {
        $repository = $this->createMock(GridRepository::class);
        $repository->method('getNamespace')->willReturn('ns');

        $stateManager = $this->createMock(StateManager::class);
        $stateManager->method('get')->willReturn($state);

        (new RemoveFilterAction($stateManager))->execute($repository, $value);
    }
}
