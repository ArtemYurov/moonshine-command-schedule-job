<?php

namespace ArtemYurov\CommandScheduleJob\Support;

use Illuminate\Console\Scheduling\ManagesFrequencies;

class FrequencyHelper
{
    /** Public ManagesFrequencies methods that are modifiers or aliases, not a schedule on their own */
    private const NOT_FREQUENCIES = ['cron', 'between', 'unlessBetween', 'at', 'days', 'timezone'];

    public static function getFrequencyInfo(?string $frequency = null): array|null
    {
        static $allFrequencies = null;

        if ($allFrequencies === null) {
            $options = [];
            $reflection = new \ReflectionClass(ManagesFrequencies::class);

            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                $methodName = $method->getName();

                if ($method->isStatic() || $method->isConstructor() || $method->isDestructor()) {
                    continue;
                }

                if (!in_array($methodName, self::NOT_FREQUENCIES)) {
                    $paramCount = $method->isVariadic() ? PHP_INT_MAX : $method->getNumberOfParameters();
                    $requiredParamCount = $method->getNumberOfRequiredParameters();
                    $params = [];

                    foreach ($method->getParameters() as $parameter) {
                        $paramInfo = ($parameter->isVariadic() ? '...$' : '$') . $parameter->getName();
                        if ($parameter->isDefaultValueAvailable()) {
                            $defaultValue = $parameter->getDefaultValue();
                            if (is_string($defaultValue)) {
                                if (preg_match('/^\d{1,2}:\d{1,2}$/', $defaultValue)) {
                                    [$h, $m] = explode(':', $defaultValue);
                                    $defaultValue = sprintf('%02d:%02d', $h, $m);
                                }
                                $paramInfo .= ' = ' . $defaultValue;
                            } elseif (is_null($defaultValue)) {
                                $paramInfo .= ' = null';
                            } else {
                                $paramInfo .= ' = ' . var_export($defaultValue, true);
                            }
                        }
                        $params[] = $paramInfo;
                    }

                    $options[$methodName] = [
                        'count' => $paramCount,
                        'required_count' => $requiredParamCount,
                        'params' => $params,
                        'signature' => $methodName . '(' . implode(', ', $params) . ')'
                    ];
                }
            }

            $allFrequencies = $options;
        }

        return $frequency === null ? $allFrequencies : ($allFrequencies[$frequency] ?? null);
    }

    public static function validateFrequencyArgs(string $frequency, array $args): ?string
    {
        $frequencyInfo = self::getFrequencyInfo($frequency);
        if (!$frequencyInfo) {
            return __('command-schedule-job::messages.validation.unknown_frequency', ['frequency' => $frequency]);
        }

        $minRequired = $frequencyInfo['required_count'] ?? 0;
        $maxAllowed = $frequencyInfo['count'] ?? 0;
        $actualCount = count($args);

        return ($actualCount < $minRequired || $actualCount > $maxAllowed)
            ? __('command-schedule-job::messages.validation.invalid_args_count', [
                'expected' => $minRequired === $maxAllowed ? $minRequired : "{$minRequired}-{$maxAllowed}",
                'actual' => $actualCount,
            ])
            : null;
    }

    public static function getDescription(string $frequency): ?string
    {
        $key = "command-schedule-job::messages.frequency.{$frequency}";
        $translated = __($key);

        return $translated !== $key ? $translated : null;
    }

    /**
     * Select options for every frequency; one without a translation is labeled by its method name.
     *
     * @return array<string, string>
     */
    public static function getOptions(): array
    {
        $options = [];

        foreach (self::getFrequencyInfo() as $frequency => $info) {
            $label = "[{$frequency}]";

            if ($description = self::getDescription($frequency)) {
                $label .= " {$description}";
            }

            if ($info['params']) {
                $label .= ' (' . implode(', ', $info['params']) . ')';
            }

            $options[$frequency] = $label;
        }

        return $options;
    }
}
