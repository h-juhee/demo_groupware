<?php
declare(strict_types=1);
function returnToFilteredList(array $result,string $action,?array $u,array $input): array {
    if($u&&canDecideStage($u,'team')&&$action==='leave_decide'&&($input['stage']??'')==='team'){
        $context=listContext($input);
        if(($context['return_page']??'')==='approvals'){
            $args=['stage'=>'team'];foreach(['q','from','to'] as $key)if(isset($context['return_'.$key]))$args[$key]=$context['return_'.$key];
            return ['approvals','처리했습니다. 처리한 신청은 승인 대기 목록에서 제외되며, 내가 처리한 신청에서 확인할 수 있습니다.',$args];
        }
    }
    if(($u['role']??'')!=='ADMIN')return $result;
    $context=listContext($input);$page=$context['return_page']??'';
    if($page==='admin-leaves'&&in_array($action,['employee_save','employee_balance'],true)&&!empty($input['id']))return ['employee',$result[1],['id'=>(string)$input['id']]+$context];
    $allowed=['admin-attendance'=>['attendance_decide','attendance_request_edit','attendance_request_cancel'],'employees'=>['employee_save'],'admin-leaves'=>['leave_edit','leave_cancel','leave_admin_cancel','leave_decide'],'admin-cards'=>['card_decide','card_cancel']];
    if(!in_array($action,$allowed[$page]??[],true))return $result;
    $args=[];foreach($context as $key=>$value)if($key!=='return_page')$args[substr($key,7)]=$value;
    $message=$result[1].' 검색 조건을 유지했습니다.';
    $newStatus=$action==='card_decide'?($input['decision']==='APPROVE'?'APPROVED':'REJECTED'):(in_array($action,['leave_cancel','leave_admin_cancel','card_cancel'],true)?'CANCELLED':null);
    if($action==='leave_decide')$newStatus=$input['decision']==='APPROVE'?(STAGES[$input['stage']][2]??null):'REJECTED';
    if($newStatus&&isset($args['status'])&&$args['status']!==$newStatus)$message.=' 처리한 내역은 선택한 상태와 달라 목록에서 제외되었습니다.';
    elseif(in_array($action,['employee_save','leave_edit'],true))$message.=' 변경한 내용이 검색 조건과 다르면 목록에 표시되지 않습니다.';
    return [$page,$message,$args];
}
function handleAction(string $action,?array $u,array $in): array {
    if($action==='login') {

        $previousToken=$_SESSION['token']??null;
        unset($_SESSION['token']);
        if(is_string($previousToken))sql('DELETE FROM `Session` WHERE token=?',[hash('sha256',$previousToken)]);

        $attempts=array_filter($_SESSION['login_attempts']??[],fn($t)=>$t>time()-300);
        if(count($attempts)>=10) throw new AppError('잠시 후 다시 로그인해주세요.',429);
        $attempts[]=time(); $_SESSION['login_attempts']=$attempts;
        $login=required($in['email']??'','데모 역할',12);
        $user=one('SELECT * FROM `User` WHERE id=?',[$login]);
        if(!in_array($login,['staff','lead','admin','finance'],true)||!$user||!$user['isActive']) throw new AppError('사용할 수 없는 데모 계정입니다.',401);
        $token=bin2hex(random_bytes(32));
        insert('Session',['token'=>hash('sha256',$token),'userId'=>$user['id'],'expiresAt'=>gmdate('Y-m-d H:i:s',time()+86400),'createdAt'=>now()]);
         $_SESSION['token']=$token; $_SESSION['csrf']=bin2hex(random_bytes(32)); unset($_SESSION['login_attempts']);
        return [$user['mustChangePassword']?'password':'dashboard','로그인했습니다.'];
    }
    if(!$u) throw new AppError('로그인이 필요합니다.',401);
    if($action==='logout') { sql('DELETE FROM `Session` WHERE token=?',[hash('sha256',$_SESSION['token'])]); unset($_SESSION['token']);  $_SESSION['csrf']=bin2hex(random_bytes(32)); return ['login','로그아웃했습니다.']; }

    if(str_starts_with($action,'attendance_'))return attendanceAction($action,$u,$in);
    if(str_starts_with($action,'card_'))requireCorporateCards($u);
    if($action==='employee_save')requireEmployeeManagement($u);
    if((str_starts_with($action,'employee_')&&$action!=='employee_save')||str_starts_with($action,'holiday_')||$action==='card_decide') admin($u);
    if(in_array($action,['leave_create','leave_edit'],true)) {
        transaction(function()use($action,$u,$in){
            lockLeaveCalendar();
            $old=$action==='leave_edit'?one('SELECT * FROM `LeaveRequest` WHERE id=?',[(string)($in['id']??'')]):null;
            if($action==='leave_edit'&&(!$old||$old['isDeleted'])) throw new AppError('신청을 찾을 수 없습니다.',404);
            if($old&&$u['role']!=='ADMIN'&&!canChangeOwnLeave($u,$old)) throw new AppError('이 신청은 수정할 수 없습니다.',403);
            $owner=lockUser($old['userId']??$u['id']);
            if($old){
                $old=one('SELECT * FROM `LeaveRequest` WHERE id=?',[$old['id']]);
                if(!$old||$old['isDeleted']||$u['role']!=='ADMIN'&&!canChangeOwnLeave($u,$old))throw new AppError('신청 상태가 변경되어 수정할 수 없습니다.',409);
            }
            if($old)checkLeaveReviewToken($old,$in);
            $data=leaveInput($in);
            if(!$old||$u['role']!=='ADMIN'){
                if($data['leaveType']==='SPECIAL') throw new AppError('특별휴가는 관리자에게 문의해주세요.',403);
                $under=underYear($owner,$data['startDate']);
                if(!$under&&$data['leaveType']==='SUMMER_ADVANCE') throw new AppError('근속 기간에 맞는 휴가 종류를 선택해주세요.');
            }
            reserve($owner,$data,$old['id']??null);
            $data+=['requestFingerprint'=>fingerprint($owner['id'],$data),'updatedAt'=>now()];
            if($old){update('LeaveRequest',$old['id'],$data);history($old['id'],$u,$u['role']==='ADMIN'?'ADMIN_UPDATED':'UPDATED',$old);}
            else {
                $autoApprove=isFinalApprover($owner);
                $skip=$autoApprove||usesDirectFinalApproval($owner);
                $approval=['status'=>$autoApprove?'APPROVED':($skip?'PENDING_CEO':'PENDING_TEAM_LEADER'),'teamLeaderStatus'=>$skip?'SKIPPED':'PENDING','directorStatus'=>'SKIPPED'];
                if($autoApprove)$approval+=['ceoStatus'=>'APPROVED','ceoApprovedAt'=>now(),'ceoApprovedBy'=>$owner['id']];
                $id=insert('LeaveRequest',$data+$approval+['userId'=>$owner['id'],'createdAt'=>now()]); history($id,$u,$autoApprove?'AUTO_APPROVED':'CREATED');
            }
        }); return [$u['role']==='ADMIN'&&$action==='leave_edit'?'admin-leaves':'leaves','휴가 신청을 저장했습니다.'];
    }
    if($action==='leave_admin_cancel') {
        admin($u);
        transaction(function()use($u,$in){
            lockLeaveCalendar();
            $id=(string)($in['id']??'');
            $before=one('SELECT * FROM `LeaveRequest` WHERE id=?',[$id]);
            if(!$before||$before['isDeleted'])throw new AppError('신청을 찾을 수 없습니다.',404);
            lockUser($before['userId']);
            $old=one('SELECT * FROM `LeaveRequest` WHERE id=?',[$id]);
            if(!$old||$old['isDeleted'])throw new AppError('신청을 찾을 수 없습니다.',404);
            if($old['status']!=='APPROVED')throw new AppError('승인 완료된 휴가만 관리자 취소할 수 있습니다. 현재 상태를 확인해주세요.',409);
            checkLeaveReviewToken($old,$in);
            $reason=required($in['cancellationReason']??'','취소 사유');
            update('LeaveRequest',$id,['status'=>'CANCELLED','requestFingerprint'=>null,'updatedAt'=>now()]);
            history($id,$u,'ADMIN_CANCELLED',$old,['cancellationReason'=>$reason]);
        });
        return ['admin-leaves','승인된 휴가를 취소했습니다.'];
    }
    if($action==='leave_cancel'||$action==='leave_decide') {
        transaction(function()use($action,$u,$in){
            lockLeaveCalendar();
            $id=(string)($in['id']??''); $before=one('SELECT * FROM `LeaveRequest` WHERE id=?',[$id]);
            if(!$before||$before['isDeleted']) throw new AppError('신청을 찾을 수 없습니다.',404);
            $owner=lockUser($before['userId']); $old=one('SELECT * FROM `LeaveRequest` WHERE id=?',[$id]);
            if(!$old||$old['isDeleted'])throw new AppError('신청을 찾을 수 없습니다.',404);
            if($action==='leave_cancel') {
                if(!canChangeOwnLeave($u,$old)) throw new AppError('아직 결재가 처리되지 않은 본인 신청만 취소할 수 있습니다.',409);
                checkLeaveReviewToken($old,$in);
                update('LeaveRequest',$id,['status'=>'CANCELLED','requestFingerprint'=>null,'updatedAt'=>now()]); history($id,$u,'CANCELLED',$old); return;
            }
            $stage=(string)($in['stage']??''); $s=STAGES[$stage]??throw new AppError('결재 단계가 올바르지 않습니다.');
            if(!canDecideStage($u,$stage)) throw new AppError('결재 권한이 없습니다.',403);
            if($stage==='team'&&!canDecideTeamLeave($u,$owner)) throw new AppError('담당 팀이 아니거나 본인 신청은 결재할 수 없습니다.',403);
            if($old['status']!==$s[1]) throw new AppError('이미 처리되었거나 현재 결재 단계가 아닙니다.',409);
            checkLeaveReviewToken($old,$in);
            $decision=$in['decision']??''; if(!in_array($decision,['APPROVE','REJECT'],true)) throw new AppError('결재 값을 확인해주세요.');
            if($decision==='APPROVE'){checkLeaveCalendar($old);reserve($owner,$old,$old['id'],true);}
            $approved=$decision==='APPROVE'; $data=['status'=>$approved?$s[2]:'REJECTED',$s[3].'Status'=>$approved?'APPROVED':'REJECTED',$s[3].'ApprovedAt'=>now(),$s[3].'ApprovedBy'=>$u['id'],'updatedAt'=>now()];
            if(!$approved) $data+=[$s[3].'RejectReason'=>required($in['reason']??'','반려 사유'),'requestFingerprint'=>null];
            update('LeaveRequest',$id,$data); history($id,$u,strtoupper($stage).'_'.($approved?'APPROVED':'REJECTED'),$old);
        });return [$action==='leave_cancel'?'leaves':'approvals','처리했습니다.',['stage'=>(string)($in['stage']??'team')]];
    }
    if($action==='employee_save') {
        $id=(string)($in['id']??''); $old=$id?one('SELECT * FROM `User` WHERE id=?',[$id]):null;
        if($id&&!$old) throw new AppError('직원을 찾을 수 없습니다.',404);
        $limited=$u['role']!=='ADMIN';
        if($limited){
            requireEmployeeManagement($u,$old);
            foreach(['role','leaveAccrual','annualLeave','annualLeaveOverride','leaveBalanceAdjustment','passwordHash','mustChangePassword'] as $key)if(array_key_exists($key,$in))throw new AppError('역할과 연차 설정은 관리자만 변경할 수 있습니다.',403);
            if($old&&(array_key_exists('password',$in)||array_key_exists('email',$in)))throw new AppError('계정 정보는 관리자만 변경할 수 있습니다.',403);
            $in['role']=$old['role']??'USER';
            $in['leaveAccrual']=$old&&$old['annualLeaveOverride']!==null?'MANUAL':'AUTOMATIC';
            $in['annualLeave']=$old['annualLeaveOverride']??15;
            if(!$old)$in['autoEmployeeId']='1';
        }
        $role=$in['role']??''; if(!is_string($role)||!isset(ROLES[$role])) throw new AppError('역할을 확인해주세요.');
        $accrual=$old?($in['leaveAccrual']??''):'AUTOMATIC'; if(!in_array($accrual,['AUTOMATIC','MANUAL'],true)) throw new AppError('연차 산정 방식을 확인해주세요.');
        if(!in_array($in['isActive']??'1',['0','1'],true))throw new AppError('재직 상태를 확인해주세요.');
        $data=['name'=>required($in['name']??'','이름',100),'department'=>required($in['department']??'','부서',100),'position'=>required($in['position']??'','직급',100),'joinDate'=>dateValue($in['joinDate']??'').' 00:00:00','role'=>$role,'annualLeaveOverride'=>$accrual==='MANUAL'?number($in['annualLeave']??'',0,366,'연차'):null,'isActive'=>($in['isActive']??'1')==='1'?1:0,'updatedAt'=>now()];
        $data['resignationDate']=null;
        if(!$data['isActive']){
            $data['resignationDate']=dateValue(required($in['resignationDate']??'','퇴사일',10));
            if($data['resignationDate']<substr($data['joinDate'],0,10))throw new AppError('퇴사일은 입사일보다 빠를 수 없습니다.');
            if($data['resignationDate']>(new DateTimeImmutable('now',new DateTimeZone('Asia/Seoul')))->format('Y-m-d'))throw new AppError('퇴사일은 오늘 또는 이전 날짜로 입력해주세요.');
        }
        if($limited){
            $impact=employeeChangeImpactToken($old,$data);
            if($impact!==''&&(!is_string($in['confirmEmployeeImpact']??null)||!hash_equals($impact,$in['confirmEmployeeImpact'])))throw new AppError('입사일 변경 또는 퇴사 처리의 영향을 확인한 뒤 저장해주세요.',409);
        }
        if(!$old){
            $login=transaction(function()use($in,$data){

                if(db()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')rows("SELECT id FROM `User` WHERE role='ADMIN' AND isActive=1 ORDER BY id FOR UPDATE");
                else sql("UPDATE `User` SET isActive=isActive WHERE role='ADMIN' AND isActive=1");
                $login=($in['autoEmployeeId']??'')==='1'?nextEmployeeLoginId():strtolower(required($in['email']??'','아이디',191));
                insert('User',$data+['email'=>$login,'passwordHash'=>'','annualLeave'=>15,'mustChangePassword'=>0,'createdAt'=>now()]);
                return $login;
            });
            return ['employees','직원을 추가했습니다. 아이디: '.$login];
        }
        else transaction(function()use($id,$data,$in,$u){
            if($id===finalApproverId()&&($data['role']!=='ADMIN'||!$data['isActive'])) throw new AppError('최종 결재자는 재직 중인 관리자여야 합니다. 먼저 최종 결재자 설정을 변경해주세요.');

            $suffix=db()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $admins=rows("SELECT id FROM `User` WHERE role='ADMIN' AND isActive=1 ORDER BY id".$suffix);
            if(count($admins)===1&&$admins[0]['id']===$id&&($data['role']!=='ADMIN'||!$data['isActive'])) throw new AppError('최소 한 명의 재직 중인 관리자가 필요합니다.');
            $locked=lockUser($id);requireEmployeeManagement($u,$locked);checkEmployeeReviewToken($locked,$in);
            update('User',$id,$data); if(!$data['isActive']) sql('DELETE FROM `Session` WHERE userId=?',[$id]);
        });
        return ['employees','직원 정보를 저장했습니다.'];
    }

    if($action==='employee_balance') {
        if(yearValue($_GET['year']??date('Y'))!==(int)date('Y')) throw new AppError('과거·미래 연도 조회에서는 잔여 일수를 조정할 수 없습니다. 올해 화면으로 이동해주세요.',409);
        transaction(function()use($in,$u){$owner=lockUser((string)($in['id']??''));$target=number($in['targetBalance']??'',0,366,'잔여 일수');if(abs($target*2-round($target*2))>0.0000001)throw new AppError('잔여 일수는 0.5일 단위로 입력해주세요.');$reason=required($in['reason']??'','조정 사유',200);$effective=dateValue($in['effectiveDate']??'');$b=balance($owner);$delta=$target-$b['remaining'];update('User',$owner['id'],['leaveBalanceAdjustment'=>(float)$owner['leaveBalanceAdjustment']+$delta,'leaveBalanceAdjustedAt'=>$effective.' 00:00:00','updatedAt'=>now()]);insert('LeaveBalanceAdjustment',['userId'=>$owner['id'],'actorId'=>$u['id'],'previousBalance'=>$b['remaining'],'targetBalance'=>$target,'adjustmentDelta'=>$delta,'reason'=>$reason,'effectiveDate'=>$effective.' 00:00:00','createdAt'=>now()]);});
        return ['employee','잔여 일수를 반영했습니다.',['id'=>(string)$in['id']]];
    }
    if(in_array($action,['holiday_add','holiday_delete'],true)) {
        transaction(function()use($action,$in){
            lockLeaveCalendar();
            if($action==='holiday_add'){
                $date=dateValue($in['date']??'');$name=required($in['name']??'','휴일 이름',100);
                if(one('SELECT id FROM `CompanyHoliday` WHERE date=?',[$date.' 00:00:00']))throw new AppError('이미 등록된 회사 휴일입니다.',409);
            }else{
                $holiday=one('SELECT * FROM `CompanyHoliday` WHERE id=?',[(string)($in['id']??'')]);
                if(!$holiday)throw new AppError('휴일을 찾을 수 없습니다. 새로고침해주세요.',404);
                $date=substr($holiday['date'],0,10);
            }
            $affected=holidayImpacts($date);
            if($affected)throw new AppError('해당 날짜에 대기·승인된 휴가 '.count($affected).'건이 있어 휴일을 변경할 수 없습니다. 아래 신청을 취소하거나 해당 날짜를 제외하도록 수정한 뒤 다시 시도해주세요.',409);
            if($action==='holiday_add')insert('CompanyHoliday',['date'=>$date.' 00:00:00','name'=>$name,'createdAt'=>now()]);
            else sql('DELETE FROM `CompanyHoliday` WHERE id=?',[$holiday['id']]);
        });
        return ['settings',$action==='holiday_add'?'휴일을 추가했습니다.':'휴일을 삭제했습니다.'];
    }
    if($action==='card_create') {
        $token=$in['registrationToken']??'';
        if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))throw new AppError('등록 화면을 새로고침한 뒤 다시 신청해주세요.');

        $id=substr(hash('sha256','card-create:'.$u['id'].':'.$token),0,32);
        $upload=null;
        try { $created=transaction(function()use($u,$in,$id,&$upload){
            lockUser($u['id']);
            if(one('SELECT id FROM `CardExpense` WHERE id=?',[$id]))return false;
            $data=cardInput($in)+['id'=>$id,'userId'=>$u['id'],'category'=>'','createdAt'=>now(),'updatedAt'=>now()];
            $upload=prepareReceipt($_FILES['receipt']??null);
            if($upload)$data=array_replace($data,$upload['data']);
            insert('CardExpense',$data);return true;
        }); }
        catch(Throwable $e){if($upload)@unlink($upload['path']);throw $e;}
        return ['cards',$created?'법인카드 사용 내역을 등록했습니다.':'이미 등록된 요청입니다. 기존 사용 내역을 확인해주세요.'];
    }
    if($action==='card_edit') {
        transaction(function()use($u,$in){

            lockUser($u['id']);$card=editableCard($u,(string)($in['id']??''));
            checkCardReviewToken($card,$in);
            $data=cardInput($in);
            if($card['receiptFilePath'])$data['hasReceipt']=1;
            update('CardExpense',$card['id'],$data+['updatedAt'=>now()]);
        });
        return ['cards','법인카드 사용 내역을 수정했습니다.'];
    }
    if($action==='card_receipt') {
        $upload=null;
        try {
            transaction(function()use($u,$in,&$upload){
                $id=(string)($in['id']??'');lockUser($u['id']);
                $card=one('SELECT * FROM `CardExpense` WHERE id=?',[$id]);
                if(!$card||$card['userId']!==$u['id']||$card['status']!=='PENDING')throw new AppError('본인의 검토 대기 내역만 첨부할 수 있습니다.',403);
                checkCardReviewToken($card,$in);
                $upload=prepareReceipt($_FILES['receipt']??null);
                if(!$upload)throw new AppError('증빙 파일을 선택해주세요.');
                if($card['receiptFilePath']){
                    $attachments=additionalCardReceipts($card);
                    $attachments[]=$upload['data'];
                    update('CardExpense',$id,['hasReceipt'=>1,'receiptAttachments'=>json_encode($attachments,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'updatedAt'=>now()]);
                }else update('CardExpense',$id,$upload['data']+['updatedAt'=>now()]);
            });
        }catch(Throwable $e){if($upload)@unlink($upload['path']);throw $e;}
        return ['cards','증빙을 추가했습니다. 기존 첨부 파일은 그대로 유지됩니다.'];
    }
    if($action==='card_cancel'||$action==='card_decide') {
        transaction(function()use($action,$u,$in){$id=(string)($in['id']??'');$card=one('SELECT * FROM `CardExpense` WHERE id=?',[$id]);if(!$card)throw new AppError('내역을 찾을 수 없습니다.',404);lockUser($card['userId']);$card=one('SELECT * FROM `CardExpense` WHERE id=?',[$id]);if($card['status']!=='PENDING')throw new AppError('이미 처리된 내역입니다.',409);
            if($action==='card_cancel'&&$card['userId']!==$u['id'])throw new AppError('본인 내역만 취소할 수 있습니다.',403);
            checkCardReviewToken($card,$in);
            if($action==='card_cancel'){$data=['status'=>'CANCELLED'];}
            else {if(!in_array($in['decision']??'',['APPROVE','REJECT'],true))throw new AppError('처리를 선택해주세요.');$reject=$in['decision']==='REJECT';$data=['status'=>$reject?'REJECTED':'APPROVED','decidedById'=>$u['id'],'decidedAt'=>now(),'decisionReason'=>$reject?required($in['reason']??'','반려 사유'):null];}
            update('CardExpense',$id,$data+['updatedAt'=>now()]);});return [$action==='card_cancel'?'cards':'admin-cards','처리했습니다.'];
    }
    throw new AppError('지원하지 않는 요청입니다.',404);
}
function prepareReceipt(?array $file): ?array {
    if(!$file||($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
    if(!is_int($file['error'])||$file['error']!==UPLOAD_ERR_OK||!is_string($file['tmp_name'])||!is_uploaded_file($file['tmp_name'])) throw new AppError('파일 업로드에 실패했습니다. 호스팅 업로드 제한을 확인해주세요.');
    if(filesize($file['tmp_name'])>10*1024*1024) throw new AppError('증빙은 10MiB 이하만 가능합니다.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'][$mime]??null;
    if(!$ext) throw new AppError('JPEG·PNG·WebP·PDF 파일만 첨부할 수 있습니다.');
    $dir=storage('receipts');if(!is_dir($dir))mkdir($dir,0700,true);$name=uid().'.'.$ext;$path=$dir.DIRECTORY_SEPARATOR.$name;
    if(!move_uploaded_file($file['tmp_name'],$path))throw new RuntimeException('Upload storage unavailable');
    return ['path'=>$path,'data'=>['hasReceipt'=>1,'receiptFileName'=>mb_substr(basename(str_replace('\\','/',(string)$file['name'])),0,240),'receiptFilePath'=>$name,'receiptMimeType'=>$mime]];
}
