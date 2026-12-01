<?php declare(strict_types=1);

namespace Loki\AdminComponents\Filter;

use Loki\AdminComponents\Component\Form\FormRepository;
use Loki\AdminComponents\Component\Form\FormViewModel;
use Loki\Components\Component\ComponentInterface;
use Loki\Components\Filter\FilterInterface;
use Loki\Components\Filter\FilterScope;
use Loki\Components\Filter\Security as CoreSecurity;

class Security implements FilterInterface
{
    private const ITEM_PROPERTY = 'item';

    /**
     * @var array<int, string[]>
     */
    private array $htmlFieldCodes = [];

    public function __construct(
        private readonly CoreSecurity $coreSecurity
    ) {
    }

    public function filter(mixed $value, FilterScope $scope): mixed
    {
        if (is_object($value) || is_array($value)) {
            return $value;
        }

        if ($this->allowsHtml($scope)) {
            return str_replace("\0", '', (string)$value);
        }

        return $this->coreSecurity->filter($value, $scope);
    }

    private function allowsHtml(FilterScope $scope): bool
    {
        $component = $scope->getComponent();
        if (false === $component instanceof ComponentInterface) {
            return false;
        }

        if (false === $component->getRepository() instanceof FormRepository) {
            return false;
        }

        $property = $scope->getProperty();
        if (false === is_string($property) || $property === '') {
            return false;
        }

        if (false === method_exists($scope, 'getPath') || $scope->getPath() !== [self::ITEM_PROPERTY, $property]) {
            return false;
        }

        return in_array($property, $this->getHtmlFieldCodes($component), true);
    }

    /**
     * @return string[]
     */
    private function getHtmlFieldCodes(ComponentInterface $component): array
    {
        $componentId = spl_object_id($component);
        if (isset($this->htmlFieldCodes[$componentId])) {
            return $this->htmlFieldCodes[$componentId];
        }

        $htmlFieldCodes = [];
        $viewModel = $component->getViewModel();
        if ($viewModel instanceof FormViewModel) {
            foreach ($viewModel->getFields() as $field) {
                if ($field->allowHtml()) {
                    $htmlFieldCodes[] = $field->getCode();
                }
            }
        }

        $this->htmlFieldCodes[$componentId] = $htmlFieldCodes;

        return $htmlFieldCodes;
    }
}
