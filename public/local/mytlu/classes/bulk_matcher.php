<?php
namespace local_mytlu;

defined('MOODLE_INTERNAL') || die();

/** Conservative matching of a complete API semester to existing scoped Moodle courses. */
class bulk_matcher {
    public static function normalize(string $value, string $semester): string {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $value = \Normalizer::normalize($value, \Normalizer::FORM_C);
        }
        $value = str_replace(["\u{00A0}", '–', '—'], [' ', '-', '-'], $value);
        $value = mb_strtolower(trim($value), 'UTF-8');
        if (preg_match('/\A([123])_(\d{4})_(\d{4})\z/', $semester, $m)) {
            $year = '(?:' . $m[2] . '|' . substr($m[2], -2) . ')';
            $value = preg_replace('/\s*-\s*' . $m[1] . '\s*-\s*' . $year . '(?=\s*\(|\s*$)/u', '', $value);
        }
        $value = preg_replace('/\s*\+\s*/u', '+', $value);
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private static function keys(array $row, bool $source, string $semester): array {
        $result = [];
        foreach ($source ? ['courseClassCode'] : ['shortname', 'idnumber'] as $field) {
            $key = mb_strtolower(trim((string)($row[$field] ?? '')), 'UTF-8');
            if ($key !== '') {
                $result['code:' . $key] = true;
            }
        }
        foreach ($source ? ['displayName', 'courseClassName'] : ['fullname', 'shortname'] as $field) {
            $key = self::normalize((string)($row[$field] ?? ''), $semester);
            if ($key !== '') {
                $result['name:' . $key] = true;
            }
        }
        return array_keys($result);
    }

    public static function match(array $sources, array $courses, array $mappings, string $semester): array {
        $locals = [];
        $localindex = [];
        foreach ($courses as $course) {
            $course = (array)$course;
            $id = (int)$course['id'];
            $locals[$id] = $course;
            foreach (self::keys($course, false, $semester) as $key) {
                $localindex[$key][$id] = true;
            }
        }
        $sourceindex = [];
        $uuidcounts = array_count_values(array_map(static fn($r) => (string)($r['dtsUuidKey'] ?? ''), $sources));
        foreach ($sources as $index => $source) {
            foreach (self::keys($source, true, $semester) as $key) {
                $sourceindex[$key][$index] = true;
            }
        }
        $byuuid = [];
        $reserved = [];
        foreach ($mappings as $mapping) {
            $mapping = (array)$mapping;
            $byuuid[$mapping['classuuid']] = $mapping;
            $reserved[(int)$mapping['courseid']] = $mapping['classuuid'];
        }
        $rows = [];
        foreach ($sources as $source) {
            $uuid = (string)($source['dtsUuidKey'] ?? '');
            $row = ['source' => $source, 'status' => 'unmatched', 'reason' => 'nomatch', 'courseid' => 0,
                'coursename' => '', 'candidates' => []];
            if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $uuid) ||
                    ($source['semesterCode'] ?? '') !== $semester || ($uuidcounts[$uuid] ?? 0) !== 1) {
                $row['status'] = 'conflict';
                $row['reason'] = 'invalidsource';
            } else if (isset($byuuid[$uuid])) {
                $mapping = $byuuid[$uuid];
                $id = (int)$mapping['courseid'];
                if ($mapping['semester'] === $semester && isset($locals[$id])) {
                    $row['status'] = 'ready';
                    $row['reason'] = 'savedmapping';
                    $row['courseid'] = $id;
                } else {
                    $row['status'] = 'conflict';
                    $row['reason'] = 'mappingoutside';
                }
            } else {
                $candidates = [];
                $allcandidates = [];
                $reasons = [];
                foreach (self::keys($source, true, $semester) as $key) {
                    $found = $localindex[$key] ?? [];
                    $allcandidates += $found;
                    // A name/code repeated in the API cannot establish an automatic match alone.
                    if (count($sourceindex[$key] ?? []) === 1) {
                        foreach ($found as $id => $unused) {
                            $candidates[$id] = true;
                            $reasons[$id] = str_starts_with($key, 'code:') ? 'exactcode' : 'exactname';
                        }
                    }
                }
                $row['candidates'] = array_map('intval', array_keys($allcandidates));
                if (count($candidates) === 1 && count($allcandidates) === 1) {
                    $id = (int)array_key_first($candidates);
                    if (isset($reserved[$id]) && $reserved[$id] !== $uuid) {
                        $row['status'] = 'conflict';
                        $row['reason'] = 'coursereserved';
                    } else {
                        $row['status'] = 'ready';
                        $row['reason'] = $reasons[$id];
                        $row['courseid'] = $id;
                    }
                } else if ($allcandidates) {
                    $row['status'] = 'ambiguous';
                    $row['reason'] = 'duplicatename';
                }
            }
            if ($row['courseid']) {
                $row['coursename'] = $locals[$row['courseid']]['fullname'];
                $row['target'] = $locals[$row['courseid']];
            }
            $rows[] = $row;
        }
        // No two API classes may automatically claim the same Moodle course.
        $claims = [];
        foreach ($rows as $i => $row) {
            if ($row['status'] === 'ready') {
                $claims[$row['courseid']][] = $i;
            }
        }
        foreach ($claims as $indexes) {
            if (count($indexes) > 1) {
                foreach ($indexes as $i) {
                    $rows[$i]['status'] = 'ambiguous';
                    $rows[$i]['reason'] = 'manytoone';
                    $rows[$i]['courseid'] = 0;
                    unset($rows[$i]['target']);
                }
            }
        }
        return $rows;
    }
}
