<?php

namespace Sphp\Core;

class Validator
{
    /**
     * Validate data against pipe-delimited rules:
     *   required, string, numeric, email, min:N, max:N, confirmed, in:a,b, unique:table,column[,exceptId]
     *
     * @return array{valid: bool, errors: array<string, list<string>>, first: ?string, data: array<string, mixed>}
     */
    public static function make(array $data, array $rules, ?Database $db = null): array
    {
        $errors = [];
        $validated = [];

        foreach ($rules as $field => $ruleDef) {
            $ruleList = is_array($ruleDef) ? $ruleDef : array_filter(explode('|', (string) $ruleDef));
            $value = $data[$field] ?? null;
            $isEmpty = $value === null || (is_string($value) && trim($value) === '') || (is_array($value) && empty($value));

            foreach ($ruleList as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

                if ($name === 'required') {
                    if ($isEmpty) {
                        $errors[$field][] = "The {$field} field is required.";
                        break;
                    }
                    continue;
                }

                if ($isEmpty) {
                    continue;
                }

                switch ($name) {
                    case 'string':
                        if (!is_string($value)) {
                            $errors[$field][] = "The {$field} field must be a string.";
                        }
                        break;

                    case 'numeric':
                        if (!is_numeric($value)) {
                            $errors[$field][] = "The {$field} field must be a number.";
                        }
                        break;

                    case 'email':
                        if (!is_string($value) || filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                            $errors[$field][] = "The {$field} field must be a valid email address.";
                        }
                        break;

                    case 'min':
                        $min = (int) $param;
                        if (is_string($value) && mb_strlen($value) < $min) {
                            $errors[$field][] = "The {$field} field must be at least {$min} characters.";
                        } elseif (is_numeric($value) && !is_string($value) && $value < $min) {
                            $errors[$field][] = "The {$field} field must be at least {$min}.";
                        }
                        break;

                    case 'max':
                        $max = (int) $param;
                        if (is_string($value) && mb_strlen($value) > $max) {
                            $errors[$field][] = "The {$field} field must not exceed {$max} characters.";
                        } elseif (is_numeric($value) && !is_string($value) && $value > $max) {
                            $errors[$field][] = "The {$field} field must not exceed {$max}.";
                        }
                        break;

                    case 'confirmed':
                        $confirmVal = $data["{$field}_confirmation"] ?? $data["confirm_{$field}"] ?? null;
                        if ($value !== $confirmVal) {
                            $errors[$field][] = "The {$field} confirmation does not match.";
                        }
                        break;

                    case 'in':
                        $allowed = explode(',', (string) $param);
                        if (!in_array((string) $value, $allowed, true)) {
                            $errors[$field][] = "The selected {$field} is invalid.";
                        }
                        break;

                    case 'unique':
                        $parts = explode(',', (string) $param);
                        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $parts[0] ?? '');
                        $col = preg_replace('/[^a-zA-Z0-9_]/', '', $parts[1] ?? $field);
                        $exceptId = $parts[2] ?? null;

                        if ($table !== '' && $col !== '') {
                            $conn = ($db ?? (function_exists('app') && app()->has('db') ? app('db') : new Database()))->connection;
                            if ($exceptId !== null && $exceptId !== '') {
                                $stmt = $conn->prepare("SELECT COUNT(*) FROM {$table} WHERE {$col} = ? AND id != ?");
                                $stmt->execute([$value, $exceptId]);
                            } else {
                                $stmt = $conn->prepare("SELECT COUNT(*) FROM {$table} WHERE {$col} = ?");
                                $stmt->execute([$value]);
                            }
                            if ((int) $stmt->fetchColumn() > 0) {
                                $errors[$field][] = "The {$field} has already been taken.";
                            }
                        }
                        break;
                }
            }

            if (!isset($errors[$field])) {
                $validated[$field] = $value;
            }
        }

        $first = null;
        foreach ($errors as $list) {
            if (!empty($list)) {
                $first = $list[0];
                break;
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'first' => $first,
            'data' => $validated,
        ];
    }
}
