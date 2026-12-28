<?php
$SUDA_RAW_POST = $_POST;
$sub_menu = '950100';
require_once './_common.php';
require_once './suda_admin.inc.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_token();
    foreach (array('jobs_public', 'test_mode', 'block_contact') as $k) suda_conf_set($k, sp($k) ? '1' : '0');
    suda_conf_set('report_blind', max(1, (int)sp('report_blind', '3')));
    suda_conf_set('test_phones', implode(',', array_filter(array_map('suda_hp', preg_split('/[,\s]+/', sp('test_phones'))))));
    suda_conf_set('banned_words', sp('banned_words'));
    foreach (array('solapi_key', 'solapi_pfid', 'solapi_template', 'solapi_from') as $k) suda_conf_set($k, sp($k));
    if (sp('solapi_secret') !== '') suda_conf_set('solapi_secret', sp('solapi_secret'));
    if (sp('fcm_json') !== '') {
        $j = json_decode(sp('fcm_json'), true);
        if (!$j || empty($j['project_id']) || empty($j['private_key'])) alert('파이어베이스 JSON 형식이 맞지 않아요. 파일 내용을 통째로 붙여 넣어 주세요.');
        suda_conf_set('fcm_json', sp('fcm_json'));
    }
    goto_url('./suda_config.php?saved=1');
}

$g5['title'] = '분양수다 설정';
require_once './admin.head.php';
echo suda_admin_style();
$tk = get_admin_token();
$c = function ($k) { return htmlspecialchars(suda_conf($k), ENT_QUOTES); };
$fcm = json_decode(suda_conf('fcm_json'), true);
?>
<?php if (isset($_GET['saved'])) { ?><div class="suda-box" style="border-color:#2F6B4F;color:#2F6B4F"><b>저장했어요.</b></div><?php } ?>
<form method="post" action="./suda_config.php" autocomplete="off">
<input type="hidden" name="token" value="<?php echo $tk; ?>">

<div class="suda-box">
  <h2>켜기 / 끄기</h2>
  <?php echo suda_toggle('jobs_public', suda_conf('jobs_public') === '1', '구인구직 회원에게 공개', '끄면 관리자만 앱 하단에 "구인" 메뉴가 보여요.'); ?>
  <?php echo suda_toggle('test_mode', suda_conf('test_mode') === '1', '인증 테스트 모드', '켜면 아래 테스트 번호로 가입할 때 알림톡 없이 인증번호가 화면에 자동으로 채워져요. 알림톡 승인 후엔 꺼 주세요.'); ?>
  <?php echo suda_toggle('block_contact', suda_conf('block_contact', '1') === '1', '전화번호·링크·카톡 아이디 자동 차단', '회원이 수다방에 연락처나 링크를 올리지 못하게 막아요. (관리자는 제외)'); ?>
  <label class="f" for="test_phones">테스트 휴대폰 번호</label>
  <input type="text" id="test_phones" name="test_phones" value="<?php echo $c('test_phones'); ?>" placeholder="01012345678, 01098765432">
  <div class="suda-help">여러 개는 쉼표로 나눠 주세요. 테스트 모드가 켜져 있을 때만 쓰여요.</div>
</div>

<div class="suda-box">
  <h2>신고·금지어</h2>
  <label class="f" for="report_blind">신고가 몇 번 모이면 자동으로 블라인드할까요?</label>
  <input type="text" id="report_blind" name="report_blind" value="<?php echo $c('report_blind'); ?>" style="max-width:120px">
  <label class="f" for="banned_words">금지어</label>
  <textarea id="banned_words" name="banned_words" rows="4" placeholder="쉼표나 줄바꿈으로 나눠 적어 주세요"><?php echo $c('banned_words'); ?></textarea>
</div>

<div class="suda-box">
  <h2>알림톡 인증 (솔라피 · 코디야 채널)</h2>
  <label class="f" for="solapi_key">API Key</label><input type="text" id="solapi_key" name="solapi_key" value="<?php echo $c('solapi_key'); ?>">
  <label class="f" for="solapi_secret">API Secret</label><input type="password" id="solapi_secret" name="solapi_secret" value="" placeholder="<?php echo suda_conf('solapi_secret') ? '저장되어 있어요 (바꿀 때만 입력)' : '입력해 주세요'; ?>">
  <label class="f" for="solapi_pfid">채널 ID (pfId)</label><input type="text" id="solapi_pfid" name="solapi_pfid" value="<?php echo $c('solapi_pfid'); ?>">
  <label class="f" for="solapi_template">인증번호 템플릿 ID</label><input type="text" id="solapi_template" name="solapi_template" value="<?php echo $c('solapi_template'); ?>">
  <div class="suda-help">템플릿 안의 변수 이름은 꼭 <b>#{인증번호}</b> 로 해 주세요.</div>
  <label class="f" for="solapi_from">발신번호 (선택)</label><input type="text" id="solapi_from" name="solapi_from" value="<?php echo $c('solapi_from'); ?>" placeholder="솔라피에 등록된 번호, 비워도 돼요">
</div>

<div class="suda-box">
  <h2>앱 푸시 (파이어베이스)</h2>
  <div class="suda-help" style="margin-bottom:8px">지금 상태: <?php echo $fcm ? '<b style="color:#2F6B4F">연결됨 ('.htmlspecialchars($fcm['project_id']).')</b>' : '아직 안 넣었어요'; ?> · 앱(2차)이 나오면 사용해요.</div>
  <label class="f" for="fcm_json">서비스 계정 JSON (바꿀 때만 붙여 넣기)</label>
  <textarea id="fcm_json" name="fcm_json" rows="4" placeholder='{"type":"service_account", ...}'></textarea>
</div>

<button type="submit" class="suda-btn">저장하기</button>
</form>
<?php
require_once './admin.tail.php';
