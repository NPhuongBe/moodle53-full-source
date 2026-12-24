<?php
namespace local_mytlu;
defined('MOODLE_INTERNAL') || die();

/** Pure preview arithmetic. Does not execute expressions or update any grade. */
final class formula_calculator {
    public static function weight(string $value): int {
        $value = str_replace(',', '.', trim($value));
        if (!preg_match('/\A(\d{1,3})(?:\.(\d{1,2}))?\z/D', $value, $m)) {
            throw new \InvalidArgumentException('Trọng số phải là số phần trăm, tối đa hai chữ số thập phân.');
        }
        $units = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
        if ($units < 1 || $units > 10000) {
            throw new \InvalidArgumentException('Mỗi trọng số phải lớn hơn 0 và không vượt quá 100%.');
        }
        return $units;
    }

    public static function validate(array $definition): void {
        if (!in_array($definition['maxscore'] ?? null, [10, 100], true) ||
                !is_int($definition['decimals'] ?? null) || $definition['decimals'] < 0 || $definition['decimals'] > 4 ||
                !in_array($definition['missing'] ?? '', ['block', 'zero', 'omit'], true) ||
                !is_array($definition['components'] ?? null) || count($definition['components']) < 1 || count($definition['components']) > 20) {
            throw new \InvalidArgumentException('Cấu hình công thức chưa hợp lệ.');
        }
        $total = 0; $seen = [];
        foreach ($definition['components'] as $part) {
            if (!is_int($part['itemid'] ?? null) || $part['itemid'] < 1 || isset($seen[$part['itemid']]) ||
                    !is_int($part['weight'] ?? null) || $part['weight'] < 1 || $part['weight'] > 10000 ||
                    !is_string($part['label'] ?? null) || trim($part['label']) === '' ||
                    !is_numeric($part['min'] ?? null) || !is_numeric($part['max'] ?? null) ||
                    !is_finite((float)$part['min']) || !is_finite((float)$part['max']) || $part['max'] <= $part['min']) {
                throw new \InvalidArgumentException('Thành phần điểm không hợp lệ hoặc nguồn điểm bị chọn trùng.');
            }
            $seen[$part['itemid']] = true; $total += $part['weight'];
        }
        if ($total !== 10000) {
            throw new \InvalidArgumentException('Tổng trọng số phải bằng đúng 100%.');
        }
    }

    /** Grades are itemid => [value => numeric|null, blocked => optional reason]. */
    public static function calculate(array $definition, array $grades): array {
        self::validate($definition);
        $parts = []; $missing = 0; $invalid = false; $activeweight = 0;
        foreach ($definition['components'] as $part) {
            $grade = $grades[$part['itemid']] ?? ['value'=>null];
            $value = $grade['value'] ?? null;
            $status = 'graded'; $scaled = null;
            if (!empty($grade['blocked'])) {
                $status = $grade['blocked']; $invalid = true; $value = null;
            } else if ($value === null) {
                $status = 'missing'; $missing++;
            } else if (!is_numeric($value) || !is_finite((float)$value) ||
                    $value < $part['min'] - 0.0000001 || $value > $part['max'] + 0.0000001) {
                $status = 'outofrange'; $invalid = true;
            } else {
                $value = (float)$value;
                $scaled = ($value - $part['min']) / ($part['max'] - $part['min']) * $definition['maxscore'];
                $activeweight += $part['weight'];
            }
            $parts[] = $part + ['raw'=>$value, 'scaled'=>$scaled, 'status'=>$status];
        }
        $denominator = $definition['missing'] === 'omit' ? $activeweight : 10000;
        $sum = 0.0;
        foreach ($parts as &$part) {
            $part['contribution'] = $part['scaled'] !== null && $denominator > 0 ?
                $part['scaled'] * $part['weight'] / $denominator : null;
            $sum += $part['contribution'] ?? 0;
        }
        unset($part);
        $status = $invalid ? 'invalid' : (($missing && $definition['missing'] === 'block') || !$denominator ?
            'incomplete' : ($missing ? 'provisional' : 'complete'));
        return ['score'=>in_array($status, ['complete','provisional'], true) ?
                round($sum, $definition['decimals'], PHP_ROUND_HALF_UP) : null,
            'status'=>$status, 'missing'=>$missing, 'weightused'=>$denominator, 'components'=>$parts];
    }
}
