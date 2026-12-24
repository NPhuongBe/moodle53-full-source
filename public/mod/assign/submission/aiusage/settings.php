<?php
defined('MOODLE_INTERNAL') || die();
if($ADMIN->fulltree){$settings->add(new admin_setting_configcheckbox('assignsubmission_aiusage/default','Bật mặc định cho bài tập mới','Chỉ áp dụng khi bài tập có quy định AI; mặc định không bật cho các bài tập khác.',0));}
