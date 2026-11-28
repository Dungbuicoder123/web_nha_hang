<?php
ini_set('session.gc_maxlifetime', '2592000');
session_start();
header('Content-Type: application/json; charset=utf-8');
function result($data, $code=200){ http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['user']['id'])) result(['success'=>false,'message'=>'Vui lòng đăng nhập.'],401);
if (($_SESSION['user']['role'] ?? '') !== 'admin') result(['success'=>false,'message'=>'Bạn không có quyền truy cập.'],403);
require_once __DIR__.'/../config/database.php';
if (empty($_SESSION['csrf_foods'])) $_SESSION['csrf_foods']=bin2hex(random_bytes(32));
$m=$_SERVER['REQUEST_METHOD'];
try {
 if($m==='GET'){
  $foods=$pdo->query("SELECT f.id,f.category_id,f.name,f.slug,f.description,f.price,f.image_path,f.is_featured,f.status,c.name category FROM foods f LEFT JOIN categories c ON c.id=f.category_id ORDER BY f.id DESC")->fetchAll();
  $cats=$pdo->query("SELECT id,name FROM categories WHERE status='active' ORDER BY name")->fetchAll();
  result(['success'=>true,'foods'=>$foods,'categories'=>$cats,'csrf'=>$_SESSION['csrf_foods']]);
 }
 if($m!=='POST') result(['success'=>false,'message'=>'Phương thức không hợp lệ.'],405);
 $isUpload = !empty($_POST['action']) && $_POST['action']==='upload_image';
 $in = $isUpload ? $_POST : (json_decode(file_get_contents('php://input'),true) ?: []);
 if(!hash_equals($_SESSION['csrf_foods'],(string)($in['csrf']??''))) result(['success'=>false,'message'=>'Phiên làm việc hết hạn. Hãy tải lại trang.'],419);
 $action=$in['action']??'';
 if($action==='upload_image'){
  if(!isset($_FILES['food_image']) || $_FILES['food_image']['error']!==UPLOAD_ERR_OK) result(['success'=>false,'message'=>'Vui lòng chọn ảnh hợp lệ để tải lên.'],400);
  $file=$_FILES['food_image'];
  if($file['size']>5*1024*1024) result(['success'=>false,'message'=>'Ảnh không được vượt quá 5 MB.'],422);
  if(!is_uploaded_file($file['tmp_name'])) result(['success'=>false,'message'=>'Tệp tải lên không hợp lệ.'],400);
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
  $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if(!isset($extensions[$mime])) result(['success'=>false,'message'=>'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.'],422);
  $webRoot=dirname(__DIR__,2); $uploadDir=$webRoot.'/uploads/foods';
  if(!is_dir($uploadDir) && !@mkdir($uploadDir,0755,true) && !is_dir($uploadDir)) result(['success'=>false,'message'=>'Không thể tạo thư mục uploads/foods.'],500);
  if(!is_writable($uploadDir)) result(['success'=>false,'message'=>'PHP không có quyền ghi vào thư mục uploads/foods.'],500);
  $filename='food_'.date('Ymd_His').'_'.bin2hex(random_bytes(8)).'.'.$extensions[$mime];
  if(!move_uploaded_file($file['tmp_name'],$uploadDir.'/'.$filename)) result(['success'=>false,'message'=>'Không thể lưu ảnh. Kiểm tra quyền ghi thư mục uploads/foods.'],500);
  result(['success'=>true,'message'=>'Đã tải ảnh lên.','image_path'=>'uploads/foods/'.$filename]);
 }
 if($action==='save'){
  $id=(int)($in['id']??0); $name=trim((string)($in['name']??'')); $price=(float)($in['price']??-1);
  $cat=($in['category_id']??'')===''?null:(int)$in['category_id'];
  $desc=trim((string)($in['description']??'')); $image=trim((string)($in['image_path']??'')); 
  $status=$in['status']??'available'; $featured=!empty($in['is_featured'])?1:0;
  if($name===''||$price<0) result(['success'=>false,'message'=>'Tên món và giá hợp lệ là bắt buộc.'],422);
  if(!in_array($status,['available','sold_out','hidden'],true)) result(['success'=>false,'message'=>'Trạng thái không hợp lệ.'],422);
  $slug=trim((string)($in['slug']??'')); if($slug===''){$slug=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name);$slug=strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','-',$slug),'-'));}
  if($id){$q=$pdo->prepare('UPDATE foods SET category_id=?,name=?,slug=?,description=?,price=?,image_path=?,is_featured=?,status=? WHERE id=?');$q->execute([$cat,$name,$slug,$desc?:null,$price,$image?:null,$featured,$status,$id]);}
  else{$q=$pdo->prepare('INSERT INTO foods(category_id,name,slug,description,price,image_path,is_featured,status) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$cat,$name,$slug,$desc?:null,$price,$image?:null,$featured,$status]);}
  result(['success'=>true,'message'=>'Đã lưu món ăn.']);
 }
 if($action==='delete'){
  $id=(int)($in['id']??0); $q=$pdo->prepare("UPDATE foods SET status='hidden' WHERE id=?");$q->execute([$id]);
  result(['success'=>true,'message'=>'Đã ẩn món ăn khỏi thực đơn.']);
 }
 result(['success'=>false,'message'=>'Thao tác không hợp lệ.'],400);
} catch(Throwable $e){result(['success'=>false,'message'=>'Lỗi xử lý dữ liệu món ăn: '.$e->getMessage()],500);}
