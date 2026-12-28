<?php
$SUDA_RAW_POST = $_POST;
$sub_menu = '950200';
require_once './_common.php';
require_once './suda_admin.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_token();
    $act = sp('act');
    if ($act === 'add') {
        $name = trim(preg_replace('/\s+/u', ' ', sp('name')));
        if (mb_strlen($name) < 2) alert('현장 이름을 적어 주세요.');
        if (suda_one("select id from suda_room where name_key = ? and type = 'site'", array(suda_room_key($name)))) alert('같은 이름의 현장 방이 이미 있어요.');
        suda_q("insert into suda_room (type, name, name_key, region, created_by, created_at) values ('site', ?, ?, ?, ?, ?)",
            array($name, suda_room_key($name), sp('region'), $member['mb_id'], suda_now()));
    }
    if ($act === 'save') {
        foreach ((array)sp('rooms', array()) as $id => $r) {
            $name = trim(preg_replace('/\s+/u', ' ', $r['name']));
            if (mb_strlen($name) < 2) continue;
            suda_q("update suda_room set name = ?, name_key = ?, region = ?, is_hidden = ? where id = ? and type = 'site'",
                array($name, suda_room_key($name), $r['region'], empty($r['show']) ? 1 : 0, (int)$id));
        }
    }
    goto_url('./suda_rooms.php?q='.urlencode(sp('q')));
}

$g5['title'] = '현장 방 관리';
require_once './admin.head.php';
echo suda_admin_style();
$tk = get_admin_token();
$q = isset($_GET['q']) ? trim(strip_tags($_GET['q'])) : '';
$rooms = $q !== '' ? suda_q("select r.*, (select count(*) from suda_msg m where m.room_id = r.id) cnt from suda_room r where r.type = 'site' and r.name like ? order by r.id desc limit 300", array('%'.$q.'%'))
                   : suda_q("select r.*, (select count(*) from suda_msg m where m.room_id = r.id) cnt from suda_room r where r.type = 'site' order by r.id desc limit 300");
$regions = explode(',', SUDA_REGIONS);
$opt = function ($sel) use ($regions) { $o = '<option value="">-</option>'; foreach ($regions as $r) $o .= '<option'.($r === $sel ? ' selected' : '').'>'.$r.'</option>'; return $o; };
?>
<div class="suda-box">
  <h2>현장 방 추가</h2>
  <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="add">
    <input type="text" name="name" placeholder="현장 이름" style="max-width:280px" aria-label="현장 이름">
    <select name="region" style="max-width:140px" aria-label="지역"><?php echo $opt(''); ?></select>
    <button class="suda-btn">추가</button>
  </form>
  <div class="suda-help">회원도 앱에서 현장 방을 만들 수 있어요(하루 3개). 이상한 방은 아래에서 "보이기"를 끄면 숨겨져요.</div>
</div>
<div class="suda-box">
  <form method="get" style="display:flex;gap:8px;margin-bottom:12px"><input type="text" name="q" value="<?php echo htmlspecialchars($q, ENT_QUOTES); ?>" placeholder="현장 이름 검색" style="max-width:280px" aria-label="현장 이름 검색"><button class="suda-btn line">검색</button></form>
  <form method="post">
    <input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="act" value="save"><input type="hidden" name="q" value="<?php echo htmlspecialchars($q, ENT_QUOTES); ?>">
    <div class="tbl_head01 tbl_wrap"><table>
      <thead><tr><th>번호</th><th>현장 이름</th><th>지역</th><th>대화 수</th><th>마지막 대화</th><th>보이기</th></tr></thead><tbody>
      <?php foreach ($rooms as $r) { ?>
      <tr>
        <td><?php echo $r['id']; ?></td>
        <td><input type="text" name="rooms[<?php echo $r['id']; ?>][name]" value="<?php echo htmlspecialchars($r['name'], ENT_QUOTES); ?>" aria-label="현장 이름"></td>
        <td><select name="rooms[<?php echo $r['id']; ?>][region]" aria-label="지역"><?php echo $opt($r['region']); ?></select></td>
        <td><?php echo number_format($r['cnt']); ?></td>
        <td><?php echo $r['last_msg_at'] ?: '-'; ?></td>
        <td><label class="suda-sw"><input type="checkbox" name="rooms[<?php echo $r['id']; ?>][show]" value="1"<?php echo $r['is_hidden'] ? '' : ' checked'; ?> aria-label="보이기"><i></i></label></td>
      </tr>
      <?php } if (!$rooms) echo '<tr><td colspan="6" class="empty_table">현장 방이 없어요.</td></tr>'; ?>
      </tbody></table></div>
    <button class="suda-btn" style="margin-top:12px">변경 저장</button>
  </form>
</div>
<?php
require_once './admin.tail.php';
