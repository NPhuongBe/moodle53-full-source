<?php
// This file is part of Moodle - https://moodle.org/
namespace local_deptdashboard\local;
defined('MOODLE_INTERNAL') || die();

/** Local readiness checks and aggregate, revisioned evidence snapshots. No external API calls. */
final class tt83 {
    public const TITLES = [
        1 => 'Xác thực danh tính người học', 2 => 'Quản lý và lưu vết quá trình học tập',
        3 => 'Kiểm tra, đánh giá và phòng ngừa gian lận', 4 => 'Truy xuất, kiểm chứng và giải trình dữ liệu',
        5 => 'Công bố, kiểm soát sử dụng AI', 6 => 'Kết nối, chia sẻ dữ liệu',
        7 => 'An toàn thông tin, bảo vệ dữ liệu cá nhân', 8 => 'Phục vụ kiểm định chất lượng giáo dục',
    ];

    public static function require_access(): void {
        require_capability('moodle/site:config', \context_system::instance());
    }

    /** Deliberately whitelist every config field; credentials never enter the snapshot. */
    public static function collect(int $courseid = 0): array {
        global $DB, $CFG;
        self::require_access();
        if ($courseid === SITEID || $courseid < 0) {
            throw new \invalid_parameter_exception('Select a teaching course');
        }
        $tables = array_flip($DB->get_tables());
        $has = static fn(string $t): bool => isset($tables[$t]);
        $count = static fn(string $t, array $c = []): ?int => isset($tables[$t]) ? $DB->count_records($t, $c) : null;
        $enabled = explode(',', (string)$CFG->auth);
        $sso = in_array('tlusso', $enabled, true);
        foreach (['tenantid', 'clientid', 'clientsecret'] as $key) {
            $sso = $sso && (bool)get_config('auth_tlusso', $key);
        }
        $logs = in_array('logstore_standard', explode(',', (string)get_config('tool_log', 'enabled_stores')), true);
        $gradehistory = empty($CFG->disablegradehistory);
        $last = $has('local_mytlu_run') ? $DB->get_records('local_mytlu_run', [], 'id DESC',
            'id,origin,mode,status,timestarted,timefinished,classcount,processed,errors,createdusers', 0, 1) : [];
        $last = $last ? reset($last) : null;
        $health = [
            'sso_configured' => (bool)$sso, 'sso_links' => $count('auth_tlusso_link'),
            'sso_auto_create' => (bool)get_config('auth_tlusso', 'autocreate'),
            'mfa_enabled' => (bool)get_config('tool_mfa', 'enabled'),
            'standard_log_enabled' => $logs, 'grade_history_enabled' => $gradehistory,
            'completion_enabled' => !empty($CFG->enablecompletion),
            'log_retention_days' => (int)get_config('logstore_standard', 'loglifetime'),
            'policy_documents' => $count('tool_policy'), 'https' => str_starts_with($CFG->wwwroot, 'https://'),
            'ai_assignments_configured' => $count('local_aiusage_rule'),
            'ai_submitted_declarations' => $count('local_aiusage_decl', ['status' => 'submitted']),
            'mytlu_linked_courses' => $count('local_mytlu_map'), 'mytlu_last_run' => $last,
        ];
        $groups = [];
        $add = static function(int $id, string $state, string $finding, string $next, string $path) use (&$groups): void {
            $groups[] = ['criterion' => $id, 'title' => self::TITLES[$id], 'state' => $state,
                'finding' => $finding, 'next_action' => $next, 'url' => (new \moodle_url($path))->out(false)];
        };
        $add(1, $sso ? 'configured' : 'attention', $sso ? 'Microsoft SSO đã bật và có cấu hình.' : 'Cần kiểm tra cấu hình Microsoft SSO.',
            'Thử sinh viên, giảng viên, tài khoản bị khóa và liên kết mâu thuẫn. MFA phía Microsoft cần đơn vị quản lý danh tính xác nhận.', '/auth/tlusso/link.php');
        $add(2, $logs && $gradehistory ? 'configured' : 'attention',
            'Nhật ký chuẩn: ' . ($logs ? 'bật' : 'tắt') . '; lịch sử điểm: ' . ($gradehistory ? 'bật' : 'tắt') . '.',
            'Rà soát theo dõi hoàn thành theo lớp và quy tắc lưu giữ; nhật ký truy cập không xác nhận toàn bộ thời lượng học.', '/local/deptdashboard/records.php');
        $add(3, 'attention', 'Moodle có Quiz, Assignment và công cụ kiểm soát bài kiểm tra.',
            'Chọn lớp để xem giới hạn thời gian, lượt làm bài, hoàn thành; quy chế thi quyết định cấu hình phù hợp.', '/course/index.php');
        $add(4, 'configured', 'Ghi chú giải trình có lịch sử phiên bản; hồ sơ tổng hợp được chốt thành bản riêng, có người và thời điểm lập.',
            'Xuất hồ sơ, đối chiếu nguồn và ghi nhận rà soát nội bộ; hồ sơ này không thay thế biên bản nghiệm thu.', '/local/deptdashboard/logs.php');
        $add(5, ($health['ai_assignments_configured'] ?? 0) > 0 ? 'configured' : 'attention',
            'Bài tập có quy định AI: ' . ($health['ai_assignments_configured'] ?? 0) . '; bản khai chính thức: ' . ($health['ai_submitted_declarations'] ?? 0) . '.',
            'Giảng viên rà soát bản khai và xuất minh chứng. Thí điểm hiện hỗ trợ bài tập cá nhân, không chấm ẩn danh.', '/local/aiusage/index.php');
        $add(6, 'external', 'Đọc myTLU và đồng bộ danh sách đã có; chưa hoàn tất đồng bộ giảng viên, đề cương và gửi điểm thật.',
            'Đề nghị cấp bảng mã cán bộ–email, phân công đúng lớp, API đề cương và API nhận điểm của phần mềm đào tạo. Xem đề xuất phía dưới.', '/local/mytlu/schedule.php');
        $add(7, 'attention', 'Có phân quyền, công cụ chính sách và bảo vệ dữ liệu. Số chính sách đã khai báo: ' . ($health['policy_documents'] ?? 0) . '.',
            'Phê duyệt chính sách dữ liệu, thời hạn lưu và thử phục hồi; kiểm tra HTTPS khi đưa lên server. Khai báo metadata của các plugin API/AI chưa thay thế quy trình xuất/xóa dữ liệu cá nhân đầy đủ.', '/admin/tool/dataprivacy/dataregistry.php');
        $add(8, 'configured', 'Có chỉ số, nguồn đối chiếu, hồ sơ chốt phiên bản và trạng thái rà soát nội bộ.',
            'Bổ sung biên bản, người chịu trách nhiệm và kiểm thử vận hành trước khi xác nhận đáp ứng chính thức.', '/local/deptdashboard/tt83.php');
        $snapshot = [
            'schema' => 'tlu.tt83.evidence.v1', 'generated_at' => gmdate(DATE_ATOM),
            'site' => $CFG->wwwroot, 'moodle_release' => $CFG->release, 'course' => null,
            'purpose' => 'Rà soát kỹ thuật và minh chứng nội bộ; không phải chứng nhận đáp ứng hay nghiệm thu.',
            'metric_scope' => 'Sinh viên đang ghi danh tại lúc lập; tham gia trong 30 ngày; bài nộp, lượt thi và điểm là số hiện còn lưu.',
            'health' => $health, 'criteria' => $groups, 'course_audit' => [], 'evidence' => null,
            'external_dependencies' => self::dependencies(),
        ];
        if ($courseid) {
            require_once($CFG->libdir . '/completionlib.php');
            $course = get_course($courseid);
            $completion = new \completion_info($course);
            $modules = array_filter(get_fast_modinfo($course)->get_cms(), static fn(\cm_info $cm): bool =>
                !$cm->deletioninprogress && $cm->has_view());
            $snapshot['course'] = ['id' => (int)$course->id, 'fullname' => $course->fullname, 'shortname' => $course->shortname];
            $snapshot['evidence'] = learning_evidence::collect($course, $completion, $modules, time());
            $snapshot['course_audit'] = self::course_audit($course, $modules, $has);
        }
        return $snapshot;
    }

    private static function course_audit(\stdClass $course, array $modules, callable $has): array {
        global $DB;
        $checks = [];
        $add = static function(string $name, bool $ok, string $detail, string $url) use (&$checks): void {
            $checks[] = ['name' => $name, 'state' => $ok ? 'configured' : 'attention', 'detail' => $detail,
                'url' => (new \moodle_url($url))->out(false)];
        };
        $tracked = count(array_filter($modules, static fn($cm) => (bool)$cm->completion));
        $add('Theo dõi hoàn thành', (bool)$course->enablecompletion && $tracked > 0,
            'Lớp ' . ($course->enablecompletion ? 'đã bật' : 'chưa bật') . '; hoạt động có quy tắc hoàn thành: ' . $tracked . '.',
            '/course/edit.php?id=' . $course->id);
        $quizzes = $DB->get_records('quiz', ['course' => $course->id], 'id', 'id,name,timelimit,attempts,timeclose');
        foreach ($modules as $cm) {
            if ($cm->modname === 'quiz' && isset($quizzes[$cm->instance])) {
                $q = $quizzes[$cm->instance];
                $add('Bài kiểm tra: ' . $q->name, $q->timelimit > 0 && $q->attempts > 0,
                    'Thời gian (giây): ' . $q->timelimit . '; lượt làm: ' . ($q->attempts ?: 'không giới hạn') .
                    '; có lịch đóng: ' . ($q->timeclose ? 'có' : 'không') . '. Kiểm tra theo mục đích bài kiểm tra.', '/mod/quiz/view.php?id=' . $cm->id);
            } else if ($cm->modname === 'assign') {
                $rule = $has('local_aiusage_rule') ? $DB->record_exists('local_aiusage_rule', ['assignmentid' => $cm->instance]) : false;
                $a = $DB->get_record('assign', ['id' => $cm->instance], 'id,blindmarking,teamsubmission');
                $supported = $a && !$a->blindmarking && !$a->teamsubmission;
                $add('Quy định AI: ' . $cm->name, $rule && $supported,
                    !$supported ? 'Chưa hỗ trợ chấm ẩn danh hoặc nộp theo nhóm; cần quy trình khai báo riêng.' :
                    ($rule ? 'Đã gắn quy định AI; kiểm tra bản khai và rà soát.' : 'Chưa gắn quy định AI; chỉ áp dụng khi thuộc phạm vi quy định của đơn vị.'),
                    '/local/aiusage/report.php?cmid=' . $cm->id);
                if ($rule && $has('local_aiusage_decl')) {
                    $pending = $DB->count_records_sql("SELECT COUNT(1) FROM {local_aiusage_decl} d
                        WHERE d.assignmentid = :aid AND d.status = :status AND NOT EXISTS
                        (SELECT 1 FROM {local_aiusage_review} r WHERE r.declid = d.id AND r.declrevision = d.revision)",
                        ['aid' => $cm->instance, 'status' => 'submitted']);
                    $add('Bản khai AI chưa rà soát: ' . $cm->name, $pending === 0,
                        'Bản khai chính thức ở phiên bản hiện tại chưa có kết quả rà soát: ' . $pending . '.',
                        '/local/aiusage/report.php?cmid=' . $cm->id);
                }
            }
        }
        $add('Nguồn điểm quá trình', $has('local_mytlu_formula') && $DB->record_exists('local_mytlu_formula', ['courseid' => $course->id]),
            'Kiểm tra công thức, cột nguồn, điểm trống và phiên bản mẫu; không ghi điểm hoặc gửi điểm trong màn hình rà soát.',
            '/local/mytlu/formula.php?courseid=' . $course->id);
        return $checks;
    }

    public static function dependencies(): array {
        return [
            ['area' => 'API giảng viên', 'blocker' => 'CourseClass có teacherCode nhưng Teacher không có mã cán bộ; phân công còn thiếu, tài khoản có thể mâu thuẫn.',
                'proposal' => 'Đơn vị đào tạo cung cấp teacherCode + email trường + dtsUuidKey + vai trò + hiệu lực, hoặc bảng đối chiếu có xác nhận. LMS xem trước, chỉ dùng tài khoản có sẵn, giữ nguyên giảng viên khác; duyệt riêng trước ghi danh.',
                'acceptance' => 'Đối chiếu mã duy nhất, đủ phân công, xử lý trùng/thiếu; chạy lại không trùng và không tự thu hồi quyền.', 'owner' => 'Đơn vị đào tạo, quản lý tài khoản và myTLU'],
            ['area' => 'API nhận điểm', 'blocker' => 'myTLU chỉ đọc, chưa có API ghi điểm vào phần mềm đào tạo.',
                'proposal' => 'Nhà cung cấp phần mềm đào tạo cấp API nhận điểm trên môi trường thử, có chống gửi trùng, khóa điểm, phân quyền và lịch sử. Dùng bộ nhận giả lập local trước; không ghi vào MongoDB hay CSDL đào tạo.',
                'acceptance' => 'Phản hồi từng sinh viên; gửi lại requestId không trùng; điểm khóa bị từ chối; có lịch sử và đối soát.', 'owner' => 'Đơn vị đào tạo và nhà cung cấp phần mềm đào tạo'],
            ['area' => 'API đề cương và công thức theo lớp', 'blocker' => 'Tài liệu API chưa có đề cương chi tiết và công thức tính riêng của lớp; trọng số học phần không đủ để suy ra công thức DQT.',
                'proposal' => 'Cấp API đề cương có phiên bản và phạm vi áp dụng; cấp công thức được phê duyệt hoặc bộ mẫu thống nhất. Đồng bộ theo mã học phần, dtsUuidKey và học kỳ.',
                'acceptance' => 'Kiểm chứng đề cương/công thức đúng phiên bản, đúng lớp và lịch hiệu lực.', 'owner' => 'Đơn vị đào tạo và các khoa/bộ môn'],
            ['area' => 'Dữ liệu và vận hành', 'blocker' => 'Lớp hủy, độ trễ đồng bộ, hạn token và dữ liệu thiếu chưa đủ điều kiện xử lý tự động toàn trường.',
                'proposal' => 'Thống nhất lịch đồng bộ, trạng thái hủy và lần đồng bộ nguồn; bàn giao client dịch vụ qua kênh riêng; cấp sandbox và dữ liệu đã ẩn danh.',
                'acceptance' => 'Đủ tổng bản ghi, dữ liệu nguồn mới, lỗi/timeout có nhật ký và không cập nhật từ danh sách thiếu.', 'owner' => 'Đơn vị vận hành myTLU và phần mềm đào tạo'],
            ['area' => 'An toàn, dữ liệu cá nhân và nghiệm thu', 'blocker' => 'Cần chính sách của trường, chứng cứ thử khôi phục, kiểm thử MFA/SSO mở rộng và hoàn thiện Privacy API cho các plugin AI/API.',
                'proposal' => 'Phê duyệt thời hạn lưu, quyền xuất, quy trình xử lý dữ liệu cá nhân; kiểm thử quyền và phục hồi trên môi trường riêng. Không tự đặt lịch xóa dữ liệu đang có.',
                'acceptance' => 'Có quy định, kết quả kiểm thử, đầu mối phụ trách và biên bản vận hành trên server.', 'owner' => 'Trung tâm, đơn vị bảo đảm chất lượng và quản lý dữ liệu'],
        ];
    }

    public static function json(array $snapshot): string {
        return json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    public static function freeze(int $courseid, string $title): int {
        global $DB, $USER;
        self::require_access();
        $title = trim($title);
        if ($title === '' || \core_text::strlen($title) > 150) {
            throw new \invalid_parameter_exception('Tên hồ sơ cần từ 1 đến 150 ký tự.');
        }
        $snapshot = self::collect($courseid);
        $payload = self::json($snapshot);
        $id = (int)$DB->insert_record('local_deptdash_tt83', (object)[
            'courseid' => $courseid, 'title' => $title, 'payload' => $payload,
            'digest' => hash('sha256', $payload), 'userid' => $USER->id, 'timecreated' => time(),
            'reviewerid' => 0, 'reviewedat' => 0, 'reviewnote' => '',
        ]);
        \local_deptdashboard\event\evidence_recorded::create(['context' => \context_system::instance(),
            'objectid' => $id, 'other' => ['operation' => 'snapshot_saved']])->trigger();
        return $id;
    }

    public static function load(int $id): \stdClass {
        global $DB;
        self::require_access();
        $record = $DB->get_record('local_deptdash_tt83', ['id' => $id], '*', MUST_EXIST);
        if (!hash_equals($record->digest, hash('sha256', $record->payload))) {
            throw new \moodle_exception('tt83integrity', 'local_deptdashboard');
        }
        return $record;
    }

    public static function review(int $id, string $note): void {
        global $DB, $USER;
        self::require_access();
        $note = trim($note);
        if ($note === '' || \core_text::strlen($note) > 2000) {
            throw new \invalid_parameter_exception('Cần nhận xét rà soát từ 1 đến 2000 ký tự.');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_deptdashboard')->get_lock('tt83_' . $id, 5);
        if (!$lock) { throw new \moodle_exception('tt83stale', 'local_deptdashboard'); }
        try {
            $record = self::load($id);
            if ($record->reviewedat) { throw new \moodle_exception('tt83stale', 'local_deptdashboard'); }
            $DB->update_record('local_deptdash_tt83', (object)['id' => $id, 'reviewerid' => $USER->id,
                'reviewedat' => time(), 'reviewnote' => $note]);
            \local_deptdashboard\event\evidence_recorded::create(['context' => \context_system::instance(),
                'objectid' => $id, 'other' => ['operation' => 'internal_review_saved']])->trigger();
        } finally { $lock->release(); }
    }
}
