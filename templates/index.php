<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/domain.php';
require __DIR__.'/actions.php';
require __DIR__.'/views.php';
require __DIR__.'/downloads.php';
require __DIR__.'/seed.php';
$u=null;$error=null;$content='';$attendanceRevision=null;$page=is_string($_GET['page']??null)?$_GET['page']:'dashboard';
$ajaxLogin=$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??null)==='login'&&($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='JUHEE-Login';
try {
    date_default_timezone_set(config()['timezone']??'Asia/Seoul');startSession();


    $invalidQuery=false;
    foreach($_GET as $key=>$value)if(!is_string($value)){unset($_GET[$key]);$invalidQuery=true;}
    if($invalidQuery){$u=currentUser();throw new AppError('주소의 요청 값을 확인해주세요.',400);}
        $u=currentUser();
        if($page==='attendance-revision'){
            header('Content-Type: application/json; charset=UTF-8');
            try{
                if($_SERVER['REQUEST_METHOD']!=='GET')throw new AppError('GET 요청만 허용됩니다.',405);
                if(!$u)throw new AppError('로그인이 필요합니다.',401);
                if($u['mustChangePassword'])throw new AppError('비밀번호를 먼저 변경해주세요.',403);
                echo json_encode(['revision'=>attendanceRevision($u,$_GET['scope']??'attendance')],JSON_THROW_ON_ERROR);
            }catch(AppError $ex){http_response_code($ex->status);echo json_encode(['error'=>$ex->getMessage()],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
            exit;
        }
        if($_SERVER['REQUEST_METHOD']==='POST') {
            try { checkCsrf(); }
            catch(AppError $ex) {
                if(!$ajaxLogin&&!$u&&($_POST['action']??null)==='login') {
                    $_SESSION['flash']='로그인 화면을 갱신했습니다. 데모 역할을 다시 선택해주세요.';
                    redirect('login');
                }
                throw $ex;
            }
            if(!is_string($_POST['action']??null))throw new AppError('요청을 확인해주세요.');
            if($_POST['action']==='login'){$u=null;$page='login';}
            $result=handleAction($_POST['action'],$u,$_POST);
            [$next,$message,$args]=array_pad(returnToFilteredList($result,$_POST['action'],$u,$_POST),3,[]);$_SESSION['flash']=$message;
            if($ajaxLogin){header('Content-Type: application/json; charset=UTF-8');echo json_encode(['redirect'=>url($next,$args)],JSON_THROW_ON_ERROR);exit;}
            redirect($next,$args);
        }
        if(!$u)$page='login';elseif($u['mustChangePassword'])$page='password';elseif(in_array($page,['login','password'],true))redirect();
        if($u&&$page==='admin-approvals'){adminView($u);redirect('admin-leaves');}
        if($u&&$page==='leave-preview'){
            header('Content-Type: application/json; charset=UTF-8');
            try{echo json_encode(leavePreview($u,$_GET),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
            catch(AppError $ex){http_response_code($ex->status);echo json_encode(['error'=>$ex->getMessage()],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
            exit;
        }
        if($u&&in_array($page,['directory','local-sheet'])){adminView($u);require __DIR__.'/sheet.php';exit;}
        if($u&&$page==='receipt')downloadReceipt($u,(string)($_GET['id']??''),isset($_GET['attachment'])?(string)$_GET['attachment']:null);
        if($u&&!$u['mustChangePassword']&&$page==='attendance-export')attendanceExport($u);
        if($u&&$page==='report')downloadReport($u,yearValue($_GET['year']??date('Y')));
        if($u&&!$u['mustChangePassword']&&$page==='monthly-leave-report')downloadMonthlyLeaveReport($u);
} catch(AppError $ex){$error=$ex->getMessage();http_response_code($ex->status);}
catch(PDOException $ex){$duplicate=$ex->getCode()==='23000';$error=$duplicate?'중복되거나 참조 중인 데이터입니다. 입력 내용을 확인해주세요.':'DB에 연결하거나 정보를 처리하지 못했습니다. 관리자에게 문의해주세요.';http_response_code($duplicate?409:503);error_log('JUHEE database error code: '.$ex->getCode());}
catch(Throwable $ex){$error='요청 처리에 실패했습니다. 관리자에게 문의해주세요.';http_response_code(500);error_log('JUHEE error: '.get_class($ex));}
if($ajaxLogin&&$error){header('Content-Type: application/json; charset=UTF-8');echo json_encode(['error'=>$error,'csrf'=>$_SESSION['csrf']??null],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
if(!$error&&$u){
    if(!$u['mustChangePassword']&&in_array($page,['dashboard','attendance','admin-attendance'],true)){
        try{$attendanceRevision=attendanceRevision($u,$page);}catch(Throwable $ex){$attendanceRevision=null;}
    }
    ob_start();try{renderPage($page,$u);$content=ob_get_clean();}catch(AppError $ex){ob_end_clean();$error=$ex->getMessage();http_response_code($ex->status);}catch(Throwable $ex){ob_end_clean();$error='화면을 불러오지 못했습니다. 관리자에게 문의해주세요.';http_response_code(500);error_log('JUHEE view error: '.get_class($ex));}
}

if($error&&$u) {ob_start();try{renderPage($u['mustChangePassword']?'password':$page,$u);$content=ob_get_clean();}catch(Throwable $ex){ob_end_clean();$content='<p><a href="'.e(url()).'">대시보드로 이동</a></p>';}}
$inlineLeaveError=$error&&$_SERVER['REQUEST_METHOD']==='POST'&&in_array($_POST['action']??'',['leave_create','leave_edit'],true)&&str_contains($content,'<!-- leave-submit-error -->');
if($inlineLeaveError)$content=str_replace('<!-- leave-submit-error -->','<div class="error" id="leave-submit-error" role="alert" tabindex="-1">'.e($error).'</div>',$content);
?><!doctype html>
<html lang="ko"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#2b4390"><meta name="apple-mobile-web-app-title" content="juhee's groupware"><title>juhee's groupware</title><link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/admin.css"><link rel="stylesheet" href="assets/icons.css"><link rel="stylesheet" href="assets/php.css?v=77"><link rel="stylesheet" href="assets/branding.css?v=3"><script src="assets/splash.js?v=3"></script><script src="assets/app.js?v=20" defer></script><script src="assets/events.js" defer></script></head><body>
<div class="app-splash" aria-hidden="true"><img src="assets/splash.svg" alt="" width="1200" height="1200" fetchpriority="high"></div>
<?php if($u): ?>
<div class="shell"><aside id="sidebar"><button type="button" id="menu-close" class="mobile-menu-close" aria-label="메뉴 닫기">×</button><div class="brand sidebar-brand"><img src="assets/logo.svg" alt="juhee's groupware"></div><nav aria-label="주 메뉴">
<?php
$menu=['dashboard'=>'대시보드'];
$menu+=['leaves'=>'내 연차','leave-calendar'=>'전사 휴가 일정'];
if(canViewSharedLeaveBalances($u))$menu['leave-balances']='직원 연차 현황';
$menu['cards']='법인카드 사용 등록';
$activePage=match($page){'leave-apply','leave-edit','history'=>'leaves','employee'=>'employees','leave-cancel','admin-history','admin-approvals'=>'admin-leaves','card-history','card-edit'=>'cards','admin-card-history'=>'admin-cards',default=>$page};
if($page==='approvals'&&$u['role']==='ADMIN')$activePage='admin-leaves';
if(canViewAdmin($u)&&$activePage==='admin-leaves')$activePage='employees';
foreach($menu as $p=>$label){
    if($p==='cards'&&!canUseCorporateCards($u)){echo '<a class="nav-disabled" role="link" aria-disabled="true">'.navIcon('card').e($label).'</a>';continue;}
    echo '<a class="'.($activePage===$p?'active':'').'" href="'.e(url($p)).'">'.navIcon(match($p){'dashboard'=>'dashboard','employees','leave-balances'=>'users','attendance'=>'clock','leaves','leave-calendar'=>'calendar','cards'=>'card','admin-attendance'=>'attendance','admin-cards'=>'card-review','admin-leaves'=>'leave-review','settings'=>'holiday',default=>'check'}).e($label).'</a>';
}
foreach(STAGES as $s=>$v)if($u['role']!=='ADMIN'&&canDecideStage($u,$s))echo '<a class="'.(($page==='approvals'&&($_GET['stage']??'team')===$s||$page==='team-processed'&&$s==='team')?'active':'').'" href="'.e(url('approvals',['stage'=>$s])).'">'.navIcon('check').e(stageLabel($s)).' 결재</a>';
if(canViewAdmin($u)){
    $adminMenu=['employees'=>'직원·연차','admin-cards'=>'법인카드 사용 관리','settings'=>'회사 휴일 관리','admin-attendance'=>'근태 관리'];
    echo '<details class="admin-nav"'.(isset($adminMenu[$activePage])?' open':'').'><summary>'.navIcon('settings').'<span>관리자 메뉴</span><svg class="admin-nav-chevron" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg></summary><div class="admin-nav-links">';
    foreach($adminMenu as $p=>$label){
        if($p==='admin-attendance'){echo '<a class="nav-disabled" role="link" aria-disabled="true">'.navIcon('attendance').e($label).'</a>';continue;}
        echo '<a class="'.($activePage===$p?'active':'').'"'.($activePage===$p?' aria-current="page"':'').' href="'.e(url($p)).'">'.navIcon(match($p){'employees'=>'users','admin-attendance'=>'attendance','admin-cards'=>'card-review','admin-leaves'=>'leave-review','settings'=>'holiday'}).e($label).'</a>';
    }
    echo '</div></details>';
}
echo '<a class="nav-disabled" role="link" aria-disabled="true">'.navIcon('clock').'출퇴근 기록</a>';
?></nav></aside><button type="button" id="menu-backdrop" class="mobile-menu-backdrop" aria-label="메뉴 닫기" hidden tabindex="-1"></button><main><header><button class="hamb" id="menu-toggle" aria-label="메뉴 열기" aria-controls="sidebar" aria-expanded="false">☰</button><div class="header-profile"><span class="header-avatar"><?=e(mb_substr($u['name'],0,1))?></span><div class="header-user"><strong><?=e($u['name'])?>님</strong><small><?=e($u['department'])?> · <?=e($u['position'])?></small></div><?php buttonForm('logout','로그아웃',[],'header-logout'); ?></div></header><section class="content<?= canViewAdmin($u)&&in_array($page,['employees','admin-leaves','approvals','admin-history','admin-approvals'],true)?' employee-hub':'' ?>">
<?php else: ?><div class="login"><?php if(isset($_SESSION['csrf'])){formStart('login',[],'login-form');}else{echo '<div class="login-panel">';} ?><div class="brand login-brand"><img src="assets/logo.svg" alt="juhee's groupware"></div><?php endif; ?>
<?php if($error&&!$inlineLeaveError): ?><div class="error" role="alert"><?=e($error)?></div><?php endif; ?>
<?php if(isset($_SESSION['flash'])): ?><?php if(!in_array($_SESSION['flash'],['로그인했습니다.','로그아웃했습니다.'],true)): ?><div class="notice" role="status"><?=e($_SESSION['flash'])?></div><?php endif;unset($_SESSION['flash']);endif; ?>
<?php if($attendanceRevision&&!$error): ?><div data-attendance-sync="<?=e(url('attendance-revision',['scope'=>$page]))?>" data-revision="<?=e($attendanceRevision)?>"><div class="notice" role="status" hidden>다른 기기에서 근태 기록이 변경되었습니다. 입력 내용을 저장한 뒤 새로고침해주세요.</div></div><?php endif; ?>
<?php if($u): echo $content; else: ?>
<?php if(isset($_SESSION['csrf'])){echo '<label>데모 역할<select name="email"><option value="staff">직원</option><option value="lead">팀장</option><option value="admin">최종 관리자</option><option value="finance">카드 관리자</option></select></label><small>새로고침하면 입력 내용과 첨부 파일이 초기화됩니다.</small><button type="submit">데모 로그인</button>';} ?>
<?php endif; ?>
<?php if($u): ?></section></main></div><?php else: ?><?php echo isset($_SESSION['csrf'])?'</form>':'</div>'; ?></div><?php endif; ?></body></html>
