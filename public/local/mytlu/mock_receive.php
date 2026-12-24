<?php
define('AJAX_SCRIPT',true);
require_once(__DIR__.'/../../config.php');
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$httpcode=500;$body=['error'=>'receiver_error','message'=>'Bộ nhận local chưa xử lý được yêu cầu.'];
try{
    if($_SERVER['REQUEST_METHOD']!=='POST'){$httpcode=405;header('Allow: POST');$body=['error'=>'method_not_allowed','message'=>'Bộ nhận chỉ nhận POST trên local.'];}
    else if(!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){$httpcode=403;$body=['error'=>'local_only','message'=>'Bộ nhận giả lập chỉ nhận kết nối từ máy local.'];}
    else if(!isloggedin()||isguestuser()){$httpcode=401;$body=['error'=>'login_required','message'=>'Đăng nhập lại Moodle local trước khi gửi thử.'];}
    else{
        require_login(null,false,null,false,true);
        require_sesskey();$runid=required_param('runid',PARAM_INT);$wire=required_param('payload',PARAM_RAW);
        if(strlen($wire)>262144){throw new InvalidArgumentException('Gói vượt giới hạn 256 KB của bộ nhận giả lập.');}
        $authorized=\local_mytlu\mock_service::run($runid);
        require_login(get_course((int)$authorized->courseid),false,null,false,true);
        $result=\local_mytlu\mock_service::receive($runid,$wire);$httpcode=$result['httpcode'];$body=$result['body'];
    }
}catch(required_capability_exception $e){$httpcode=403;$body=['error'=>'permission_denied','message'=>'Bạn không có quyền gửi thử hoặc xem gói điểm này.'];}
catch(InvalidArgumentException $e){$httpcode=400;$body=['error'=>'invalid_request','message'=>$e->getMessage()];}
catch(moodle_exception $e){$httpcode=403;$body=['error'=>'session_or_permission','message'=>'Phiên đăng nhập hoặc quyền truy cập không còn hợp lệ. Tải lại trang.'];}
catch(Throwable $e){$httpcode=500;$body=['error'=>'receiver_error','message'=>'Bộ nhận local gặp lỗi. Kiểm tra nhật ký và thử lại cùng gói.'];}
http_response_code($httpcode);echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
