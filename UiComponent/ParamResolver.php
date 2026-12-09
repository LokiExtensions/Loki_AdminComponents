<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;

/**
 * Resolves parameter definitions of block arguments: "request:<name>" is a parameter of the current request,
 * "row:<field>" is a field of a grid row and other values are used as they are
 */
class ParamResolver
{
    public function __construct(
        private readonly RequestInterface $request,
    ) {
    }

    /**
     * @param array<string, mixed> $definitions
     * @return array<string, mixed>
     */
    public function resolve(array $definitions, ?DataObject $row = null): array
    {
        $params = [];
        foreach ($definitions as $name => $definition) {
            $value = $this->resolveValue($definition, $row);
            if ($value === null || $value === '') {
                continue;
            }

            $params[(string)$name] = $value;
        }

        return $params;
    }

    private function resolveValue(mixed $definition, ?DataObject $row): mixed
    {
        if (false === is_string($definition)) {
            return $definition;
        }

        if (str_starts_with($definition, 'request:')) {
            $value = $this->request->getParam(substr($definition, 8));
            return is_scalar($value) ? (string)$value : null;
        }

        if (str_starts_with($definition, 'row:')) {
            $value = $row?->getData(substr($definition, 4));
            return is_scalar($value) ? (string)$value : null;
        }

        return $definition;
    }
}
