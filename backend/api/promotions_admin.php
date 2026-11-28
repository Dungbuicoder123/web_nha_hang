<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user']['id'])) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Vui lòng đăng nhập.'], JSON_UNESCAPED_UNICODE); exit; }
if (($_SESSION['user']['role'] ?? '') !== 'admin') { http_response_code(403); echo json_encode(['success'=>false,'message'=>'Bạn không có quyền truy cập chức năng này.'], JSON_UNESCAPED_UNICODE); exit; }
require_once __DIR__ . '/../config/database.php';
function out($data, $code=200) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    try {
        $promos = $pdo->query("SELECT p.*, (SELECT COUNT(*) FROM promotion_usages pu WHERE pu.promotion_id=p.id) AS actual_used,
            (SELECT COUNT(*) FROM promotion_foods pf WHERE pf.promotion_id=p.id) AS food_count
            FROM promotions p ORDER BY p.created_at DESC, p.id DESC")->fetchAll();
        foreach ($promos as &$p) {
            $s = $pdo->prepare('SELECT food_id FROM promotion_foods WHERE promotion_id=?'); $s->execute([$p['id']]);
            $p['food_ids'] = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
        }
        unset($p);
        $foods = $pdo->query("SELECT id,name,price FROM foods WHERE status <> 'hidden' ORDER BY name")->fetchAll();
        $stats = $pdo->query("SELECT COUNT(*) total, SUM(status='active' AND end_date>=NOW() AND start_date<=NOW()) active,
            COALESCE(SUM(used_count),0) used FROM promotions")->fetch();
        $stats['discount_total'] = (float)$pdo->query('SELECT COALESCE(SUM(discount_amount),0) FROM promotion_usages')->fetchColumn();
        out(['success'=>true,'promotions'=>$promos,'foods'=>$foods,'stats'=>$stats]);
    } catch (Throwable $e) { out(['success'=>false,'message'=>'Không tải được dữ liệu ưu đãi: '.$e->getMessage()],500); }
}
if ($method !== 'POST') out(['success'=>false,'message'=>'Phương thức không được hỗ trợ.'],405);
$input = json_decode(file_get_contents('php://input'), true) ?: [];
if (!hash_equals($_SESSION['csrf_promotions'] ?? '', (string)($input['csrf'] ?? ''))) out(['success'=>false,'message'=>'Phiên làm việc không hợp lệ. Tải lại trang và thử lại.'],419);
$action = $input['action'] ?? '';
try {
    if ($action === 'save') {
        $id = (int)($input['id'] ?? 0);
        $name = trim((string)($input['name'] ?? ''));
        $code = strtoupper(trim((string)($input['code'] ?? '')));
        $description = trim((string)($input['description'] ?? ''));
        $type = $input['discount_type'] ?? 'percent';
        $value = (float)($input['discount_value'] ?? 0);
        $minimum = (float)($input['min_order_amount'] ?? 0);
        $maximum = ($input['max_discount'] ?? '') === '' ? null : (float)$input['max_discount'];
        $start = str_replace('T',' ',(string)($input['start_date'] ?? ''));
        $end = str_replace('T',' ',(string)($input['end_date'] ?? ''));
        $limit = ($input['usage_limit'] ?? '') === '' ? null : (int)$input['usage_limit'];
        $perUser = max(1,(int)($input['per_user_limit'] ?? 1));
        $status = ($input['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $foodIds = array_values(array_unique(array_filter(array_map('intval', $input['food_ids'] ?? []), fn($v)=>$v>0)));
        if ($name==='' || !preg_match('/^[A-Z0-9_-]{3,50}$/',$code)) out(['success'=>false,'message'=>'Tên ưu đãi không được để trống; mã chỉ gồm 3–50 ký tự A-Z, 0-9, dấu gạch ngang hoặc gạch dưới.'],422);
        if (!in_array($type,['percent','fixed','free_item'],true)) out(['success'=>false,'message'=>'Loại ưu đãi không hợp lệ.'],422);
        if ($value < 0 || $minimum < 0 || ($maximum !== null && $maximum < 0) || ($limit !== null && $limit < 1)) out(['success'=>false,'message'=>'Giá trị ưu đãi, đơn tối thiểu và giới hạn phải hợp lệ.'],422);
        if ($type==='percent' && $value>100) out(['success'=>false,'message'=>'Mức giảm phần trăm không được vượt quá 100%.'],422);
        if (!$start || !$end || strtotime($end) <= strtotime($start)) out(['success'=>false,'message'=>'Ngày kết thúc phải sau ngày bắt đầu.'],422);
        $dup=$pdo->prepare('SELECT id FROM promotions WHERE code=? AND id<>?'); $dup->execute([$code,$id]);
        if ($dup->fetch()) out(['success'=>false,'message'=>'Mã ưu đãi đã tồn tại. Vui lòng chọn mã khác.'],409);
        $pdo->beginTransaction();
        if ($id>0) {
            $q=$pdo->prepare('UPDATE promotions SET name=?,code=?,description=?,discount_type=?,discount_value=?,min_order_amount=?,max_discount=?,start_date=?,end_date=?,usage_limit=?,per_user_limit=?,status=? WHERE id=?');
            $q->execute([$name,$code,$description ?: null,$type,$value,$minimum,$maximum,$start,$end,$limit,$perUser,$status,$id]);
            if (!$q->rowCount()) { $chk=$pdo->prepare('SELECT id FROM promotions WHERE id=?');$chk->execute([$id]);if(!$chk->fetch()) throw new RuntimeException('Không tìm thấy ưu đãi cần sửa.'); }
        } else {
            $q=$pdo->prepare('INSERT INTO promotions(name,code,description,discount_type,discount_value,min_order_amount,max_discount,start_date,end_date,usage_limit,per_user_limit,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$name,$code,$description ?: null,$type,$value,$minimum,$maximum,$start,$end,$limit,$perUser,$status]); $id=(int)$pdo->lastInsertId();
        }
        $del=$pdo->prepare('DELETE FROM promotion_foods WHERE promotion_id=?');$del->execute([$id]);
        if ($foodIds) {
            $valid=$pdo->prepare('SELECT id FROM foods WHERE id=?'); $ins=$pdo->prepare('INSERT INTO promotion_foods(promotion_id,food_id) VALUES(?,?)');
            foreach($foodIds as $fid){$valid->execute([$fid]);if($valid->fetchColumn())$ins->execute([$id,$fid]);}
        }
        $pdo->commit(); out(['success'=>true,'message'=>'Đã lưu chương trình ưu đãi.']);
    }
    if ($action === 'toggle') {
        $id=(int)($input['id']??0);$status=($input['status']??'')==='active'?'active':'inactive';
        $q=$pdo->prepare('UPDATE promotions SET status=? WHERE id=?');$q->execute([$status,$id]);out(['success'=>true,'message'=>'Đã cập nhật trạng thái.']);
    }
    if ($action === 'delete') {
        $id=(int)($input['id']??0);$q=$pdo->prepare('SELECT COUNT(*) FROM promotion_usages WHERE promotion_id=?');$q->execute([$id]);
        if ((int)$q->fetchColumn()>0) { $pdo->prepare("UPDATE promotions SET status='inactive' WHERE id=?")->execute([$id]); out(['success'=>true,'message'=>'Ưu đãi đã có lịch sử sử dụng nên được chuyển sang ngừng hoạt động, không xóa dữ liệu lịch sử.']); }
        $pdo->prepare('DELETE FROM promotions WHERE id=?')->execute([$id]);out(['success'=>true,'message'=>'Đã xóa ưu đãi.']);
    }
    out(['success'=>false,'message'=>'Thao tác không hợp lệ.'],400);
} catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); out(['success'=>false,'message'=>'Có lỗi khi xử lý: '.$e->getMessage()],500); }
