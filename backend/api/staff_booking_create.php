<?php
session_start(); header('Content-Type: application/json; charset=utf-8');
function out($s,$d){http_response_code($s);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
if(empty($_SESSION['user']['id'])||!in_array(strtolower($_SESSION['user']['role']??''),['staff','admin'],true))out(403,['success'=>false,'message'=>'Không có quyền thực hiện.']);
require_once __DIR__.'/../config/database.php';
if($_SERVER['REQUEST_METHOD']!=='POST')out(405,['success'=>false,'message'=>'Phương thức không hợp lệ.']);
$d=json_decode(file_get_contents('php://input'),true)??[];
$name=trim($d['name']??'');$phone=trim($d['phone']??'');$date=$d['date']??'';$time=$d['time']??'';$guests=(int)($d['guests']??0);$tableCode=trim($d['table']??'');$note=trim($d['note']??'');
if($name===''||!preg_match('/^[0-9+ .()-]{9,15}$/',$phone)||$guests<1||$guests>20||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$time)||$tableCode==='')out(422,['success'=>false,'message'=>'Vui lòng kiểm tra thông tin khách, ngày giờ, số người và bàn.']);
try{$pdo->beginTransaction();$q=$pdo->prepare("SELECT id,table_code,area,capacity,status FROM restaurant_tables WHERE table_code=? FOR UPDATE");$q->execute([$tableCode]);$t=$q->fetch();
if(!$t||$t['status']!=='available'||$t['capacity']<$guests){$pdo->rollBack();out(409,['success'=>false,'message'=>'Bàn không khả dụng hoặc không đủ chỗ.']);}
$c=$pdo->prepare("SELECT COUNT(*) FROM bookings WHERE table_id=? AND status IN ('pending_deposit','confirmed','seated') AND ABS(TIMESTAMPDIFF(SECOND,TIMESTAMP(booking_date,booking_time),TIMESTAMP(?,?)))<7200");$c->execute([$t['id'],$date,$time.':00']);
if($c->fetchColumn()>0){$pdo->rollBack();out(409,['success'=>false,'message'=>'Bàn đã có lượt đặt gần khung giờ này.']);}
$code='BK'.date('ymd').strtoupper(bin2hex(random_bytes(2)));
$i=$pdo->prepare("INSERT INTO bookings (booking_code,user_id,table_id,customer_name,customer_phone,booking_date,booking_time,guest_count,area,table_label,note,deposit_amount,deposit_status,status) VALUES (?,NULL,?,?,?,?,?,?,?,?,?,0,'unpaid','confirmed')");
$i->execute([$code,$t['id'],$name,$phone,$date,$time.':00',$guests,$t['area'],$tableCode,$note?:null]);$id=$pdo->lastInsertId();$pdo->commit();out(201,['success'=>true,'message'=>'Đã tạo lượt đặt bàn tại quầy.','code'=>$code,'id'=>$id]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log($e);out(500,['success'=>false,'message'=>'Không thể lưu đặt bàn.']);}
?>