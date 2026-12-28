<?php
$SUDA_RAW_POST = $_POST;
$sub_menu = '950500';
require_once './_common.php';
require_once './suda_admin.inc.php';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_token();
    $title = mb_substr(sp('title'), 0, 100);
    $body = mb_substr(sp('body'), 0, 300);
    if ($title === '' || $body === '') alert('제목과 내용을 모두 적어 주세요.');
    $result = suda_push_all($title, $body);
}

$g5['title'] = '앱 푸시 보내기';
require_once './admin.head.php';
echo suda_admin_style();
$tk = get_admin_token();
$tokens = suda_one("select count(*) c from suda_push_token");
$logs = suda_q("select * from suda_push_log order by id desc limit 30");
?>
<?php if ($result) { ?>
<div class="suda-box" style="border-color:#2F6B4F"><?php echo isset($result['error']) ? '<b style="color:#B45309">'.htmlspecialchars($result['error']).'</b>' : '<b style="color:#2F6B4F">보냈어요.</b> 성공 '.$result['sent'].'건 · 실패 '.$result['failed'].'건'; ?></div>
<?php } ?>
<div class="suda-box">
  <h2>모든 앱 사용자에게 알림 보내기</h2>
  <div class="suda-help" style="margin-bottom:10px">받을 수 있는 기기: <b><?php echo number_format($tokens['c']); ?>대</b> · 앱(2차)이 설치되면 늘어나요. 하루 1번 이하로 아껴 보내는 게 좋아요.</div>
  <form method="post" onsubmit="return confirm('모든 사용자에게 보낼까요?')">
    <input type="hidden" name="token" value="<?php echo $tk; ?>">
    <label class="f" for="pt">제목</label><input type="text" id="pt" name="title" maxlength="100" placeholder="예: 지금 아크메르 동탄 방 불붙었어요 🔥">
    <label class="f" for="pb">내용</label><textarea id="pb" name="body" rows="3" maxlength="300"></textarea>
    <button class="suda-btn" style="margin-top:12px">보내기</button>
  </form>
</div>
<div class="suda-box">
  <h2>보낸 기록</h2>
  <div class="tbl_head01 tbl_wrap"><table><thead><tr><th>보낸 시각</th><th>제목</th><th>내용</th><th>성공</th><th>실패</th></tr></thead><tbody>
  <?php foreach ($logs as $l) echo '<tr><td>'.$l['created_at'].'</td><td>'.htmlspecialchars($l['title']).'</td><td style="text-align:left">'.htmlspecialchars($l['body']).'</td><td>'.$l['sent'].'</td><td>'.$l['failed'].'</td></tr>';
  if (!$logs) echo '<tr><td colspan="5" class="empty_table">아직 보낸 알림이 없어요.</td></tr>'; ?>
  </tbody></table></div>
</div>
<?php
require_once './admin.tail.php';
