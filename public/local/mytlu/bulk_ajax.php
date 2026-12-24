<?php
define('AJAX_SCRIPT', true);
define('NO_DEBUG_DISPLAY', true);
require(__DIR__ . '/../../config.php');

require_login();
require_capability('moodle/site:config', context_system::instance());
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
require_sesskey();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$token = trim((string)($_POST['accesstoken'] ?? ''));
unset($_POST['accesstoken'], $_REQUEST['accesstoken']);
$auditid = 0;
$auditcid = 0;
$audituuid = '';

try {
    $operation = required_param('operation', PARAM_ALPHA);
    $semester = required_param('semester', PARAM_RAW_TRIMMED);
    if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $semester)) {
        throw new moodle_exception('invalidinput', 'local_mytlu');
    }
    if ($operation === 'scan') {
        $page = required_param('pagenum', PARAM_INT);
        if ($page < 1 || $page > 200) {
            throw new moodle_exception('invalidinput', 'local_mytlu');
        }
        \core\session\manager::write_close();
        $client = new \local_mytlu\api_client($token);
        $data = $client->classes($semester, $page);
        $items = [];
        foreach ($data['items'] as $item) {
            if (($item['semesterCode'] ?? '') !== $semester) {
                throw new moodle_exception('apierror', 'local_mytlu');
            }
            $items[] = \local_mytlu\bulk_service::summarize($item);
        }
        $result = ['items' => $items, 'total' => (int)$data['totalItems']];
    } else if ($operation === 'match') {
        $root = required_param('categoryroot', PARAM_INT);
        $total = required_param('total', PARAM_INT);
        $raw = required_param('catalog', PARAM_RAW);
        $catalog = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($catalog) || !array_is_list($catalog) || count($catalog) !== $total || $total > 20000) {
            throw new moodle_exception('bulkbadcatalog', 'local_mytlu');
        }
        $sources = [];
        foreach ($catalog as $item) {
            if (!is_array($item) || ($item['semesterCode'] ?? '') !== $semester) {
                throw new moodle_exception('bulkbadcatalog', 'local_mytlu');
            }
            $sources[] = \local_mytlu\bulk_service::summarize($item);
        }
        $result = \local_mytlu\bulk_service::create_snapshot($sources, $semester, $root);
    } else if (in_array($operation, ['preview', 'apply'], true)) {
        $id = required_param('snapshot', PARAM_ALPHANUM);
        $uuid = required_param('classuuid', PARAM_ALPHANUMEXT);
        $createusers = optional_param('createusers', 0, PARAM_BOOL);
        $selected = \local_mytlu\bulk_service::selected($id, $uuid);
        if ($selected['snapshot']['semester'] !== $semester) {
            throw new moodle_exception('bulksnapshot', 'local_mytlu');
        }
        $context = context_course::instance($selected['row']['courseid']);
        require_capability('enrol/manual:enrol', $context);
        if ($createusers) {
            require_capability('moodle/user:create', context_system::instance());
        }
        $auditcid = (int)$selected['row']['courseid'];
        $audituuid = $selected['row']['source']['dtsUuidKey'];
        $auditid = \local_mytlu\run_log::start('interface', $operation === 'apply', [
            'semester' => $semester, 'categoryid' => $selected['snapshot']['root'], 'scope' => 'linked',
        ]);
        $DB->set_field('local_mytlu_run', 'classcount', 1, ['id' => $auditid]);
        \core\session\manager::write_close();
        $client = new \local_mytlu\api_client($token);
        $result = \local_mytlu\bulk_service::process($client, $selected, $operation === 'apply', $createusers);
        if (isset($result['skipped'])) {
            $result['skipcount'] = count($result['skipped']);
            $result['reasons'] = [];
            foreach ($result['skipped'] as $entry) {
                $reason = $entry['reason'];
                $result['reasons'][$reason] = ($result['reasons'][$reason] ?? 0) + 1;
            }
            unset($result['skipped']);
        }
        \local_mytlu\run_log::entry($auditid, $auditcid, $audituuid, $result);
        \local_mytlu\run_log::finish($auditid);
        $result['logrunid'] = $auditid;
        $auditid = 0;
    } else {
        throw new moodle_exception('invalidinput', 'local_mytlu');
    }
    echo json_encode(['ok' => true, 'data' => $result], JSON_THROW_ON_ERROR);
} catch (moodle_exception $e) {
    if ($auditid) {
        $code = \local_mytlu\run_log::error($e);
        \local_mytlu\run_log::entry($auditid, $auditcid, $audituuid, [], $code);
        \local_mytlu\run_log::finish($auditid, $code);
    }
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->module === 'local_mytlu' ? $e->getMessage() :
        get_string('unexpectederror', 'local_mytlu')]);
} catch (Throwable $e) {
    if ($auditid) {
        \local_mytlu\run_log::entry($auditid, $auditcid, $audituuid, [], 'unexpectederror');
        \local_mytlu\run_log::finish($auditid, 'unexpectederror');
    }
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => get_string('unexpectederror', 'local_mytlu')]);
} finally {
    unset($token, $client, $raw, $catalog, $sources, $selected);
}
