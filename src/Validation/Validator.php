<?php

declare(strict_types=1);

namespace App\Validation;

/**
 * Validation engine with Laravel-like output format.
 */
final class Validator
{
    private array $rules;
    private array $data;
    private array $errors = [];
    private array $messages = [];

    public function __construct(array $data, array $rules, array $messages = [])
    {
        $this->data = $data;
        $this->rules = $rules;
        $this->messages = $messages;
    }

    public static function make(array $data, array $rules, array $messages = []): self
    {
        return new self($data, $rules, $messages);
    }

    public function fails(): bool
    {
        $this->validate();
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    private function validate(): void
    {
        foreach ($this->rules as $field => $rules) {
            $rules = is_string($rules) ? explode('|', $rules) : $rules;
            
            foreach ($rules as $rule) {
                if ($this->validateRule($field, $rule)) {
                    continue;
                }
                
                if (!isset($this->errors[$field])) {
                    $this->errors[$field] = [];
                }
                
                $message = $this->getMessage($field, $rule);
                if (!in_array($message, $this->errors[$field], true)) {
                    $this->errors[$field][] = $message;
                }
            }
        }
    }

    private function validateRule(string $field, string $rule): bool
    {
        $value = $this->data[$field] ?? null;
        $ruleParts = explode(':', $rule);
        $ruleName = $ruleParts[0];
        $ruleValue = $ruleParts[1] ?? null;

        return match ($ruleName) {
            'required' => $this->validateRequired($value),
            'string' => $value === null || is_string($value),
            'integer' => $value === null || filter_var($value, FILTER_VALIDATE_INT) !== false,
            'email' => $value === null || filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'min' => $value === null || $this->validateMin($value, (int)$ruleValue),
            'max' => $value === null || $this->validateMax($value, (int)$ruleValue),
            'in' => $value === null || $this->validateIn($value, explode(',', $ruleValue)),
            'array' => $value === null || is_array($value),
            'file' => $value === null || is_array($value),
            'mimes' => $value === null || $this->validateMimes($value, explode(',', $ruleValue)),
            'max_kb' => $value === null || $this->validateMaxKb($value, (int)$ruleValue),
            'nullable' => true,
            'sometimes' => true,
            default => true,
        };
    }

    private function validateRequired(mixed $value): bool
    {
        if (is_array($value)) {
            return !empty($value);
        }
        return $value !== null && $value !== '';
    }

    private function validateMin(mixed $value, int $min): bool
    {
        if (is_string($value)) {
            return mb_strlen($value) >= $min;
        }
        if (is_numeric($value)) {
            return (float)$value >= $min;
        }
        return false;
    }

    private function validateMax(mixed $value, int $max): bool
    {
        if (is_string($value)) {
            return mb_strlen($value) <= $max;
        }
        if (is_numeric($value)) {
            return (float)$value <= $max;
        }
        return false;
    }

    private function validateIn(mixed $value, array $allowed): bool
    {
        return in_array($value, $allowed, true);
    }

    private function validateMimes(array $file, array $allowed): bool
    {
        if (!isset($file['tmp_name']) || !is_file($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return false;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = ['pdf' => 'application/pdf'];
        $expectedMime = $allowedMimes[$allowed[0] ?? ''] ?? null;

        return $expectedMime !== null && $mimeType === $expectedMime;
    }

    private function validateMaxKb(array $file, int $maxKb): bool
    {
        if (!isset($file['size'])) {
            return false;
        }
        return ($file['size'] / 1024) <= $maxKb;
    }

    private function getMessage(string $field, string $rule): string
    {
        $key = "$field.$rule";
        if (isset($this->messages[$key])) {
            return $this->messages[$key];
        }

        $ruleName = explode(':', $rule)[0];
        return match ($ruleName) {
            'required' => "The $field field is required.",
            'max' => "The $field may not be greater than " . explode(':', $rule)[1] . " characters.",
            'email' => "The $field must be a valid email address.",
            'mimes' => "The $field must be a PDF file.",
            'max_kb' => "The file size must not exceed " . (explode(':', $rule)[1] / 1024) . "MB.",
            default => "The $field field is invalid.",
        };
    }
}
