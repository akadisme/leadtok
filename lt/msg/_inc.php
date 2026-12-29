<?php
// 발송 콘솔 공통 (대시보드 · 메시지 보내기 · 발송 내역 · 그룹 자세히 · 통계)
include_once(dirname(__DIR__).'/_common.php');
$lm = lt_require_member();
if (!lt_use_wt($lm) && !lt_is_super($member['mb_id'])) lt_go(LT_URL.'/kakao.php', '이 화면은 리드톡 알림톡을 쓸 때 열려요.', 'err');
$MB = $member['mb_id']; $M = lt_esc($MB);

function lt_mask_phone($p) { $p = preg_replace('/[^0-9]/', '', (string)$p); return strlen($p) >= 10 ? substr($p, 0, 3).'-****-'.substr($p, -4) : $p; }
function lt_msg_status_badge($s)
{
    $m = ['ok' => ['green', '성공'], 'fail' => ['red', '실패'], 'sent' => ['', '처리 중'], 'wait' => ['', '대기'],
          'done' => ['green', '완료'], 'sending' => ['', '보내는 중'], 'sched' => ['orange', '예약 대기'], 'cancel' => ['gray', '예약 취소']];
    $x = $m[$s] ?? ['', $s];
    return '<span class="lt-badge '.$x[0].'">'.$x[1].'</span>';
}
function lt_src_label($s) { return ['web' => '직접 발송', 'lead' => '리드 알림', 'api' => 'API', 'notice' => '리드톡 안내', 'test' => '테스트'][$s] ?? $s; }
/** 막대 그래프 (한 가지 색 · 마우스를 올리면 값) */
function lt_bars($labels, $vals, $unit = '건', $h = 140)
{
    $max = max(1, max($vals ?: [0]));
    $n = count($vals);
    $o = '<div class="mc-bars" style="height:'.$h.'px;grid-template-columns:repeat('.$n.',1fr)">';
    foreach ($vals as $i => $v) {
        $pct = $v > 0 ? max(2, round($v / $max * 100)) : 0;
        $o .= '<div class="mc-bar" data-tip="'.lt_h($labels[$i].' · '.number_format($v).$unit).'"><i style="height:'.$pct.'%"></i></div>';
    }
    $o .= '</div><div class="mc-axis" style="grid-template-columns:repeat('.$n.',1fr)">';
    $step = max(1, (int)ceil($n / 8));
    foreach ($labels as $i => $l) $o .= '<span>'.($i % $step === 0 ? lt_h($l) : '').'</span>';
    return $o.'</div>';
}
function lt_console_tabs($on)
{
    $t = ['index' => '발송 현황', 'send' => '메시지 보내기', 'log' => '발송 내역', 'stats' => '발송 통계'];
    echo '<div class="lt-tabs">';
    foreach ($t as $k => $v) echo '<a href="'.LT_URL.'/msg/'.($k === 'index' ? '' : $k.'.php').'" class="'.($on === $k ? 'on' : '').'">'.$v.'</a>';
    echo '<a href="'.LT_URL.'/kakao.php">채널·템플릿</a><a href="'.LT_URL.'/wallet.php">'.(lt_is_app() ? '충전금 잔액' : '결제 및 잔액').'</a></div>';
}
function lt_console_css()
{ ?>
<style>
.mc-kpi{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:16px}@media(max-width:760px){.mc-kpi{grid-template-columns:repeat(2,1fr)}}
.mc-kpi .lt-stat small{display:block;color:#555;font-size:12.5px;margin-top:2px}
.mc-bars{display:grid;gap:2px;align-items:end;border-bottom:1px solid #d5dbe1;padding-top:8px;background:repeating-linear-gradient(to top,transparent 0,transparent 34px,#f0f2f4 34px,#f0f2f4 35px)}
.mc-bar{height:100%;display:flex;align-items:flex-end;position:relative;cursor:default}
.mc-bar i{display:block;width:100%;max-width:26px;margin:0 auto;background:var(--pri);border-radius:4px 4px 0 0}
.mc-bar:hover i{background:var(--pri-d)}
.mc-bar:hover:after{content:attr(data-tip);position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%);background:#1f3354;color:#fff;font-size:12px;padding:5px 8px;border-radius:6px;white-space:nowrap;z-index:5}
.mc-axis{display:grid;gap:2px;font-size:11px;color:#555;margin-top:4px}.mc-axis span{text-align:center;white-space:nowrap;overflow:visible}
.mc-list{list-style:none;margin:0;padding:0}.mc-list li{display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-bottom:1px solid #f0f2f4}
.mc-bubble{background:#b2c7d9;border-radius:14px;padding:16px;min-height:200px}
.mc-bubble .bx{background:#fff;border-radius:4px 14px 14px 14px;max-width:290px;overflow:hidden;box-shadow:0 1px 2px rgba(0,0,0,.1)}
.mc-bubble .bh{background:#fee500;padding:9px 12px;font-weight:700;font-size:13px}
.mc-bubble .bb{padding:12px;font-size:13.5px;white-space:pre-wrap;line-height:1.55}
.mc-bubble .bt{font-weight:800;font-size:17px;margin-bottom:8px}
.mc-bubble .bn{display:block;margin:8px 12px;padding:9px;border-radius:6px;background:#f1f3f5;text-align:center;font-size:13px}
.mc-bubble .who{font-size:12px;color:#333;margin-bottom:5px}
.mc-row2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px}.mc-row2.wide{grid-template-columns:minmax(0,1.4fr) minmax(0,1fr)}@media(max-width:900px){.mc-row2,.mc-row2.wide{grid-template-columns:minmax(0,1fr)}}
.mc-filter{display:flex;flex-wrap:wrap;gap:8px;align-items:end;margin-bottom:12px}.mc-filter>div{min-width:130px}.mc-filter label{font-size:13px;margin:0 0 3px}
.mc-tl{border-left:2px solid #d5dbe1;margin:0 0 0 6px;padding:0 0 0 14px;list-style:none}.mc-tl li{position:relative;padding:4px 0 10px}.mc-tl li:before{content:'';position:absolute;left:-20px;top:9px;width:10px;height:10px;border-radius:50%;background:var(--pri)}
</style>
<?php }
