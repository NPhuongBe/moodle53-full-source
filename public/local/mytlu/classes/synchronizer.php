<?php
namespace local_mytlu;

defined('MOODLE_INTERNAL') || die();

/** Creates a mapped course and adds enrolments. Never removes existing Moodle data. */
class synchronizer {
    private const COMPONENT = 'local_mytlu';

    /** Resolve a class and student identities without changing the database. */
    public function plan(array $payload, int $target = 0, bool $createusers = true): array {
        global $DB, $CFG;
        $course = $payload['course'];
        $uuid = (string)($course['dtsUuidKey'] ?? '');
        $semester = (string)($course['semesterCode'] ?? '');
        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $uuid) ||
                !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $semester) ||
                count($payload['students']) !== $payload['expected']) {
            throw new \moodle_exception('incompleteclass', self::COMPONENT);
        }
        if (!enrol_is_enabled('manual')) {
            throw new \moodle_exception('manualdisabled', self::COMPONENT);
        }
        $mapping = $DB->get_record('local_mytlu_course', ['classuuid' => $uuid]);
        if ($mapping && ($mapping->semester !== $semester || ($target && $target !== (int)$mapping->courseid))) {
            throw new \moodle_exception('mappingconflict', self::COMPONENT);
        }
        $courseid = $mapping ? (int)$mapping->courseid : $target;
        $existing = null;
        if ($courseid) {
            $existing = $DB->get_record('course', ['id' => $courseid]);
            if (!$existing || $courseid === SITEID) {
                throw new \moodle_exception('invalidtarget', self::COMPONENT);
            }
            $other = $DB->get_record('local_mytlu_course', ['courseid' => $courseid]);
            if ($other && $other->classuuid !== $uuid) {
                throw new \moodle_exception('mappingconflict', self::COMPONENT);
            }
            $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual']);
            if ($instance && (int)$instance->status !== ENROL_INSTANCE_ENABLED) {
                throw new \moodle_exception('manualdisabled', self::COMPONENT);
            }
        } else {
            // A business code can identify a possible legacy course, never a safe automatic mapping.
            $code = trim((string)($course['courseClassCode'] ?? ''));
            if ($code !== '' && $DB->record_exists_select('course',
                    'id <> :site AND (shortname = :short OR idnumber = :number)',
                    ['site' => SITEID, 'short' => $code, 'number' => $code])) {
                throw new \moodle_exception('legacycourse', self::COMPONENT);
            }
        }
        $roles = $DB->get_records('role', ['archetype' => 'student'], 'id ASC');
        $studentrole = array_filter($roles, static fn($r) => $r->shortname === 'student');
        if (count($studentrole) === 1) {
            $role = reset($studentrole);
        } else if (count($roles) === 1) {
            $role = reset($roles);
        } else {
            throw new \moodle_exception('studentrole', self::COMPONENT);
        }
        $context = $existing ? \context_course::instance($courseid) : null;
        $seenusers = [];
        $seencodes = [];
        $seenemails = [];
        $rows = [];
        foreach ($payload['students'] as $student) {
            $code = (string)$student['code'];
            if (isset($seencodes[$code])) {
                throw new \moodle_exception('duplicatekey', self::COMPONENT);
            }
            $seencodes[$code] = true;
            $username = \core_text::strtolower($code);
            $row = ['student' => $student, 'userid' => 0, 'action' => 'skip', 'reason' => 'identityconflict'];
            if ($username === '' || clean_param($username, PARAM_USERNAME) !== $username || strlen($username) > 100) {
                $row['reason'] = 'invalidcode';
                $rows[] = $row;
                continue;
            }
            $matches = $DB->get_records_select('user',
                'deleted = 0 AND mnethostid = :host AND (username = :username OR idnumber = :code)',
                ['host' => $CFG->mnet_localhost_id, 'username' => $username, 'code' => $code], '', '*', 0, 3);
            if (count($matches) === 1) {
                $user = reset($matches);
                // Reject a username belonging to a different known student identifier.
                // Moodle usernames are lowercase. A letter in the training student
                // code may arrive uppercase while the same local identifier is lowercase.
                if (($user->idnumber !== '' && \core_text::strtolower($user->idnumber) !== $username) ||
                        isset($seenusers[$user->id])) {
                    throw new \moodle_exception('identityconflict', self::COMPONENT);
                }
                $seenusers[$user->id] = true;
                $row['userid'] = (int)$user->id;
                if ($user->suspended || !$user->confirmed || $user->auth === 'nologin' || is_siteadmin($user) || isguestuser($user)) {
                    $row['reason'] = 'inactiveuser';
                } else if ($context && is_enrolled($context, $user->id, '', true)) {
                    $row['action'] = 'existing';
                    $row['reason'] = 'alreadyenrolled';
                } else if ($context && $DB->record_exists_sql(
                        'SELECT ue.id FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                         WHERE ue.userid = :uid AND e.courseid = :cid', ['uid' => $user->id, 'cid' => $courseid])) {
                    $row['reason'] = 'inactiveenrolment';
                } else {
                    $row['action'] = 'enrol';
                    $row['reason'] = 'reuseaccount';
                }
            } else if (count($matches) > 1) {
                throw new \moodle_exception('identityconflict', self::COMPONENT);
            } else if (!$createusers) {
                $row['reason'] = 'creationdisabled';
            } else if ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
                $row['reason'] = 'identityconflict';
            } else {
                $profile = self::new_user_fields($student);
                if (!$profile) {
                    $row['reason'] = 'missingprofile';
                } else {
                    $emails = $DB->get_records_select('user', 'deleted = 0 AND ' . $DB->sql_equal('email', ':email', false),
                        ['email' => $profile['email']], '', 'id', 0, 1);
                    $emailkey = \core_text::strtolower($profile['email']);
                    if ($emails || isset($seenemails[$emailkey])) {
                        $row['reason'] = 'emailconflict';
                    } else {
                        $row['action'] = 'create';
                        $row['reason'] = 'newaccount';
                        $row['profile'] = $profile;
                        $seenemails[$emailkey] = true;
                    }
                }
            }
            $rows[] = $row;
        }
        return ['payload' => $payload, 'target' => $target, 'createusers' => $createusers,
            'courseid' => $courseid, 'course' => $existing, 'mapped' => (bool)$mapping,
            'roleid' => (int)$role->id, 'rows' => $rows];
    }

    private static function new_user_fields(array $student): ?array {
        $name = trim(strip_tags((string)($student['name'] ?? '')));
        $email = trim((string)($student['email'] ?? ''));
        if ($name === '' || !validate_email($email) || \core_text::strlen($email) > 100) {
            return null;
        }
        $firstname = trim(strip_tags((string)($student['firstname'] ?? '')));
        $lastname = trim(strip_tags((string)($student['lastname'] ?? '')));
        if ($firstname === '' || $lastname === '') {
            $parts = preg_split('/\s+/u', $name);
            $firstname = array_pop($parts);
            $lastname = implode(' ', $parts);
            if ($lastname === '') {
                $lastname = $firstname;
            }
        }
        return ['firstname' => \core_text::substr($firstname, 0, 100),
            'lastname' => \core_text::substr($lastname, 0, 100), 'email' => $email];
    }

    /** Apply using Moodle APIs, with one transaction and a lock across provisioning runs. */
    public function apply(array $payload, int $target = 0, bool $createusers = true, bool $visible = false): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $factory = \core\lock\lock_config::get_lock_factory('local_mytlu');
        $lock = $factory->get_lock('provisioning', 5);
        if (!$lock) {
            throw new \moodle_exception('syncbusy', self::COMPONENT);
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $plan = $this->plan($payload, $target, $createusers);
                $course = $plan['course'];
                $createdcourse = false;
                if (!$course) {
                    $category = $this->category($payload['course']['semesterCode']);
                    $name = trim(strip_tags((string)($payload['course']['displayName'] ??
                        $payload['course']['courseClassName'] ?? $payload['course']['courseClassCode'] ?? '')));
                    if ($name === '') {
                        $name = $payload['course']['dtsUuidKey'];
                    }
                    $shortname = 'MYTLU-' . $payload['course']['semesterCode'] . '-' . $payload['course']['dtsUuidKey'];
                    $coursefields = (object)[
                        'category' => $category->id, 'fullname' => \core_text::substr($name, 0, 254),
                        'shortname' => $shortname, 'visible' => (int)$visible,
                        'format' => 'topics', 'newsitems' => 0,
                    ];
                    $start = strtotime((string)($payload['course']['startDate'] ?? ''));
                    $end = strtotime((string)($payload['course']['endDate'] ?? ''));
                    if ($start !== false && $start > 0) {
                        $coursefields->startdate = $start;
                        if ($end !== false && $end > $start) {
                            $coursefields->enddate = $end;
                        }
                    }
                    $course = create_course($coursefields);
                    $createdcourse = true;
                }
                if (!$plan['mapped']) {
                    $DB->insert_record('local_mytlu_course', (object)[
                        'classuuid' => $payload['course']['dtsUuidKey'],
                        'semester' => $payload['course']['semesterCode'],
                        'courseid' => $course->id, 'timecreated' => time(),
                    ]);
                }
                $plugin = enrol_get_plugin('manual');
                $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
                if (!$instance) {
                    $instanceid = $plugin->add_instance($course, [
                        'status' => ENROL_INSTANCE_ENABLED, 'roleid' => $plan['roleid'], 'customint1' => 0,
                    ]);
                    $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
                }
                // Suppress welcome mail for this operation without changing existing course settings.
                $instance = clone $instance;
                $instance->customint1 = 0;
                $createdusers = 0;
                $enrolled = 0;
                $existing = 0;
                $skipped = [];
                foreach ($plan['rows'] as $row) {
                    if ($row['action'] === 'skip') {
                        $skipped[] = ['code' => $row['student']['code'], 'reason' => $row['reason']];
                        continue;
                    }
                    if ($row['action'] === 'existing') {
                        $existing++;
                        continue;
                    }
                    $userid = $row['userid'];
                    if ($row['action'] === 'create') {
                        $user = (object)($row['profile'] + [
                            'username' => \core_text::strtolower($row['student']['code']),
                            'idnumber' => $row['student']['code'], 'auth' => 'manual', 'confirmed' => 1,
                            'mnethostid' => $CFG->mnet_localhost_id,
                            'password' => generate_password(40) . 'aA7!', 'lang' => $CFG->lang,
                            'maildisplay' => 0,
                        ]);
                        $userid = \core\user::create_user($user);
                        unset($user->password, $user);
                        set_user_preference('auth_forcepasswordchange', 1, $userid);
                        $createdusers++;
                    }
                    $plugin->enrol_user($instance, $userid, $plan['roleid'], 0, 0, ENROL_USER_ACTIVE, false);
                    $enrolled++;
                }
                $transaction->allow_commit();
                return ['courseid' => (int)$course->id, 'createdcourse' => $createdcourse,
                    'createdusers' => $createdusers, 'enrolled' => $enrolled, 'existing' => $existing,
                    'skipped' => $skipped, 'visible' => (bool)$course->visible];
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        } finally {
            $lock->release();
        }
    }

    private function category(string $semester): \core_course_category {
        global $DB;
        $root = $DB->get_records('course_categories', ['idnumber' => 'mytlu-root'], 'id ASC', '*', 0, 2);
        if (count($root) > 1) {
            throw new \moodle_exception('mappingconflict', self::COMPONENT);
        }
        $root = $root ? \core_course_category::get(reset($root)->id) :
            \core_course_category::create(['name' => 'Đồng bộ myTLU', 'idnumber' => 'mytlu-root', 'parent' => 0]);
        $idnumber = 'mytlu-semester-' . $semester;
        $categories = $DB->get_records('course_categories', ['idnumber' => $idnumber], 'id ASC', '*', 0, 2);
        if (count($categories) > 1) {
            throw new \moodle_exception('mappingconflict', self::COMPONENT);
        }
        if ($categories) {
            $category = reset($categories);
            if ((int)$category->parent !== (int)$root->id) {
                throw new \moodle_exception('mappingconflict', self::COMPONENT);
            }
            return \core_course_category::get($category->id);
        }
        return \core_course_category::create(['name' => $semester, 'idnumber' => $idnumber, 'parent' => $root->id]);
    }
}
