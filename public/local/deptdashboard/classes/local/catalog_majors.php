<?php
// This file is part of Moodle - https://moodle.org/

namespace local_deptdashboard\local;

/** Majors verified against exact myTLU administrative class codes. */
final class catalog_majors {
    /** Extract codes only from a trailing parenthesis consisting entirely of class codes. */
    public static function class_codes(string $fullname): array {
        if (!preg_match('/\(([^()]*)\)\s*$/u', $fullname, $matches)) {
            return [];
        }
        $codes = preg_split('/\s*[+,;]\s*/u', \core_text::strtoupper(trim($matches[1])));
        foreach ($codes as $code) {
            if (!preg_match('/\A\d{2}[A-ZĐ][A-ZĐ0-9]*(?:[.-][A-ZĐ0-9]+)*\z/u', $code)) {
                return [];
            }
        }
        return array_values(array_unique($codes));
    }

    /** Load the imported class-code index. Only codes and major labels are stored. */
    public static function index(): array {
        $data = get_config('local_deptdashboard', 'mytlu_catalog_majors');
        return $data ? (array) json_decode($data, true) : [];
    }

    /** Return unique majors only when every listed class code has been verified. */
    public static function for_course(string $fullname, array $index): array {
        $majors = [];
        foreach (self::class_codes($fullname) as $code) {
            if (empty($index[$code])) {
                return [];
            }
            foreach ($index[$code] as $label) {
                $majors[$label] = $label;
            }
        }
        natcasesort($majors);
        return array_values($majors);
    }
}
