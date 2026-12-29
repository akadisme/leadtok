<?php
// 개발자 문서 — 리드톡 알림톡 API v1 (로그인 없이 누구나)
include_once(__DIR__.'/_common.php');
$base = rtrim(LT_URL, '/').'/api/v1';
$GLOBALS['lt_seo'] = ['desc' => '리드톡 카카오 알림톡 API 개발자 문서. HMAC-SHA256 인증, 알림톡 발송·결과 조회·잔액·템플릿·카카오 채널 등록 API.'];
$eps = [
    ['POST', '/messages/send/', '알림톡 보내기', '{"messages":[{"to":"01012345678","templateId":"123","variables":{"#{이름}":"홍길동"}}],"scheduledDate":"(선택) 2026-12-31 10:00","title":"(선택)"}',
     'templateId 는 템플릿 번호나 코드 · channelId 를 빼면 내 템플릿은 그 채널, 공용 템플릿은 리드톡 기본 채널로 가요 · 한 번에 10,000건'],
    ['GET', '/messages/groups/', '발송 그룹 목록 · 한 그룹', '?groupId=G... 또는 ?startDate=&endDate=&limit=20&startKey=', '처리 결과(성공·실패·대기 수), 차감 금액'],
    ['GET', '/messages/list/', '메시지 건별 결과', '?groupId=&messageId=&to=&status=SUCCESS|FAILED|PENDING|SCHEDULED&limit=&startKey=', '실패 사유(reason)와 카카오 결과 코드(statusCode)'],
    ['POST', '/messages/cancel/', '예약 취소', '{"groupId":"G..."}', '예약 대기 중인 그룹만 · 충전금은 보낼 때 빠지므로 돌려줄 것이 없어요'],
    ['GET', '/cash/balance/', '충전금 잔액·단가', '', '{"balance":12000,"price":{"ATA":13}}'],
    ['GET', '/templates/', '템플릿 목록', '?status=APPROVED|INSPECTING|PENDING|REJECTED', '리드톡 공용 템플릿(shared=true)도 같이 와요'],
    ['POST', '/templates/', '템플릿 만들기', '{"channelId":"발신프로필키","name":"상담 접수","content":"#{이름}님 상담이 접수됐어요.","categoryCode":"999999","buttons":[{"buttonType":"WL","buttonName":"자세히","linkMo":"https://..."}],"inspect":true}', 'inspect=true 면 바로 검수 신청'],
    ['POST', '/templates/inspect/', '검수 신청·취소 등', '{"templateId":"123","action":"inspect|cancel|unapprove|wake|sync"}', ''],
    ['GET', '/templates/categories/', '템플릿 카테고리', '', ''],
    ['GET', '/channels/', '보낼 수 있는 채널', '', 'isDefault=true 는 리드톡 기본 채널'],
    ['POST', '/channels/token/', '채널 연결 ① 인증번호 받기', '{"searchId":"@채널아이디","phoneNumber":"01012345678"}', '채널 관리자 카카오톡으로 인증번호가 가요'],
    ['POST', '/channels/', '채널 연결 ② 등록', '{"searchId":"@채널아이디","phoneNumber":"01012345678","token":"인증번호","categoryCode":"업종코드"}', '리드톡 공용 템플릿을 바로 쓸 수 있게 그룹에도 넣어요'],
    ['GET', '/channels/categories/', '채널 업종 코드', '', ''],
];
lt_head('개발자 문서 · 알림톡 API', 'landing');
?>
<style>
.dv pre{background:#1f3354;color:#e8eef6;border-radius:10px;padding:14px;overflow:auto;font-size:13px;line-height:1.55}
.dv code{background:#eef2f6;border-radius:4px;padding:1px 5px;font-size:13px}.dv pre code{background:none;padding:0}
.dv .ep{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.dv .m{font-weight:800;font-size:12px;border-radius:6px;padding:3px 8px;color:#fff}.dv .m.GET{background:#0b7d73}.dv .m.POST{background:#1f3354}
.dv-tabs button{border:1px solid var(--line);background:#fff;border-radius:8px;padding:6px 12px;cursor:pointer;margin-right:4px}.dv-tabs button.on{background:var(--pri);color:#fff;border-color:var(--pri)}
</style>
<div class="lt-wrap dv" style="max-width:960px">
  <h1 class="lt-h1">알림톡 API 개발자 문서</h1>
  <p class="lt-desc">내 프로그램에서 리드톡 카카오 알림톡을 보내요. 솔라피와 같은 HMAC 인증 방식이라 옮기기 쉬워요. 문자(SMS)는 보내지 않아요.</p>

  <div class="lt-card"><h2>시작하기</h2>
    <ol style="line-height:1.9;margin:0;padding-left:20px">
      <li><a href="<?php echo G5_BBS_URL; ?>/register.php">리드톡에 가입</a>하고 <a href="<?php echo LT_URL; ?>/wallet.php">충전</a>해요. (월 구독 없이 충전금만으로 써요 · 1통 <?php echo number_format(lt_msg_price()); ?>원, 실패는 차감 안 함)</li>
      <li><a href="<?php echo LT_URL; ?>/my.php#api">내 정보 → 알림톡 API</a>에서 API Key · Secret 을 만들어요.</li>
      <li>카카오 채널을 연결하고 템플릿 승인을 받아요. 내 채널이 없으면 <b>리드톡 기본 채널 + 공용 템플릿</b>으로 바로 보낼 수 있어요.</li>
    </ol>
    <p class="lt-muted" style="margin:10px 0 0">기본 주소: <code><?php echo lt_h($base); ?></code> · 요청·응답은 JSON(UTF-8) · 주소 끝의 <code>/</code> 를 꼭 붙여 주세요.</p>
  </div>

  <div class="lt-card"><h2>인증</h2>
    <p>모든 요청에 <code>Authorization</code> 헤더를 넣어요. 서명은 <code>date + salt</code> 를 API Secret 으로 HMAC-SHA256 한 16진수예요.</p>
    <pre><code>Authorization: HMAC-SHA256 apiKey=LTK..., date=2026-12-29T10:00:00+09:00, salt=랜덤문자열12~64자, signature=hex(HMAC_SHA256(date+salt, secret))</code></pre>
    <p class="lt-muted">· date 는 서버 시간과 15분 안 · salt 는 요청마다 새로 (같은 salt 재사용 불가) · IP 제한은 없어요. 키가 새면 바로 [다시 만들기] 해 주세요.</p>
    <div class="dv-tabs"><button type="button" class="on" data-t="php">PHP</button><button type="button" data-t="node">Node.js</button><button type="button" data-t="py">Python</button><button type="button" data-t="curl">curl</button></div>
<pre data-c="php"><code>$key = 'LTK...'; $secret = '...';
$date = date('c'); $salt = bin2hex(random_bytes(16));
$sig = hash_hmac('sha256', $date.$salt, $secret);
$body = json_encode(['messages' => [['to' => '01012345678', 'templateId' => '123', 'variables' => ['#{이름}' => '홍길동']]]]);
$ch = curl_init('<?php echo lt_h($base); ?>/messages/send/');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
  CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: HMAC-SHA256 apiKey=$key, date=$date, salt=$salt, signature=$sig"]]);
echo curl_exec($ch);</code></pre>
<pre data-c="node" style="display:none"><code>const crypto = require('crypto');
const key = 'LTK...', secret = '...';
const date = new Date().toISOString(), salt = crypto.randomBytes(16).toString('hex');
const signature = crypto.createHmac('sha256', secret).update(date + salt).digest('hex');
const res = await fetch('<?php echo lt_h($base); ?>/messages/send/', { method: 'POST',
  headers: { 'Content-Type': 'application/json', Authorization: `HMAC-SHA256 apiKey=${key}, date=${date}, salt=${salt}, signature=${signature}` },
  body: JSON.stringify({ messages: [{ to: '01012345678', templateId: '123', variables: { '#{이름}': '홍길동' } }] }) });
console.log(await res.json());</code></pre>
<pre data-c="py" style="display:none"><code>import hmac, hashlib, secrets, datetime, requests
key, secret = 'LTK...', '...'
date = datetime.datetime.now(datetime.timezone.utc).isoformat(); salt = secrets.token_hex(16)
sig = hmac.new(secret.encode(), (date + salt).encode(), hashlib.sha256).hexdigest()
r = requests.post('<?php echo lt_h($base); ?>/messages/send/', json={'messages': [{'to': '01012345678', 'templateId': '123', 'variables': {'#{이름}': '홍길동'}}]},
                  headers={'Authorization': f'HMAC-SHA256 apiKey={key}, date={date}, salt={salt}, signature={sig}'})
print(r.json())</code></pre>
<pre data-c="curl" style="display:none"><code>DATE=$(date -u +%Y-%m-%dT%H:%M:%SZ); SALT=$(openssl rand -hex 16)
SIG=$(printf "%s%s" "$DATE" "$SALT" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.* //')
curl -X POST '<?php echo lt_h($base); ?>/messages/send/' -H 'Content-Type: application/json' \
  -H "Authorization: HMAC-SHA256 apiKey=$KEY, date=$DATE, salt=$SALT, signature=$SIG" \
  -d '{"messages":[{"to":"01012345678","templateId":"123","variables":{"#{이름}":"홍길동"}}]}'</code></pre>
  </div>

  <div class="lt-card"><h2>API 목록</h2>
    <?php foreach ($eps as $e) { ?>
    <div style="border-top:1px solid #eef1f4;padding:14px 0">
      <div class="ep"><span class="m <?php echo $e[0]; ?>"><?php echo $e[0]; ?></span><code><?php echo lt_h($e[1]); ?></code><b><?php echo lt_h($e[2]); ?></b></div>
      <?php if ($e[3] !== '') echo '<pre style="margin:8px 0 4px"><code>'.lt_h($e[3]).'</code></pre>'; ?>
      <?php if ($e[4] !== '') echo '<div class="lt-muted">'.lt_h($e[4]).'</div>'; ?>
    </div>
    <?php } ?>
  </div>

  <div class="lt-card"><h2>발송 응답 · 오류</h2>
<pre><code>{"groupInfo":{"groupId":"G2612291000AB12CD","status":"SENDING","count":{"total":1,"success":0,"fail":0,"pending":1},"amount":13,...},"failedList":[]}</code></pre>
    <p>결과는 보통 몇 초 안에 확정돼요. <code>/messages/list/?groupId=</code> 로 확인해 주세요. 실패한 건은 충전금을 돌려드려요.</p>
    <table class="lt-table"><tr><th>HTTP</th><th>errorCode</th><th>뜻</th></tr>
      <tr><td>401</td><td>InvalidApiKey · SignatureDoesNotMatch · SignatureDateExpired · DuplicatedSignature</td><td>인증 문제</td></tr>
      <tr><td>402</td><td>NotEnoughBalance</td><td>충전금 부족</td></tr>
      <tr><td>400</td><td>ValidationError · TemplateError · ChannelError · InvalidJSON</td><td>요청 값 확인</td></tr>
      <tr><td>404 / 405 / 409</td><td>NotFound · MethodNotAllowed · InvalidStatus</td><td>주소·방식·상태 확인</td></tr></table>
    <p class="lt-muted" style="margin-top:10px">이용 시 사업자 또는 정당한 권한이 있는 채널로만 보내야 하고, 광고·스팸 발송은 금지예요. 문의: 고객센터 <?php echo lt_h(lt_setting('company_tel', '1688-8559')); ?></p>
  </div>
</div>
<script>document.querySelectorAll('.dv-tabs button').forEach(function(b){b.onclick=function(){document.querySelectorAll('.dv-tabs button').forEach(function(x){x.classList.toggle('on',x===b)});document.querySelectorAll('pre[data-c]').forEach(function(p){p.style.display=p.dataset.c===b.dataset.t?'':'none'})}});</script>
<?php lt_tail();
