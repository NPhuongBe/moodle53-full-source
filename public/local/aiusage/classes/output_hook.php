<?php
namespace local_aiusage;
defined('MOODLE_INTERNAL') || die();
final class output_hook {
    public static function before_body(\core\hook\output\before_standard_top_of_body_html_generation $hook): void {
        global $PAGE;
        if(!isloggedin()||isguestuser()||!$PAGE->cm||$PAGE->cm->modname!=='assign'){return;}
        $cm=$PAGE->cm;$ctx=\context_module::instance($cm->id);
        if(!has_capability('mod/assign:view',$ctx)){return;}
        $rule=service::rule((int)$cm->instance);if(!$rule){return;}
        $policy=service::policy((int)$rule->policyid,(int)$rule->policyrevision);
        $link=\html_writer::link(new \moodle_url('/local/aiusage/activity.php',['cmid'=>$cm->id]),'Đọc quy định AI / khai báo và rà soát');
        $hook->add_html(\html_writer::div(\html_writer::tag('strong','Quy định sử dụng AI: ').s($policy->name).' — phiên bản '.(int)$policy->revision.' · '.$link,
            'alert alert-info m-3 local-aiusage-notice',['role'=>'note']));
    }
}
