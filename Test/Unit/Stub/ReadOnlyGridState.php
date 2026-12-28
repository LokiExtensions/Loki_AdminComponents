<?php declare(strict_types=1);

namespace Loki\AdminComponents\Test\Unit\Stub;

use Loki\AdminComponents\Grid\BookmarkLoader;
use Loki\AdminComponents\Grid\State;
use Loki\AdminComponents\Grid\State\FilterStateFactory;
use Magento\Backend\Model\Session;

trait ReadOnlyGridState
{
    private function createReadOnlyGridState(BookmarkLoader $bookmarkLoader, array $data = []): State
    {
        $session = $this->createStub(Session::class);
        $session->method('getData')->willReturnCallback(static function (string $key) use (&$data) {
            return $data[$key] ?? null;
        });
        $session->method('__call')->willReturnCallback(static function (string $name, array $arguments) use (&$data) {
            if ($name === 'setData') {
                $data[$arguments[0]] = $arguments[1];
            }
        });

        return new State($session, $this->createStub(FilterStateFactory::class), $bookmarkLoader, 'ns');
    }
}
