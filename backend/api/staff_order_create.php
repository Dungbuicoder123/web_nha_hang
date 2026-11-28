<?php
session_start(); header('Content-Type: application/json; charset=utf-8');
function out($s,$d){http_response_code($s);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
if(empty($_SESSION['user']['id'])||!in_array(strtolower($_SESSION['user']['role']??''),['staff','admin'],true))out(403,['success'=>false,'message'=>'Không có quyền thực hiện.']);
require_once __DIR__.'/../config/database.php';
if($_SERVER['REQUEST_METHOD']!=='POST')out(405,['success'=>false,'message'=>'Phương thức không hợp lệ.']);
$d=json_decode(file_get_contents('php://input'),true)??[];$name=trim($d['name']??'');$phone=trim($d['phone']??'');$table=trim($d['table']??'');$items=$d['items']??[];
if($name===''||!preg_match('/^[0-9+\s().-]{8,20}$/',$phone)||$table===''||!is_array($items)||!count($items))out(422,['success'=>false,'message'=>'Nhập thông tin khách, bàn và chọn ít nhất một món.']);
try{$norm=[];$sum=0;$f=$pdo->prepare("SELECT id,name,price FROM foods WHERE id=? AND status='available'");
foreach($items as $x){$id=(int)($x['id']??0);$qty=(int)($x['quantity']??0);if($id<1||$qty<1||$qty>99)out(422,['success'=>false,'message'=>'Số lượng món không hợp lệ.']);$f->execute([$id]);$food=$f->fetch();if(!$food)out(422,['success'=>false,'message'=>'Có món không còn kinh doanh.']);$line=(float)$food['price']*$qty;$sum+=$line;$norm[]=[$food['id'],$food['name'],$food['price'],$qty,$line];}
$pdo->beginTransaction();$code='DH'.date('ymd').strtoupper(bin2hex(random_bytes(3)));
$i=$pdo->prepare("INSERT INTO orders (order_code,user_id,customer_name,customer_phone,service_location,subtotal,discount_amount,total_amount,payment_method,payment_status,order_status) VALUES (?,NULL,?,?,?, ?,0,?,'cod','unpaid','confirmed')");
$i->execute([$code,$name,$phone,'Phục vụ tại '.$table,$sum,$sum]);$oid=$pdo->lastInsertId();
$ii=$pdo->prepare("INSERT INTO order_items (order_id,food_id,food_name,unit_price,quantity,line_total) VALUES (?,?,?,?,?,?)");foreach($norm as $x)$ii->execute([$oid,...$x]);
$pay=$pdo->prepare("INSERT INTO payments (order_id,amount,method,status) VALUES (?,?,'cod','pending')");$pay->execute([$oid,$sum]);$pdo->commit();out(201,['success'=>true,'message'=>'Đã gửi món xuống bếp.','code'=>$code,'total'=>$sum]);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log($e);out(500,['success'=>false,'message'=>'Không thể tạo đơn gọi món.']);}
?>