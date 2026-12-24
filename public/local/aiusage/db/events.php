<?php
defined('MOODLE_INTERNAL') || die();
$observers=[['eventname'=>'\\mod_assign\\event\\assessable_submitted','callback'=>'\\local_aiusage\\observer::submitted'],
    ['eventname'=>'\\core\\event\\course_module_deleted','callback'=>'\\local_aiusage\\observer::module_deleted']];
