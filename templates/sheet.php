<!doctype html><html lang="ko"><meta charset="utf-8"><link rel="stylesheet" href="assets/style.css"><script defer src="assets/events.js"></script><main class="panel"><a href="?page=employees">직원 목록</a>
<?php
if($page==='local-sheet')renderPage('leave-balances',$u);
else {
 echo '<h1>직원 명단</h1><table><tr><th>이름</th><th>부서</th><th>직급</th><th>입사일</th></tr>';
 foreach(rows('SELECT name,department,position,joinDate FROM User ORDER BY department,name') as $person){
 echo '<tr>';foreach($person as $cell)echo '<td>'.e($cell).'</td>';echo '</tr>';
 }
 echo '</table>';
}
?></main></html>
