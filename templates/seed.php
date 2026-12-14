<?php
date_default_timezone_set('Asia/Seoul');
db()->exec('PRAGMA foreign_keys=ON');
if(scalar("SELECT count(*) FROM sqlite_master WHERE name='User'"))return;
transaction(function(){
 db()->exec(file_get_contents(__DIR__.'/schema.sql'));
 foreach(['03-01'=>'삼일절','05-05'=>'어린이날','08-15'=>'광복절','10-09'=>'한글날','12-25'=>'성탄절'] as $d=>$name)insert('CompanyHoliday',['date'=>date('Y-').$d.' 00:00:00','name'=>$name,'createdAt'=>now()]);
 $names=explode(' ','한지온 윤서후 강다온 백은율 송채린 안이현 이하람 조유하 남하진 정세온 유라희 하윤결 도지율 오여름 이서안 노이솔 차수빈 전가온 문시우 진예린 권다인 신해온 송은호 류주원');
 $teams=['의료기획팀','병원지원팀','콘텐츠팀','서비스개발팀'];
 $people=[];
 foreach($names as $i=>$name){
   $id=['admin','lead','staff','finance'][$i]??'juhee'.sprintf('%03d',$i+1);
   $role=$i===0||$i===3?'ADMIN':($i%6===1?'TEAM_LEADER':'USER');
   $people[$i]=['id'=>$id,'name'=>$name,'department'=>$teams[intdiv($i,6)],'role'=>$role,'position'=>$role==='ADMIN'?'실장':($role==='TEAM_LEADER'?'팀장':['대리','사원','과장'][$i%3]),'email'=>$id,'passwordHash'=>'','mustChangePassword'=>0,'joinDate'=>date('Y-m-d',strtotime('-'.(26+$i*2).' months')),'createdAt'=>now(),'updatedAt'=>now()];
   insert('User',$people[$i]);
 }
 foreach($people as $i=>$person){
   $id=$person['id'];
   $lead=$people[intdiv($i,6)*6+1]['id'];
   $direct=$person['role']!=='USER';
   $days=[];
   foreach([-51,-26,-8,4,17] as $j=>$offset){
     $day=date('Y-m-d',strtotime(($offset+$i%7).' days'));
     while(!leaveDays($day,$day,'ANNUAL'))$day=date('Y-m-d',strtotime($day.' +1 day'));
     $status=($j===4&&$person['role']!=='ADMIN')?($direct?'PENDING_CEO':'PENDING_TEAM_LEADER'):($j===1&&$i%4===2?'REJECTED':'APPROVED');
     $half=($i+$j)%3===1;
     $stamp=date('Y-m-d 01:00:00',strtotime($day.' -28 days'));
     $row=['userId'=>$id,'startDate'=>$day.' 00:00:00','endDate'=>$day.' 00:00:00','directorStatus'=>'SKIPPED','days'=>$half?0.5:1,'leaveType'=>$half?'PM_HALF':'ANNUAL','reason'=>['가족 여행','이사 준비','건강 검진','가족 행사','개인 일정'][($i+$j)%5],'status'=>$status,'createdAt'=>$stamp,'updatedAt'=>$stamp];
     if($direct)$row['teamLeaderStatus']='SKIPPED';
     if(!$direct&&$status!=='PENDING_TEAM_LEADER')$row+=['teamLeaderStatus'=>$status,'teamLeaderRejectReason'=>$status==='REJECTED'?'교육 일정과 중복':null,'teamLeaderApprovedBy'=>$lead,'teamLeaderApprovedAt'=>$stamp];
     if($direct&&in_array($status,['APPROVED','REJECTED']))$row+=['ceoStatus'=>$status,'ceoApprovedBy'=>'admin','ceoApprovedAt'=>$stamp,'ceoRejectReason'=>$status==='REJECTED'?'병원 교육 일정과 중복되어 일정 조정 필요':null];
     $key=insert('LeaveRequest',$row);
     $row['id']=$key;
     insert('LeaveHistory',['leaveRequestId'=>$key,'userId'=>$id,'actorId'=>$id,'action'=>'CREATED','createdAt'=>$stamp,'afterData'=>json_encode($row)]);
     foreach(['teamLeader'=>$lead,'ceo'=>'admin'] as $stage=>$actor){
       $decision=$row[$stage.'Status']??'PENDING';
       if(!in_array($decision,['APPROVED','REJECTED']))continue;
       insert('LeaveHistory',['leaveRequestId'=>$key,'userId'=>$id,'actorId'=>$actor,'action'=>($stage==='ceo'?'CEO_':'TEAM_').$decision,'createdAt'=>date('Y-m-d H:i:s',strtotime($stamp)+($stage==='ceo'?7200:3600)),'afterData'=>json_encode($row)]);
     }
     if($status==='APPROVED')$days[]=$day;
   }
   for($n=1;$n<=35;$n++){
     $day=date('Y-m-d',strtotime("-$n days"));
     if(!leaveDays($day,$day,'ANNUAL')||in_array($day,$days))continue;
     insert('AttendanceDay',['userId'=>$id,'workDate'=>$day,'checkIn'=>"$day 00:00:00",'checkOut'=>"$day 09:15:00",'version'=>1,'updatedAt'=>now()]);
   }
 }
 $expenses=[['모아빛프린트','진료 안내 리플릿 인쇄',158000],['초록마루식탁','병원 예약 서비스 기획 회의 식대',64000],['다온픽셀','건강검진 콘텐츠 일러스트 구매',89000],['라온문구공방','교육용 명찰 및 파일 구입',32700],['온새벽운송','의료기관 홍보물 배송',18400],['누리담스튜디오','의료진 인터뷰 촬영 공간 대여',214000]];
 for($i=0;$i<32;$i++){
   [$merchant,$purpose,$amount]=$expenses[$i%6];
   $day=date('Y-m-d',strtotime('-'.($i+1).' days'));
   insert('CardExpense',['userId'=>$i%3?'admin':'finance','merchant'=>$merchant,'purpose'=>$purpose,'category'=>'','amount'=>$amount+intdiv($i,6)*1200,'usedAt'=>$day.' 00:00:00','status'=>$i<9?'PENDING':'APPROVED','decidedById'=>$i<9?null:'admin','decidedAt'=>$i<9?null:$day.' 08:00:00','createdAt'=>"$day 04:00:00",'updatedAt'=>"$day 04:00:00"]);
 }
});
