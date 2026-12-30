<?php declare(strict_types=1);

namespace Loki\AdminComponents\UiComponent;

/**
 * Applies the validation rules of an inline editor of a UI component listing column (like `required-entry` of the
 * request_path column of url_rewrite_listing), both for the inline editor in the browser and as a server-side guard
 */
class EditorValidator
{
    public const RULE_REQUIRED = 'required-entry';
    public const RULE_NUMBER = 'validate-number';

    /**
     * @param array|false $editor Editor configuration of a column (editorType, validation)
     * @return array<string, true> Enabled validation rules of the editor that this validator can apply
     */
    public function getRules(mixed $editor): array
    {
        if (!is_array($editor) || !is_array($editor['validation'] ?? null)) {
            return [];
        }

        $rules = [];
        foreach ($this->getMessages() as $rule => $message) {
            if (!empty($editor['validation'][$rule])) {
                $rules[$rule] = true;
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string> Translated error messages by supported rule
     */
    public function getMessages(): array
    {
        return [
            self::RULE_REQUIRED => (string)__('This is a required field.'),
            self::RULE_NUMBER => (string)__('Please enter a valid number.'),
        ];
    }

    /**
     * @param array<string, mixed> $rules
     * @return string|null The error message of the first violated rule, or null when the value is valid
     */
    public function validate(array $rules, mixed $value): ?string
    {
        $messages = $this->getMessages();
        $text = is_scalar($value) ? trim((string)$value, " \f\n\r\t\v\x00") : '';

        if (!empty($rules[self::RULE_REQUIRED]) && $text === '') {
            return $messages[self::RULE_REQUIRED];
        }

        if (!empty($rules[self::RULE_NUMBER]) && $text !== '' && !$this->isNumber($text)) {
            return $messages[self::RULE_NUMBER];
        }

        return null;
    }

    private function isNumber(string $text): bool
    {
        return preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $text) === 1;
    }
}
