<?php
/*
 * QR 승인 로그인 - 설정 파일
 * 숫자만 바꾸면 됩니다. 잘 모르겠으면 그대로 두세요.
 */
if (!defined('_GNUBOARD_')) exit;

// QR 사용 여부 (false 로 바꾸면 QR 로그인이 즉시 꺼집니다)
$qrl_cfg['enabled']          = true;

// QR 로그인을 쓸 수 있는 최소 회원레벨 (2 = 일반회원 전체)
$qrl_cfg['min_level']        = 2;

// 최고관리자도 QR 로그인 허용 여부
$qrl_cfg['allow_admin']      = true;

// QR 유효시간 (초) - 120 = 2분
$qrl_cfg['ttl']              = 120;

// 같은 IP 에서 10분 동안 QR 을 새로 만들 수 있는 최대 횟수 (카페 등 공용 IP 고려)
$qrl_cfg['max_create_10min'] = 30;

// 한 QR 에서 숫자를 틀릴 수 있는 횟수 (넘으면 그 QR 은 폐기)
$qrl_cfg['max_code_fail']    = 3;

// 한 회원이 10분 동안 승인 시도할 수 있는 최대 횟수
$qrl_cfg['max_approve_10min'] = 10;

// 기록 보관 기간 (일)
$qrl_cfg['keep_days']        = 90;
