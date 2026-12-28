<?php
$SUDA_RAW_POST = $_POST;
$sub_menu = '950300';
require_once './_common.php';
require_once './suda_admin.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_token();
    $id = (int)sp('id');
    $act = sp('act');
    $m = suda_one("select * from suda_msg where id = ?", array($id));
    if ($m) {
        if ($act === 'blind' || $act === 'unblind') {
            $on = $act === 'blind' ? 1 : 0;
            suda_q("update suda_msg set is_blind = ? where id = ?", array($on, $id));
            suda_q("update suda_info set is_blind = ? where msg_id = ?", array($on, $id));
            suda_chat_notify('/internal/msg_update', array('id' => $id, 'room_id' => (int)$m['room_id']));
        }
        if ($act === 'block' || $act === 'unblock') {
            suda_q("update suda_member set is_blocked = ? where mb_id = ?", array($act === 'block' ? 1 : 0, $m['mb_id']));
        }
        suda_q("update suda_report set handled = 1 where target_type = 'msg' and target_id = ?", array($id));
    }
    goto_url('./suda_reports.php');
}

$g5['title'] = '신고·블라인드';
require_once './admin.head.php';
echo suda_admin_style();
$tk = get_admin_token();
$rows = suda_q("select m.*, r.name room_name, s.is_blocked, s.hp,
                  count(p.id) reports, group_concat(distinct p.reason separator ', ') reasons, min(p.handled) handled
                from suda_report p join suda_msg m on m.id = p.target_id
                left join suda_room r on r.id = m.room_id left join suda_member s on s.mb_id = m.mb_id
                where p.target_type = 'msg' group by m.id order by handled asc, max(p.id) desc limit 200");
?>
<div class="suda-box">
  <h2>신고된 메시지</h2>
  <div class="suda-help" style="margin-bottom:10px">익명 글도 여기서는 실제 작성자가 보여요. 회원에게는 절대 보이지 않아요.</div>
  <div class="tbl_head01 tbl_wrap"><table>
    <thead><tr><th>방</th><th>내용</th><th>작성자</th><th>신고</th><th>상태</th><th>처리</th></tr></thead><tbody>
    <?php foreach ($rows as $r) { ?>
    <tr>
      <td><?php echo htmlspecialchars($r['room_name']); ?></td>
      <td style="text-align:left;max-width:360px"><?php echo nl2br(htmlspecialchars($r['body'])); ?><div class="suda-help"><?php echo $r['created_at']; ?></div></td>
      <td><?php echo htmlspecialchars($r['nick']); ?><?php echo $r['is_anon'] ? ' (익명)' : ''; ?><div class="suda-help"><?php echo htmlspecialchars($r['mb_id']); ?></div></td>
      <td><?php echo $r['reports']; ?>회<div class="suda-help"><?php echo htmlspecialchars($r['reasons']); ?></div></td>
      <td><?php echo $r['is_blind'] ? '블라인드' : '보이는 중'; ?><?php echo $r['is_blocked'] ? '<div style="color:#B45309">이용 정지</div>' : ''; ?></td>
      <td style="white-space:nowrap">
        <?php foreach ($r['is_blind'] ? array('unblind' => '블라인드 풀기') : array('blind' => '블라인드') as $a => $l) { ?>
        <form method="post" style="display:inline"><input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="id" value="<?php echo $r['id']; ?>"><input type="hidden" name="act" value="<?php echo $a; ?>"><button class="suda-btn line"><?php echo $l; ?></button></form>
        <?php } ?>
        <form method="post" style="display:inline"><input type="hidden" name="token" value="<?php echo $tk; ?>"><input type="hidden" name="id" value="<?php echo $r['id']; ?>"><input type="hidden" name="act" value="<?php echo $r['is_blocked'] ? 'unblock' : 'block'; ?>"><button class="suda-btn line"><?php echo $r['is_blocked'] ? '정지 풀기' : '작성자 이용 정지'; ?></button></form>
      </td>
    </tr>
    <?php } if (!$rows) echo '<tr><td colspan="6" class="empty_table">신고된 메시지가 없어요.</td></tr>'; ?>
    </tbody></table></div>
</div>
<?php
require_once './admin.tail.php';
