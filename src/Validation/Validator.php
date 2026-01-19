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
        // First, validate non-nested fields
        foreach ($this->rules as $field => $rules) {
            if (str_contains($field, '.*')) {
                // Handle array wildcard validation later
                continue;
            }
            
            $rules = is_string($rules) ? explode('|', $rules) : $rules;
            $value = $this->data[$field] ?? null;
            $isNullable = $this->hasRule($rules, 'nullable');
            
            // Skip validation if nullable and value is null, empty string, or empty array
            if ($isNullable && ($value === null || $value === '' || (is_array($value) && empty($value)))) {
                continue;
            }
            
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
        
        // Then, validate array elements with wildcard rules (tags.*)
        foreach ($this->rules as $field => $rules) {
            if (!str_contains($field, '.*')) {
                continue;
            }
            
            // Extract parent field name (e.g., 'tags' from 'tags.*')
            $parentField = substr($field, 0, strpos($field, '.'));
            $parentValue = $this->data[$parentField] ?? null;
            
            // Skip if parent is nullable and not present/empty
            if ($this->isParentNullable($field)) {
                continue;
            }
            
            // Only validate if parent is an array with items
            if (!is_array($parentValue) || empty($parentValue)) {
                continue;
            }
            
            // Validate each array element
            $wildcardRules = is_string($rules) ? explode('|', $rules) : $rules;
            foreach ($parentValue as $index => $item) {
                $itemField = $parentField . '.' . $index;
                
                foreach ($wildcardRules as $rule) {
                    if ($this->validateRule($itemField, $rule, $item)) {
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
    }

    private function hasRule(array $rules, string $ruleName): bool
    {
        foreach ($rules as $rule) {
            $rule = is_string($rule) ? $rule : '';
            if (str_starts_with($rule, $ruleName . ':') || $rule === $ruleName) {
                return true;
            }
        }
        return false;
    }

    private function isParentNullable(string $field): bool
    {
        if (!str_contains($field, '.')) {
            return false;
        }
        
        $parts = explode('.', $field);
        $parentField = $parts[0];
        
        if (!isset($this->rules[$parentField])) {
            return false;
        }
        
        $parentRules = $this->rules[$parentField];
        $parentRules = is_string($parentRules) ? explode('|', $parentRules) : $parentRules;
        
        // Check if parent is nullable
        if (!$this->hasRule($parentRules, 'nullable')) {
            return false;
        }
        
        // Check if parent value is actually null/not present or empty array
        $parentValue = $this->data[$parentField] ?? null;
        return $parentValue === null || $parentValue === '' || (is_array($parentValue) && empty($parentValue));
    }

    private function validateRule(string $field, string $rule, mixed $value = null): bool
    {
        if ($value === null) {
            $value = $this->data[$field] ?? null;
        }
        
        $ruleParts = explode(':', $rule);
        $ruleName = $ruleParts[0];
        $ruleValue = $ruleParts[1] ?? null;
        
        // Skip validation if field is not required and value is null/empty (except for 'required' rule itself)
        if ($value === null && $ruleName !== 'required') {
            return true;
        }

        return match ($ruleName) {
            'required' => $this->validateRequired($value),
            'string' => is_string($value),
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'min' => $this->validateMin($value, (int)$ruleValue),
            'max' => $this->validateMax($value, (int)$ruleValue),
            'in' => $this->validateIn($value, explode(',', $ruleValue)),
            'array' => is_array($value),
            'file' => is_array($value),
            'mimes' => is_array($value) && $this->validateMimes($value, explode(',', $ruleValue)),
            'max_kb' => is_array($value) && $this->validateMaxKb($value, (int)$ruleValue),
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
        // Convert to string for comparison if both are numeric (handles "1" vs 1)
        if (is_numeric($value)) {
            $value = (string)$value;
        }
        // Convert allowed values to strings for consistent comparison
        $allowedStrings = array_map('strval', $allowed);
        return in_array((string)$value, $allowedStrings, true);
    }

    private function validateMimes(array $file, array $allowed): bool
    {
        if (!isset($file['tmp_name']) || !is_file($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return false;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        // finfo_close() is deprecated in PHP 8.5+ - objects are freed automatically
        if (function_exists('finfo_close') && PHP_VERSION_ID < 80500) {
            finfo_close($finfo);
        }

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
