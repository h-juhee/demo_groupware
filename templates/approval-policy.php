<?php
declare(strict_types=1);

function finalApproverId(): string { return (string)(config()['final_approver_id']??''); }
function isFinalApprover(array $u): bool { return $u['role']==='ADMIN' && $u['id']===finalApproverId(); }
function actingTeamDepartments(array $u): array {
    if(!in_array($u['role']??'',['MANAGER','DIRECTOR','GENERAL_MANAGER'],true)||!($u['isActive']??0))return [];
    $assignments=config()['acting_team_approvals']??[];
    return is_array($assignments)?array_keys(array_filter($assignments,fn($id)=>$id===$u['id'])):[];
}
function teamApprovalDepartments(array $u): array {
    if(!($u['isActive']??0)||in_array($u['id'],config()['team_approval_excluded_ids']??[],true))return [];
    $departments=actingTeamDepartments($u);
    if($u['role']==='TEAM_LEADER'){
        $assigned=(config()['acting_team_approvals']??[])[$u['department']]??null;
        if(!$assigned||$assigned===$u['id'])$departments[]=$u['department'];
    }
    return array_values(array_unique($departments));
}
function usesDirectFinalApproval(array $u): bool {
    return in_array($u['role'],['TEAM_LEADER','DIRECTOR','GENERAL_MANAGER'],true)||actingTeamDepartments($u)!==[];
}
function canDecideTeamLeave(array $reviewer,array $owner): bool {
    if($reviewer['id']===$owner['id'])return false;
    return in_array($owner['department'],teamApprovalDepartments($reviewer),true);
}
function stageLabel(string $stage): string { return $stage==='team'?'팀장':'관리자'; }
function canDecideStage(array $u,string $stage): bool { return $stage==='team'?(teamApprovalDepartments($u)!==[]):($stage==='ceo'&&isFinalApprover($u)); }
function canChangeOwnLeave(array $u,array $leave): bool {
    if($leave['userId']!==$u['id']||$leave['isDeleted'])return false;
    if($leave['status']==='PENDING_TEAM_LEADER')return true;

    if($leave['status']!=='PENDING_CEO'||$leave['teamLeaderStatus']!=='SKIPPED'||$leave['directorStatus']!=='SKIPPED'||$leave['ceoStatus']!=='PENDING')return false;
    foreach(['teamLeader','director','ceo'] as $prefix)if(!empty($leave[$prefix.'ApprovedBy'])||!empty($leave[$prefix.'ApprovedAt']))return false;
    return true;
}
function approverNames(string $stage,array $owner): string {
    static $cache=[];
    $key=$stage.':'.($owner['department']??'').':'.$owner['id'];
    if(isset($cache[$key]))return $cache[$key];
    $people=$stage==='team'
        ?array_values(array_filter(rows("SELECT * FROM `User` WHERE isActive=1 ORDER BY name"),fn($reviewer)=>canDecideTeamLeave($reviewer,$owner)))
        :rows("SELECT name FROM `User` WHERE id=? AND role='ADMIN' AND isActive=1",[finalApproverId()]);
    return $cache[$key]=$people?implode(', ',array_column($people,'name')).(count($people)>1?' 중 1명':''):'담당자 미지정 · 관리자에게 문의';
}
function leaveRoute(array $owner): string {
    if(isFinalApprover($owner))return '신청 즉시 승인';
    $final='최종 결재: '.approverNames('ceo',$owner);
    return usesDirectFinalApproval($owner)?$final:'팀장 결재: '.approverNames('team',$owner);
}
