<?php
$SUDA_RAW_POST = $_POST;
$sub_menu = '950400';
require_once './_common.php';
require_once './suda_admin.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_token();
    $act = sp('act');
    if ($act === 'job_add') {
        if (sp('title') === '') alert('공고 제목을 적어 주세요.');
        $img = suda_upload_image('image');
        $days = max(1, (int)sp('days', '10'));
        $start = sp('start_at') ? date('Y-m-d H:i:s', strtotime(sp('start_at'))) : suda_now();
        $end = date('Y-m-d H:i:s', strtotime($start) + 86400 * $days);
        $room_id = (int)sp('room_id');
        suda_q("insert into suda_job (title, region, kind, room_id, image, fee_member, fee_leader, fee_head, pay_when, daily, ad_support, lodging, phone, body, start_at, end_at, created_at)
                values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            array(sp('title'), sp('region'), sp('kind', '아파트'), $room_id, $img, sp('fee_member'), sp('fee_leader'), sp('fee_head'),
                sp('pay_when'), sp('daily'), sp('ad_support'), sp('lodging'), preg_replace('/[^0-9\-]/', '', sp('phone')), sp('body'), $start, $end, suda_now()));
    }
    if ($act === 'job_del') suda_q("delete from suda_job where id = ?", array((int)sp('id')));
    if ($act === 'job_extend') suda_q("update suda_job set end_at = date_add(greatest(end_at, ?), interval 10 day) where id = ?", array(suda_now(), (int)sp('id')));
    if ($act === 'banner_add') {
        $img = suda_upload_image('banner');
        if (!$img) alert('배너 이미지를 골라 주세요. (jpg, png, gif, webp)');
        suda_q("insert into suda_banner (image, link, sort, created_at) values (?, ?, ?, ?)", array($img, sp('link'), (int)sp('sort'), suda_now()));
    }
    if ($act === 'banner_toggle') suda_q("update suda_banner set is_active = 1 - is_active where id = ?", array((int)sp('id')));
    if ($act === 'banner_del') suda_q("delete from suda_banner where id = ?", array((int)sp('id')));
    goto_url('./suda_jobs.php');
}

$g5['title'] = '구인구직·배너';
require_once './admin.head.php';
echo suda_admin_style();
$tk = get_admin_token();
$jobs = suda_q("select j.*, r.name room_name from suda_job j left join suda_room r on r.id = j.room_id order by j.id desc limit 200");
$banners = suda_q("select * from suda_banner order by sort, id desc");
$rooms = suda_q("select id, name from suda_room where type = 'site' and is_hidden = 0 order by name");
$regions = explode(',', SUDA_REGIONS);
$now = suda_now();
?>
<div class="suda-box">
  <h2>맨 위 큰 광고 배너</h2>
  <div class="suda-help" style="margin-bottom:10px">가로 2 : 세로 1 비율 이미지가 가장 잘 맞아요 (예: 1200×600). 여러 장이면 4초마다 넘어가요.</div>
  <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px">
    <input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="banner_add">
    <input type="file" name="banner" accept="image/*" aria-label="배너 이미지">
    <input type="text" name="link" placeholder="누르면 열 주소 (선택)" style="max-width:260px" aria-label="링크">
    <input type="text" name="sort" placeholder="순서 (작을수록 먼저)" style="max-width:150px" aria-label="순서">
    <button class="suda-btn">배너 추가</button>
  </form>
  <div style="display:flex;gap:12px;flex-wrap:wrap">
  <?php foreach ($banners as $b) { ?>
    <div style="width:220px;border:1px solid #E4E7E1;border-radius:10px;padding:8px">
      <img src="<?php echo htmlspecialchars($b['image']); ?>" alt="배너" style="width:100%;aspect-ratio:2/1;object-fit:cover;border-radius:6px">
      <div class="suda-help"><?php echo $b['is_active'] ? '보이는 중' : '숨김'; ?> · 순서 <?php echo (int)$b['sort']; ?></div>
      <form method="post" style="display:inline"><input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="banner_toggle"><input type="hidden" name="id" value="<?php echo $b['id']; ?>"><button class="suda-btn line"><?php echo $b['is_active'] ? '숨기기' : '보이기'; ?></button></form>
      <form method="post" style="display:inline" onsubmit="return confirm('배너를 지울까요?')"><input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="banner_del"><input type="hidden" name="id" value="<?php echo $b['id']; ?>"><button class="suda-btn line">삭제</button></form>
    </div>
  <?php } if (!$banners) echo '<div class="suda-help">아직 배너가 없어요.</div>'; ?>
  </div>
</div>

<div class="suda-box">
  <h2>구인 공고 등록 (1건 = 10일)</h2>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="job_add">
    <label class="f">공고 제목</label><input type="text" name="title" placeholder="예: 아크메르 동탄 팀장·팀원 모집">
    <label class="f">현장 사진 (가로 16 : 세로 9 추천)</label><input type="file" name="image" accept="image/*">
    <label class="f">지역</label><select name="region"><?php foreach ($regions as $r) echo '<option>'.$r.'</option>'; ?></select>
    <label class="f">종류</label><select name="kind"><option>아파트</option><option>오피스텔</option><option>상가</option><option>지식산업센터</option><option>타운하우스</option><option>기타</option></select>
    <label class="f">연결할 현장 방</label><select name="room_id"><option value="0">연결 안 함</option><?php foreach ($rooms as $r) echo '<option value="'.$r['id'].'">'.htmlspecialchars($r['name']).'</option>'; ?></select>
    <div class="suda-help">현장 방이 없으면 "현장 방 관리"에서 먼저 만들어 주세요.</div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;max-width:760px">
      <div><label class="f">팀원 수수료</label><input type="text" name="fee_member" placeholder="예: 800만원"></div>
      <div><label class="f">팀장 수수료</label><input type="text" name="fee_leader" placeholder="예: 400만원"></div>
      <div><label class="f">본부장 수수료</label><input type="text" name="fee_head" placeholder="비우면 상담 문의"></div>
      <div><label class="f">지급</label><input type="text" name="pay_when" placeholder="예: 익월 10일"></div>
      <div><label class="f">일비</label><input type="text" name="daily" placeholder="예: 2만원"></div>
      <div><label class="f">광고비</label><input type="text" name="ad_support" placeholder="예: 50%"></div>
      <div><label class="f">숙소</label><input type="text" name="lodging" placeholder="예: 지원"></div>
      <div><label class="f">문의 전화</label><input type="text" name="phone" placeholder="010-0000-0000"></div>
    </div>
    <label class="f">상세 내용 (선택)</label><textarea name="body" rows="4"></textarea>
    <div style="display:flex;gap:10px;max-width:560px">
      <div style="flex:1"><label class="f">시작일 (비우면 지금)</label><input type="text" name="start_at" placeholder="2027-01-05"></div>
      <div style="flex:1"><label class="f">기간 (일)</label><input type="text" name="days" value="10"></div>
    </div>
    <button class="suda-btn" style="margin-top:14px">공고 등록</button>
  </form>
</div>

<div class="suda-box">
  <h2>공고 목록</h2>
  <div class="tbl_head01 tbl_wrap"><table>
    <thead><tr><th>사진</th><th>제목</th><th>지역</th><th>현장 방</th><th>기간</th><th>상태</th><th>관리</th></tr></thead><tbody>
    <?php foreach ($jobs as $j) { $live = $j['start_at'] <= $now && $j['end_at'] > $now; ?>
    <tr>
      <td><?php echo $j['image'] ? '<img src="'.htmlspecialchars($j['image']).'" alt="" style="width:80px;aspect-ratio:16/9;object-fit:cover;border-radius:6px">' : '-'; ?></td>
      <td style="text-align:left"><?php echo htmlspecialchars($j['title']); ?></td>
      <td><?php echo htmlspecialchars($j['region']); ?></td>
      <td><?php echo htmlspecialchars($j['room_name'] ?: '-'); ?></td>
      <td style="white-space:nowrap"><?php echo substr($j['start_at'], 0, 10).' ~ '.substr($j['end_at'], 0, 10); ?></td>
      <td><?php echo $live ? '<b style="color:#2F6B4F">노출 중</b>' : ($j['start_at'] > $now ? '대기' : '끝남'); ?></td>
      <td style="white-space:nowrap">
        <form method="post" style="display:inline"><input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="job_extend"><input type="hidden" name="id" value="<?php echo $j['id']; ?>"><button class="suda-btn line">10일 연장</button></form>
        <form method="post" style="display:inline" onsubmit="return confirm('공고를 지울까요?')"><input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="job_del"><input type="hidden" name="id" value="<?php echo $j['id']; ?>"><button class="suda-btn line">삭제</button></form>
      </td>
    </tr>
    <?php } if (!$jobs) echo '<tr><td colspan="7" class="empty_table">공고가 없어요.</td></tr>'; ?>
    </tbody></table></div>
</div>
<?php
require_once './admin.tail.php';
