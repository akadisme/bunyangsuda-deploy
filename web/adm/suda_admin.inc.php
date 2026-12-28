<?php
// 분양수다 관리자 페이지 공통 (각 페이지 맨 위에서 불러옴)
if (!defined('_GNUBOARD_')) exit;
include_once G5_PATH.'/suda/lib.php';
if ($is_admin != 'super') alert('최고관리자만 접근 가능합니다.');
// 그누보드가 바꾸기 전의 원래 POST 값
function sp($k, $d = '') { global $SUDA_RAW_POST; return isset($SUDA_RAW_POST[$k]) ? (is_string($SUDA_RAW_POST[$k]) ? trim($SUDA_RAW_POST[$k]) : $SUDA_RAW_POST[$k]) : $d; }
function suda_toggle($name, $on, $label, $desc = '') {
    return '<div style="display:flex;align-items:center;gap:12px;margin:6px 0"><label class="suda-sw"><input type="checkbox" name="'.$name.'" value="1"'.($on ? ' checked' : '').'><i></i></label><div><b>'.$label.'</b>'.($desc ? '<div style="color:#5F6B64;font-size:12px">'.$desc.'</div>' : '').'</div></div>';
}
function suda_admin_style() { return '<style>.suda-sw{position:relative;width:44px;height:26px;display:inline-block;flex:none}.suda-sw input{opacity:0;width:0;height:0;position:absolute}.suda-sw i{position:absolute;inset:0;background:#C9D3CC;border-radius:13px;cursor:pointer;transition:.15s}.suda-sw i:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:10px;background:#fff;transition:.15s}.suda-sw input:checked+i{background:#2F6B4F}.suda-sw input:checked+i:after{left:21px}.suda-box{background:#fff;border:1px solid #E4E7E1;border-radius:12px;padding:18px;margin-bottom:16px}.suda-box h2{font-size:16px;margin:0 0 12px}.suda-box input[type=text],.suda-box input[type=password],.suda-box textarea,.suda-box select{width:100%;max-width:560px;border:1px solid #DDE3DE;border-radius:8px;padding:8px 10px}.suda-box label.f{display:block;margin:10px 0 4px;font-weight:bold}.suda-btn{background:#2F6B4F;color:#fff;border:0;border-radius:8px;padding:9px 18px;cursor:pointer}.suda-btn.line{background:#fff;color:#2F6B4F;border:1px solid #2F6B4F}.suda-help{color:#5F6B64;font-size:12px;margin-top:4px}</style>'; }
