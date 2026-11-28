<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
if (empty($_SESSION['user']['id'])) { header('Location: ../login.php'); exit; }
if (($_SESSION['user']['role'] ?? '') !== 'admin') { http_response_code(403); echo 'Bạn không có quyền truy cập trang quản trị.'; exit; }
if (empty($_SESSION['csrf_promotions'])) $_SESSION['csrf_promotions'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_promotions'];
?>
<!DOCTYPE html>
<html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Quản lý ưu đãi - The Riverside</title><link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/pages/admin_promotions.css">
</head>
<body class="admin-body"><div class="admin-layout">
<aside class="sidebar">
<a class="logo" href="dashboard.html">The Riverside<small>ADMIN</small></a>
<a href="dashboard.html">🏠 Dashboard</a>
<a href="foods.php">🍽 Món ăn</a>
<a href="orders.html">🧾 Đơn hàng</a>
<a href="promotions.php" class="active" aria-current="page">🎟 Ưu đãi</a>
<a href="bookings.html">🪑 Đặt bàn</a>
<a href="floorplan.html">🗺 Sơ đồ bàn</a>
<a href="customers.html">👥 Khách hàng</a>
<a href="staff.html">👨‍💼 Nhân viên</a>
<a href="reports.html">📊 Báo cáo thống kê</a>
<a href="../index.html">↩ Về website</a>
<a href="../logout.php">🚪 Đăng xuất</a>
</aside>
<main class="admin-main"><header class="admin-top"><b>Quản lý ưu đãi</b><span>🎟 &nbsp; Admin</span></header><section class="admin-content">
<div class="admin-title"><div><h1>Quản lý ưu đãi</h1><p style="color:var(--muted);margin-top:6px">Tạo mã giảm giá, thiết lập điều kiện và theo dõi lượt sử dụng.</p></div><button class="promo-btn primary" id="addPromo">＋ Thêm ưu đãi</button></div>
<div id="message" class="promo-message"></div>
<div class="promo-kpis"><div class="promo-kpi"><span>Tổng chương trình</span><strong id="statTotal">—</strong></div><div class="promo-kpi"><span>Đang hoạt động</span><strong id="statActive">—</strong></div><div class="promo-kpi"><span>Lượt sử dụng</span><strong id="statUsed">—</strong></div><div class="promo-kpi"><span>Tổng tiền đã giảm</span><strong id="statDiscount">—</strong></div></div>
<div class="panel"><div class="promo-toolbar"><input class="input promo-search" id="searchPromo" placeholder="Tìm theo tên hoặc mã ưu đãi..."><select class="select" id="filterStatus" style="max-width:190px"><option value="all">Tất cả trạng thái</option><option value="active">Đang bật</option><option value="inactive">Đã tắt</option></select></div><div class="table-wrap"><table class="promo-table"><thead><tr><th>Chương trình</th><th>Mã ưu đãi</th><th>Loại</th><th>Giá trị</th><th>Thời hạn</th><th>Lượt dùng</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody id="promoRows"><tr><td colspan="8" class="promo-empty">Đang tải dữ liệu...</td></tr></tbody></table></div></div>
</section></main></div>
<div class="promo-modal" id="promoModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle"><div class="promo-dialog"><div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px"><h2 id="modalTitle" style="font:26px Georgia,serif;color:var(--brown)">Thêm ưu đãi</h2><button class="promo-btn secondary" id="closeModal" type="button">✕ Đóng</button></div>
<form id="promoForm"><input type="hidden" id="promoId"><div class="promo-form-grid">
<div class="promo-field"><label for="promoName">Tên chương trình *</label><input id="promoName" required maxlength="150" placeholder="Ví dụ: Ưu đãi khách hàng mới"></div>
<div class="promo-field"><label for="promoCode">Mã ưu đãi *</label><input id="promoCode" required maxlength="50" pattern="[A-Za-z0-9_-]{3,50}" placeholder="WELCOME10"><div class="promo-help">3–50 ký tự, không dấu, không khoảng trắng.</div></div>
<div class="promo-field"><label for="discountType">Loại ưu đãi *</label><select id="discountType"><option value="percent">Giảm theo phần trăm (%)</option><option value="fixed">Giảm số tiền cố định (đ)</option><option value="free_item">Tặng món ăn</option></select></div>
<div class="promo-field"><label for="discountValue">Giá trị *</label><input id="discountValue" type="number" min="0" step="0.01" value="10" required><div class="promo-help" id="valueHelp">Nhập phần trăm giảm, tối đa 100.</div></div>
<div class="promo-field"><label for="minAmount">Đơn hàng tối thiểu (đ)</label><input id="minAmount" type="number" min="0" step="1000" value="0"></div>
<div class="promo-field"><label for="maxDiscount">Giảm tối đa (đ)</label><input id="maxDiscount" type="number" min="0" step="1000" placeholder="Để trống nếu không giới hạn"></div>
<div class="promo-field"><label for="startDate">Bắt đầu *</label><input id="startDate" type="datetime-local" required></div>
<div class="promo-field"><label for="endDate">Kết thúc *</label><input id="endDate" type="datetime-local" required></div>
<div class="promo-field"><label for="usageLimit">Tổng lượt sử dụng</label><input id="usageLimit" type="number" min="1" step="1" placeholder="Để trống nếu không giới hạn"></div>
<div class="promo-field"><label for="perUserLimit">Lượt tối đa mỗi khách</label><input id="perUserLimit" type="number" min="1" step="1" value="1" required></div>
<div class="promo-field"><label for="promoStatus">Trạng thái</label><select id="promoStatus"><option value="active">Bật</option><option value="inactive">Tắt</option></select></div>
<div class="promo-field full"><label>Áp dụng cho món ăn</label><div class="promo-foods" id="foodChoices"><span style="color:var(--muted)">Đang tải danh sách món...</span></div><div class="promo-help">Không chọn món nào = áp dụng toàn bộ món ăn. Nếu chọn, chỉ áp dụng cho các món được chọn.</div></div>
<div class="promo-field full"><label for="promoDescription">Mô tả</label><textarea id="promoDescription" maxlength="2000" placeholder="Điều kiện hoặc nội dung chương trình..."></textarea></div>
</div><div style="display:flex;justify-content:flex-end;gap:10px;margin-top:22px"><button class="promo-btn secondary" type="button" id="cancelModal">Hủy</button><button class="promo-btn primary" id="savePromo" type="submit">Lưu ưu đãi</button></div></form></div></div>
<script>
const CSRF = <?=json_encode($csrf)?>;
const API = '../backend/api/promotions_admin.php';
let promotions=[], foods=[];
const $=id=>document.getElementById(id);
const money=n=>new Intl.NumberFormat('vi-VN',{style:'currency',currency:'VND',maximumFractionDigits:0}).format(Number(n||0));
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function notify(msg,ok=true){$('message').textContent=msg;$('message').className='promo-message show '+(ok?'ok':'err');window.scrollTo({top:0,behavior:'smooth'});}
async function request(url,opts={}){const r=await fetch(url,opts);const j=await r.json();if(!r.ok||!j.success)throw new Error(j.message||'Có lỗi xảy ra.');return j;}
function typeLabel(t){return t==='percent'?'Phần trăm':t==='fixed'?'Giảm tiền':'Tặng món';}
function valueLabel(p){return p.discount_type==='percent'?`${Number(p.discount_value)}%`:p.discount_type==='fixed'?money(p.discount_value):'Tặng món';}
function dateLabel(s){return new Date(String(s).replace(' ','T')).toLocaleString('vi-VN',{dateStyle:'short',timeStyle:'short'});}
function render(){const q=$('searchPromo').value.toLowerCase(),f=$('filterStatus').value;const rows=promotions.filter(p=>(f==='all'||p.status===f)&&(`${p.name} ${p.code}`.toLowerCase().includes(q)));$('promoRows').innerHTML=rows.length?rows.map(p=>`<tr><td><b>${esc(p.name)}</b><div style="font-size:12px;color:var(--muted)">${esc(p.description||'')}</div></td><td><span class="promo-code">${esc(p.code)}</span></td><td>${typeLabel(p.discount_type)}</td><td>${valueLabel(p)}${p.max_discount?`<div style="font-size:12px;color:var(--muted)">Tối đa ${money(p.max_discount)}</div>`:''}</td><td style="white-space:nowrap">${dateLabel(p.start_date)}<br>đến ${dateLabel(p.end_date)}</td><td>${Number(p.actual_used||0)} / ${p.usage_limit===null?'∞':Number(p.usage_limit)}</td><td><span class="promo-state ${p.status==='active'?'on':'off'}">${p.status==='active'?'Đang bật':'Đã tắt'}</span></td><td><div class="promo-actions"><button class="promo-btn secondary" onclick="editPromo(${p.id})">Sửa</button><button class="promo-btn secondary" onclick="togglePromo(${p.id},'${p.status==='active'?'inactive':'active'}')">${p.status==='active'?'Tắt':'Bật'}</button><button class="promo-btn danger" onclick="deletePromo(${p.id})">Xóa</button></div></td></tr>`).join(''):'<tr><td colspan="8" class="promo-empty">Chưa có chương trình ưu đãi phù hợp.</td></tr>';}
function renderStats(s){$('statTotal').textContent=s.total||0;$('statActive').textContent=s.active||0;$('statUsed').textContent=s.used||0;$('statDiscount').textContent=money(s.discount_total);}
function renderFoods(selected=[]){$('foodChoices').innerHTML=foods.length?foods.map(f=>`<label><input type="checkbox" value="${f.id}" ${selected.includes(Number(f.id))?'checked':''}> ${esc(f.name)} <small style="color:var(--muted)">(${money(f.price)})</small></label>`).join(''):'<span>Chưa có món ăn.</span>';}
async function load(){try{const d=await request(API);promotions=d.promotions;foods=d.foods;renderStats(d.stats);render();renderFoods();}catch(e){notify(e.message,false);$('promoRows').innerHTML='<tr><td colspan="8" class="promo-empty">Không tải được dữ liệu.</td></tr>';}}
function openModal(p=null){$('promoForm').reset();$('promoId').value=p?.id||'';$('modalTitle').textContent=p?'Chỉnh sửa ưu đãi':'Thêm ưu đãi';$('promoName').value=p?.name||'';$('promoCode').value=p?.code||'';$('promoDescription').value=p?.description||'';$('discountType').value=p?.discount_type||'percent';$('discountValue').value=p?.discount_value??10;$('minAmount').value=p?.min_order_amount??0;$('maxDiscount').value=p?.max_discount??'';$('startDate').value=p?String(p.start_date).replace(' ','T').slice(0,16):'';$('endDate').value=p?String(p.end_date).replace(' ','T').slice(0,16):'';$('usageLimit').value=p?.usage_limit??'';$('perUserLimit').value=p?.per_user_limit??1;$('promoStatus').value=p?.status||'active';$('promoDescription').value=p?.description||'';renderFoods(p?.food_ids||[]);updateTypeHelp();$('promoModal').classList.add('open');}
function closeModal(){$('promoModal').classList.remove('open');}
function updateTypeHelp(){const t=$('discountType').value;$('valueHelp').textContent=t==='percent'?'Nhập phần trăm giảm, tối đa 100.':t==='fixed'?'Nhập số tiền được giảm (VNĐ).':'Nhập số lượng món được tặng.';$('maxDiscount').disabled=t!=='percent';if(t!=='percent')$('maxDiscount').value='';}
window.editPromo=id=>{const p=promotions.find(x=>Number(x.id)===Number(id));if(p)openModal(p);};
window.togglePromo=async(id,status)=>{try{const d=await request(API,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,action:'toggle',id,status})});notify(d.message);await load();}catch(e){notify(e.message,false);}};
window.deletePromo=async id=>{const p=promotions.find(x=>Number(x.id)===Number(id));if(!p)return;if(!confirm(`Xóa ưu đãi ${p.code}? Nếu đã có lịch sử sử dụng, hệ thống chỉ tắt ưu đãi để giữ lịch sử.`))return;try{const d=await request(API,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,action:'delete',id})});notify(d.message);await load();}catch(e){notify(e.message,false);}};
$('addPromo').onclick=()=>openModal();$('closeModal').onclick=closeModal;$('cancelModal').onclick=closeModal;$('discountType').onchange=updateTypeHelp;$('searchPromo').oninput=render;$('filterStatus').onchange=render;$('promoModal').addEventListener('click',e=>{if(e.target===$('promoModal'))closeModal();});
$('promoForm').onsubmit=async e=>{e.preventDefault();const selected=[...$('foodChoices').querySelectorAll('input:checked')].map(x=>Number(x.value));const data={csrf:CSRF,action:'save',id:$('promoId').value,name:$('promoName').value.trim(),code:$('promoCode').value.trim().toUpperCase(),description:$('promoDescription').value,discount_type:$('discountType').value,discount_value:$('discountValue').value,min_order_amount:$('minAmount').value,max_discount:$('maxDiscount').value,start_date:$('startDate').value,end_date:$('endDate').value,usage_limit:$('usageLimit').value,per_user_limit:$('perUserLimit').value,status:$('promoStatus').value,food_ids:selected};$('savePromo').disabled=true;$('savePromo').textContent='Đang lưu...';try{const d=await request(API,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});closeModal();notify(d.message);await load();}catch(err){notify(err.message,false);}finally{$('savePromo').disabled=false;$('savePromo').textContent='Lưu ưu đãi';}};
load();
</script></body></html>
