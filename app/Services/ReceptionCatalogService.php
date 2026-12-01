<?php

namespace App\Services;

use App\Models\DepartmentForm;

class ReceptionCatalogService
{
    /**
     * Default OPD doctors roster for Reception Section B (editable in Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_DOCTORS = [
        'Dr. Ahmed',
        'Dr. Keysar',
        'Dr. Kaafi',
        'Dr. Muslim',
        'Dr. Abdilqafar',
        'Dr. Huruse',
        'Dr. M. Salih',
        'Dr. Asha',
        'Other Dr.',
    ];

    /**
     * Default Outside walk-in categories for Reception Section A (no Pharmacy walk-in).
     *
     * @var array<int, string>
     */
    public const DEFAULT_OUTSIDE_CATEGORIES = [
        'Lab',
        'X-ray',
        'Circumcision',
        'Ultrasound',
    ];

    /**
     * Default appointment cancellation reasons (editable by Admin in Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_CANCELLATION_REASONS = [
        'Long waiting time',
        'Personal / family issues',
        'Doctor delayed / clinic rescheduled',
        'Financial / service fee concern',
        'Patient went to Emergency or external clinic',
        'No-show without prior notice',
        'Duplicate / mistaken booking',
        'Transportation or distance barrier',
    ];

    /**
     * Default operational bottleneck issues for Reception Section C (editable in Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_BOTTLENECK_ISSUES = [
        'Patients left due to long waiting time',
        'EMR / Hospital system slowdown or outage',
        'Thermal ticket / receipt printer malfunction',
        'Peak-hour reception desk overcrowding',
        'Insurance / waiver approval delay',
        'Cashier billing / POS network delay',
        'Missing or delayed patient MRN file',
        'Physician clinic started late',
        'Power / UPS interruption at front desk',
    ];

    /**
     * Default departments tracked for refunds in Reception Section C (editable in Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_REFUND_DEPARTMENTS = [
        'Lab',
        'Doctor',
        'IPD',
        'X-ray',
        'Ultrasound',
    ];

    /**
     * Default selectable refund reasons (editable by Admin in Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_REFUND_REASONS = [
        'Long waiting time / patient left',
        'Duplicate payment / billing error',
        'Service or test unavailable today',
        'Doctor absent / clinic cancelled',
        'Physician order changed / cancelled',
        'Wrong department or test ticketed',
        'Equipment or machine downtime',
        'Patient financial waiver / discount adjustment',
        'Partial package / procedure not performed',
    ];

    /**
     * Resolve all Reception selectable options from DepartmentForm with defaults fallback.
     *
     * @return array{
     *     doctors: array<int, string>,
     *     outside_categories: array<int, string>,
     *     cancellation_reasons: array<int, string>,
     *     bottleneck_issues: array<int, string>,
     *     refund_departments: array<int, string>,
     *     refund_reasons: array<int, string>
     * }
     */
    public static function getContext(?DepartmentForm $receptionForm): array
    {
        $options = $receptionForm?->dropdown_options ?? [];

        return [
            'doctors' => self::resolveList($options['doctors'] ?? null, self::DEFAULT_DOCTORS),
            'outside_categories' => self::resolveList($options['outside_categories'] ?? null, self::DEFAULT_OUTSIDE_CATEGORIES),
            'cancellation_reasons' => self::resolveList($options['cancellation_reasons'] ?? null, self::DEFAULT_CANCELLATION_REASONS),
            'bottleneck_issues' => self::resolveList($options['bottleneck_issues'] ?? null, self::DEFAULT_BOTTLENECK_ISSUES),
            'refund_departments' => self::resolveList($options['refund_departments'] ?? null, self::DEFAULT_REFUND_DEPARTMENTS),
            'refund_reasons' => self::resolveList($options['refund_reasons'] ?? null, self::DEFAULT_REFUND_REASONS),
        ];
    }

    /**
     * Normalize doctor list with requested Reception doctor replacements if legacy names exist.
     *
     * @param  array<int, string>  $doctors
     * @return array<int, string>
     */
    public static function migrateLegacyDoctorNames(array $doctors): array
    {
        $replacements = [
            'dr. hatem' => 'Dr. Ahmed',
            'dr. safiyo' => 'Dr. Abdilqafar',
            'dr. safyio' => 'Dr. Abdilqafar',
            'dr. jama' => 'Dr. M. Salih',
        ];

        $result = [];
        $seen = [];

        foreach ($doctors as $doc) {
            if (! is_string($doc)) {
                continue;
            }
            $trimmed = trim($doc);
            if ($trimmed === '') {
                continue;
            }
            $lower = mb_strtolower($trimmed);
            $mapped = $replacements[$lower] ?? $trimmed;
            $mappedLower = mb_strtolower($mapped);
            if (! isset($seen[$mappedLower])) {
                $seen[$mappedLower] = true;
                $result[] = $mapped;
            }
        }

        return $result;
    }

    /**
     * Return configured list when non-empty, otherwise fall back to defaults.
     *
     * @param  array<int, mixed>|null  $configured
     * @param  array<int, string>  $defaults
     * @return array<int, string>
     */
    private static function resolveList(?array $configured, array $defaults): array
    {
        if (! empty($configured) && is_array($configured)) {
            return array_values(array_filter(array_map(
                fn ($item): string => is_string($item) ? trim($item) : '',
                $configured
            ), fn (string $val): bool => $val !== ''));
        }

        return $defaults;
    }
}
