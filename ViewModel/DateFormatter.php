<?php declare(strict_types=1);

namespace Loki\AdminComponents\ViewModel;

use DateTime;
use IntlDateFormatter;
use Magento\Framework\Locale\ResolverInterface as LocaleResolver;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Throwable;

/**
 * Formats dates of UI component date columns, like the core column Magento_Ui/js/grid/columns/date does
 */
class DateFormatter implements ArgumentInterface
{
    public const DEFAULT_PATTERN = 'MMM d, y h:mm:ss a';

    public function __construct(
        private readonly LocaleResolver $localeResolver,
    ) {
    }

    public function format(string $value, string $pattern = ''): string
    {
        $value = trim($value, " \n\r\t\v\x00");
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }

        try {
            $date = new DateTime($value);
        } catch (Throwable) {
            return $value;
        }

        $formatter = new IntlDateFormatter(
            $this->localeResolver->getLocale(),
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $date->getTimezone(),
            null,
            $pattern !== '' ? $pattern : self::DEFAULT_PATTERN
        );

        $formatted = $formatter->format($date);
        return is_string($formatted) ? $formatted : $value;
    }
}
