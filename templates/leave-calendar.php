<?php
declare(strict_types=1);

function canViewLeaveCalendar(array $u): bool {
    return isset(ROLES[$u['role']??'']);
}
function personalLeaveTabs(array $u,string $page): void {
    $items=['leave-apply'=>'연차 신청','leaves'=>'신청 내역','history'=>'이력'];
    tabs($items,$page);
}
function canViewSharedLeaveBalances(array $u): bool {
    return in_array($u['role']??'',['TEAM_LEADER','DIRECTOR','ADMIN'],true);
}
function sharedLeaveBalances(array $u,array $input): array {
    if(!canViewSharedLeaveBalances($u))throw new AppError('조회 권한이 없습니다.',403);
    $department=$input['department']??$u['department'];$query=$input['q']??'';
    if(!is_string($department)||mb_strlen($department)>100||!is_string($query)||mb_strlen($query)>100)throw new AppError('검색 조건을 확인해주세요.');
    $query=trim($query);$departments=[''=>'전체 팀'];
    foreach(rows("SELECT DISTINCT department FROM `User` WHERE isActive=1 AND department<>'' ORDER BY department") as $row)$departments[$row['department']]=$row['department'];
    if($department!==''&&!isset($departments[$department]))$departments[$department]=$department;
    $where='isActive=1';$args=[];
    if($department!==''){$where.=' AND department=?';$args[]=$department;}
    $employees=[];
    foreach(rows('SELECT id,name,department,joinDate,annualLeaveOverride,leaveBalanceAdjustment,leaveBalanceAdjustedAt FROM `User` WHERE '.$where.' ORDER BY department,name,id',$args) as $employee){
        if($query!==''&&mb_stripos($employee['name'],$query)===false)continue;
        $b=balance($employee);
        $employees[]=['name'=>$employee['name'],'department'=>$employee['department'],'annual'=>$b['annual'],'used'=>$b['used'],'remaining'=>$b['remaining'],'pending'=>$b['pending'],'available'=>$b['available'],'period'=>leavePeriodLabel($b)];
    }
    return compact('department','query','departments','employees');
}
function renderSharedLeaveBalances(array $u): void {
    $data=sharedLeaveBalances($u,$_GET);
    echo '<div class="personal-leave-page leave-calendar-page">';title('직원 연차 현황');
    echo '<section class="panel"><div class="shared-balance-date">'.e(leaveToday()).' 기준</div><form method="get" class="filter leave-calendar-filter"><input type="hidden" name="page" value="leave-balances">';
    selectField('department','팀',$data['departments'],$data['department']);field('q','이름',$data['query'],'search','maxlength="100"');
    echo '<button class="primary">조회</button></form>';
    echo '<div class="tablewrap shared-balances-desktop" role="region" aria-label="직원 연차 현황" tabindex="0"><table class="shared-leave-balances"><thead><tr>';
    foreach(['팀','이름','산정 기간','발생','사용','잔여','결재 대기','추가 신청 가능'] as $label)echo '<th>'.e($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach($data['employees'] as $employee){
        echo '<tr><td>'.e($employee['department']).'</td><td>'.e($employee['name']).'</td><td>'.e($employee['period']).'</td>';
        foreach(['annual','used','remaining','pending','available'] as $key)echo '<td>'.($key==='remaining'?'<strong>':'').e($employee[$key]).'일'.($key==='remaining'?'</strong>':'').'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div><div class="shared-balances-mobile">';
    foreach($data['employees'] as $employee){
        echo '<article class="shared-balance-card"><h2>'.e($employee['name']).'</h2><span>'.e($employee['department']).'</span><dl class="shared-balance-key">';
        foreach(['remaining'=>'잔여 연차','available'=>'추가 신청 가능'] as $key=>$label)echo '<div><dt>'.$label.'</dt><dd>'.e($employee[$key]).'일</dd></div>';
        echo '</dl><dl class="shared-balance-detail">';
        foreach(['annual'=>'발생','used'=>'사용','pending'=>'결재 대기'] as $key=>$label)echo '<div><dt>'.$label.'</dt><dd>'.e($employee[$key]).'일</dd></div>';
        echo '</dl><p class="shared-balance-period">산정 기간: '.e($employee['period']).'</p></article>';
    }
    echo '</div>';if(!$data['employees'])echo '<p class="empty">조건에 맞는 직원이 없습니다.</p>';echo '</section></div>';
}
function leaveCalendarData(array $u,array $input): array {
    if(!canViewLeaveCalendar($u))throw new AppError('조회 권한이 없습니다.',403);
    $month=$input['month']??date('Y-m');
    if(!is_string($month)||!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$month))throw new AppError('조회 월을 확인해주세요.');
    $department=$input['department']??'';
    if(!is_string($department)||mb_strlen($department)>100)throw new AppError('팀을 확인해주세요.');
    $start=dateObject($month.'-01');$next=$start->modify('+1 month');
    $where="l.isDeleted=0 AND l.status='APPROVED' AND l.startDate<? AND l.endDate>=?";
    $args=[$next->format('Y-m-d').' 00:00:00',$start->format('Y-m-d').' 00:00:00'];
    if($department!==''){$where.=' AND u.department=?';$args[]=$department;}

    $leaves=[];
    foreach(rows("SELECT l.id,u.name,u.department,l.startDate,l.endDate,l.leaveType,u.joinDate,u.resignationDate FROM `LeaveRequest` l JOIN `User` u ON u.id=l.userId WHERE $where ORDER BY u.department,u.name,l.startDate,l.id",$args) as $leave){
        $from=max(substr($leave['startDate'],0,10),substr($leave['joinDate'],0,10));
        $to=empty($leave['resignationDate'])?substr($leave['endDate'],0,10):min(substr($leave['endDate'],0,10),substr($leave['resignationDate'],0,10));
        unset($leave['joinDate'],$leave['resignationDate']);
        if($from>$to||$to<$start->format('Y-m-d')||$from>=$next->format('Y-m-d'))continue;
        $leave['startDate']=$from.' 00:00:00';$leave['endDate']=$to.' 00:00:00';
        $leaves[]=$leave;
    }
    $holidays=[];
    foreach(rows('SELECT date,name FROM `CompanyHoliday` WHERE date>=? AND date<?',[$args[1],$args[0]]) as $holiday)$holidays[substr($holiday['date'],0,10)]=$holiday['name'];
    $days=[];
    for($day=$start;$day<$next;$day=$day->modify('+1 day')){
        $date=$day->format('Y-m-d');$events=[];
        if((int)$day->format('N')<6&&!isset($holidays[$date]))foreach($leaves as $leave){
            if(substr($leave['startDate'],0,10)<=$date&&substr($leave['endDate'],0,10)>=$date)$events[]=$leave;
        }
        $days[$date]=['weekday'=>(int)$day->format('w'),'holiday'=>$holidays[$date]??null,'events'=>$events];
    }
    $departments=[''=>'전체 팀'];
    foreach(rows("SELECT DISTINCT department FROM `User` WHERE department<>'' ORDER BY department") as $row)$departments[$row['department']]=$row['department'];
    if($department!==''&&!isset($departments[$department]))$departments[$department]=$department;
    return compact('month','department','start','next','days','departments','leaves');
}

function leaveCalendarWeeks(array $leaves,DateTimeImmutable $start,DateTimeImmutable $next): array {
    $weeks=[];$first=$start->modify('-'.$start->format('w').' days');
    usort($leaves,fn($a,$b)=>[$a['startDate'],$a['department'],$a['name'],$a['endDate']]<=>[$b['startDate'],$b['department'],$b['name'],$b['endDate']]);
    for($week=$first;$week<$next;$week=$week->modify('+7 days')){
        $end=$week->modify('+6 days');$lanes=[];
        foreach($leaves as $leave){
            $from=max(substr($leave['startDate'],0,10),$week->format('Y-m-d'));
            $to=min(substr($leave['endDate'],0,10),$end->format('Y-m-d'));
            if($from>$to)continue;
            $column=(int)$week->diff(dateObject($from))->days+1;$span=(int)dateObject($from)->diff(dateObject($to))->days+1;
            $lane=0;
            while(isset($lanes[$lane])&&array_filter($lanes[$lane],fn($event)=>$column<$event['column']+$event['span']&&$column+$span>$event['column']))$lane++;
            $lanes[$lane][]=['leave'=>$leave,'column'=>$column,'span'=>$span,'from'=>$from,'to'=>$to,'continuesBefore'=>substr($leave['startDate'],0,10)<$from,'continuesAfter'=>substr($leave['endDate'],0,10)>$to];
        }
        $weeks[]=['start'=>$week,'lanes'=>$lanes];
    }
    return $weeks;
}
function renderLeaveCalendarWeeks(array $leaves,DateTimeImmutable $start,DateTimeImmutable $next,array $days): void {
    echo '<div class="leave-calendar-scroll" role="region" aria-label="월간 휴가 달력" tabindex="0"><div class="leave-calendar-range-grid"><div class="leave-calendar-weekdays" aria-hidden="true">';
    foreach(['일','월','화','수','목','금','토'] as $label)echo '<span>'.$label.'</span>';
    echo '</div>';
    foreach(leaveCalendarWeeks($leaves,$start,$next) as $week){
        echo '<section class="leave-calendar-week" aria-label="'.e($week['start']->format('Y-m-d')).' 주"><div class="leave-calendar-dates">';
        for($i=0;$i<7;$i++){
            $date=$week['start']->modify('+'.$i.' days');$key=$date->format('Y-m-d');$outside=$date<$start||$date>=$next;
            echo '<div class="leave-calendar-date'.($outside?' outside-month':'').($key===leaveToday()?' is-today':'').($i===0||$i===6||isset($days[$key]['holiday'])?' is-holiday':'').'"><time datetime="'.e($key).'">'.e($date->format('j')).'</time>';
            if(isset($days[$key]['holiday']))echo '<small>'.e($days[$key]['holiday']).'</small>';
            echo '</div>';
        }
        echo '</div><div class="leave-calendar-lanes">';
        foreach($week['lanes'] as $lane){
            echo '<div class="leave-calendar-lane">';
            foreach($lane as $segment){
                $leave=$segment['leave'];$from=substr($leave['startDate'],0,10);$to=substr($leave['endDate'],0,10);
                $period=$from===$to?$from:$from.' ~ '.$to;
                echo '<article class="leave-calendar-range calendar-start-'.$segment['column'].' calendar-span-'.$segment['span'].($segment['continuesBefore']?' continues-before':'').($segment['continuesAfter']?' continues-after':'').'">';
                echo '<strong>'.e($leave['department'].' '.$leave['name']).'</strong><span>'.e(config()['calendar_leave_labels'][$leave['id']??'']??($leave['leaveType']==='SUMMER_ADVANCE'?'여름휴가':(LEAVE_TYPES[$leave['leaveType']]??'휴가'))).'</span><small>'.e($period).'</small></article>';
            }
            echo '</div>';
        }
        echo '</div></section>';
    }
    echo '</div></div>';
}
function renderLeaveCalendar(array $u): void {
    $data=leaveCalendarData($u,$_GET);
    extract($data,EXTR_SKIP);
    echo '<div class="personal-leave-page leave-calendar-page">';title('전사 휴가 일정');
    echo '<section class="panel"><div class="leave-calendar-toolbar"><div class="leave-calendar-heading">';
    if($month>'2000-01')echo '<a class="secondary" aria-label="이전 달" href="'.e(url('leave-calendar',['month'=>$start->modify('-1 month')->format('Y-m'),'department'=>$department])).'">← 이전 달</a>';
    echo '<h3>'.e($start->format('Y년 n월')).'</h3>';
    if($month<'2099-12')echo '<a class="secondary" aria-label="다음 달" href="'.e(url('leave-calendar',['month'=>$next->format('Y-m'),'department'=>$department])).'">다음 달 →</a>';
    echo '</div><form method="get" class="filter leave-calendar-filter calendar-team-filter"><input type="hidden" name="page" value="leave-calendar"><input type="hidden" name="month" value="'.e($month).'">';
    echo '<select name="department" aria-label="팀">';
    foreach($departments as $value=>$label)echo '<option value="'.e($value).'"'.((string)$value===$department?' selected':'').'>'.e($label).'</option>';
    echo '</select><button class="primary">조회</button></form></div>';
    renderLeaveCalendarWeeks($leaves,$start,$next,$days);
    echo '<div class="leave-calendar-mobile-list" aria-label="월간 휴가 일정">';
    $mobileLeaves=$leaves;
    usort($mobileLeaves,fn($a,$b)=>[$a['startDate'],$a['department'],$a['name']]<=>[$b['startDate'],$b['department'],$b['name']]);
    foreach($mobileLeaves as $leave){
        $from=substr($leave['startDate'],0,10);$to=substr($leave['endDate'],0,10);
        $label=config()['calendar_leave_labels'][$leave['id']??'']??($leave['leaveType']==='SUMMER_ADVANCE'?'여름휴가':(LEAVE_TYPES[$leave['leaveType']]??'휴가'));
        echo '<article class="leave-calendar-mobile-event"><strong>'.e($leave['department'].' '.$leave['name']).'</strong><span>'.e($label).'</span><small>'.e($from===$to?$from:$from.' ~ '.$to).'</small></article>';
    }
    echo '</div>';
    if(!$leaves)echo '<p class="empty">승인된 휴가 일정이 없습니다.</p>';
    echo '</section></div>';
}
