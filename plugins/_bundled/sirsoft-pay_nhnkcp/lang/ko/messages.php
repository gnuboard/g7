<?php

declare(strict_types=1);

return [
    'claim' => [
        'invalid_callback' => '클레임 결제 승인에 필요한 콜백 파라미터가 없습니다.',
        'window_failed' => '결제창 인증이 완료되지 않았습니다.',
        'currency_not_supported' => 'NHN KCP 클레임 결제는 KRW 결제만 지원합니다.',
        'deposit_not_supported' => '클레임 추가결제는 입금 대기 방식(가상계좌)을 지원하지 않습니다.',
        'compensation_cancel_reason' => '클레임 결제 승인 거절에 따른 자동 취소',
        'amount_mismatch' => '결제 금액이 청구액과 맞지 않거나 청구액을 확인할 수 없어 결제를 확정하지 않았습니다(승인된 금액은 취소됩니다). 신청서에서 결제를 다시 시작해 주세요.',
    ],
    'refund' => [
        'missing_tid' => '거래번호(tno)가 없어 환불을 진행할 수 없습니다.',
        'default_reason' => '구매자 환불 요청',
        'pg_failed' => '결제대행사와 통신하는 중 오류가 발생했습니다. 잠시 후 다시 시도해 주세요.',
        'in_progress' => 'NHN KCP 환불이 이미 처리 중입니다.',
        'escrow_partial_not_supported' => '에스크로 결제는 부분 취소할 수 없습니다. 전액 취소만 할 수 있습니다.',
        'vbank_requires_bank_transfer' => '입금이 끝난 가상계좌 결제는 NHN KCP 로 자동 환불할 수 없습니다. 환불 수단을 계좌 환불로 바꿔 고객 계좌로 직접 송금해 주세요.',
    ],
    'escrow' => [
        'invoice_required' => '운송장번호를 입력해주세요.',
        'courier_required' => '택배사를 선택해주세요.',
    ],
    'errors' => [
        'payment_failed' => '결제 처리에 실패했습니다. 잠시 후 다시 시도해 주세요.',
        'vbank_issuance_incomplete' => '가상계좌 발급 정보가 없어 발급을 확인하지 못했습니다. 결제를 다시 진행해 주세요.',
        'wsdl_missing' => 'KCP WSDL 파일이 없습니다: :file',
        'approval_key_error' => 'KCP 승인키 오류 [:code]: :message',
        'soap_error' => 'KCP SOAP 연동 오류: :message',
        'mobile_payment_unavailable' => '현재 모바일 결제를 이용할 수 없습니다. 다른 결제수단을 선택하거나 쇼핑몰에 문의해 주세요.',
        'cli_binary_missing' => 'KCP CLI 바이너리 누락: :path',
        'cli_binary_not_executable' => 'KCP CLI 바이너리 실행 권한 부족 — 운영자 조치 필요 (sudo chmod 755 :path)',
        'escrow_delivery_rejected' => 'NHN KCP 가 에스크로 배송 등록을 거절했습니다.',
        'cancel_rejected' => 'NHN KCP 가 결제 취소를 거절했습니다.',
        'escrow_delivery_failed' => '에스크로 배송 등록 중 오류가 발생해 등록을 마치지 못했습니다. 잠시 후 다시 시도하고, 계속 실패하면 서버 로그를 확인해 주세요.',
        // REST API 연동 방식에서 요청을 보내지 않았거나 결과를 확인하지 못했을 때 — 관리자 환불·배송등록 실패 안내에 그대로 보인다
        'rest' => [
            'request_invalid' => 'KCP 로 보낼 요청 값이 올바르지 않아 요청을 보내지 않았습니다. 주문·취소 정보를 확인해 주세요.',
            'tran_cd_missing' => '결제창 응답에 요청 코드가 없어 승인을 보내지 않았습니다. 결제를 다시 진행해 주세요.',
            'unsupported_method' => '이 결제수단은 KCP REST API 로 승인할 수 없습니다.',
            'partial_amount_invalid' => '부분취소 금액이 취소 가능 금액이나 과세·비과세 구분과 맞지 않아 요청을 보내지 않았습니다.',
            'trade_registration_unexpected' => 'KCP 거래등록 응답의 승인키나 결제창 주소가 올바르지 않아 모바일 결제창을 열지 않았습니다.',
            'credentials_unusable' => 'KCP 서비스 인증서·개인키를 쓸 수 없습니다: :reasons. 플러그인 설정의 「KCP 연동 방식」에서 인증 자료를 확인해 주세요.',
            'result_unknown' => 'KCP 의 처리 결과를 확인하지 못했습니다. 다시 시도하기 전에 KCP 상점관리자에서 주문번호로 결과를 확인해 주세요.',
        ],
    ],
    // 설정 화면 「시스템 점검」 카드의 항목 줄(항목 이름·결과·조치 안내)과 결제서버 IP 출처 — 서버가 만들어 보내는 문구
    'health' => [
        'checked' => '시스템 점검을 마쳤습니다.',
        'source' => [
            'public_outbound' => '공인 송신 IP',
            'server_variable' => '서버 IP 후보',
            'unavailable' => '확인 필요',
        ],
        'exec' => [
            'label' => 'PHP exec() 함수',
            'ok' => 'CLI 호출 가능',
            'disabled' => 'php.ini 의 disable_functions 에서 exec 가 차단되어 있습니다.',
            'disabled_remediation' => "php.ini 에서 disable_functions 목록에서 'exec' 를 제거한 뒤 PHP-FPM(또는 Apache) 을 재시작하세요.\n예: sudo sed -i 's/disable_functions = .*exec.*/disable_functions =/' /etc/php/8.x/fpm/php.ini && sudo systemctl restart php8.x-fpm",
        ],
        'bin_dir' => [
            'label' => 'CLI 바이너리 디렉토리',
            'ok' => '디렉토리 존재',
            'missing' => 'bin 디렉토리가 없습니다: :path',
            'missing_remediation' => '플러그인을 재설치하거나, KCP 에서 제공한 CLI 바이너리를 bin/ 에 복사하세요.',
        ],
        'cli' => [
            'label' => 'CLI 바이너리 (:arch) — :filename',
            'missing' => '파일이 없습니다: :path',
            'missing_remediation' => '현재 OS(:arch)에 해당하는 KCP CLI 바이너리를 bin/ 에 복사하세요. (테스트 환경은 플러그인 기본 제공)',
            'windows' => 'Windows 바이너리 — 실행 권한 검사 생략',
            'executable' => '실행 권한 OK (:mode)',
            'fixed' => '실행 권한 자동 복구됨: :before → 0755',
            'not_executable' => '실행 권한 없음 (:before) — 자동 복구 실패',
            'not_executable_no_permission' => '실행 권한 없음 (:before) — 플러그인 설정 수정 권한이 없어 자동 복구를 하지 않았습니다',
            'not_executable_remediation' => "이 파일에 실행 권한을 부여하세요:\n  chmod 755 :path\n파일 소유자가 아니면 앞에 sudo 를 붙이세요.",
        ],
        'pub_key' => [
            'label' => 'KCP 공개키 (pub.key)',
            'ok' => '파일 존재',
            'missing' => 'pub.key 파일이 없습니다: :path',
            'missing_remediation' => 'KCP 에서 제공받은 pub.key 파일을 bin/ 에 복사하세요. (테스트 환경은 플러그인 기본 제공)',
        ],
        'soap' => [
            'label' => 'PHP SOAP 확장',
            'ok' => 'SoapClient 사용 가능',
            'missing' => '모바일 결제 (SmartPhone Pay) 가 동작하지 않습니다.',
            'missing_remediation' => "PHP SOAP 확장을 설치하고 PHP-FPM 을 재시작하세요:\nUbuntu/Debian: sudo apt install php8.x-soap && sudo systemctl restart php8.x-fpm\nRHEL/CentOS:   sudo yum install php-soap && sudo systemctl restart php-fpm\n확인: php -m | grep soap",
        ],
        'wsdl' => [
            'label' => 'WSDL 파일',
            'ok' => '테스트/라이브 WSDL 모두 존재',
            'missing' => '누락: :files',
            'missing_remediation' => 'KCP 에서 제공받은 WSDL 파일을 bin/ 에 복사하세요. (테스트/라이브 별로 두 개)',
        ],
        'curl' => [
            'label' => 'PHP cURL 확장 (TLS 1.2)',
            'ok' => 'cURL 과 TLS 1.2 사용 가능',
            'missing' => 'KCP REST API 와 통신할 수 없습니다.',
            'missing_remediation' => "PHP cURL 확장을 설치하고 PHP-FPM 을 재시작하세요:\nUbuntu/Debian: sudo apt install php8.x-curl && sudo systemctl restart php8.x-fpm\n확인: php -m | grep curl",
        ],
        'openssl' => [
            'label' => 'PHP OpenSSL 확장',
            'ok' => 'OpenSSL 사용 가능',
            'missing' => '서비스 인증서를 읽거나 취소 요청에 서명할 수 없습니다.',
            'missing_remediation' => 'PHP OpenSSL 확장을 켜고 PHP-FPM 을 재시작하세요. (php.ini 의 extension=openssl)',
        ],
        'rest_credentials' => [
            'label' => '서비스 인증서·개인키 (REST)',
            'ok' => '사용 가능 — :valid_to 까지 (:days일 남음)',
            'invalid' => '결제·취소를 보낼 수 없습니다: :reasons',
            'invalid_remediation' => '아래 「KCP 연동 방식」 구역에 현재 모드(테스트/라이브)의 서비스 인증서·개인키·비밀번호를 넣고 저장하세요. 운영용은 KCP 파트너관리자 → 기술관리센터 → 인증센터 → KCP-PG API 에서 발급합니다.',
            'expiring' => ':valid_to 에 만료됩니다 (:days일 남음).',
            'expiring_remediation' => 'KCP 파트너관리자에서 서비스 인증서를 다시 발급받아 바꿔 넣으세요. 만료되면 결제·취소가 멈춥니다.',
            'public_test_label' => 'KCP 공개 테스트 인증서 사용 중',
            'ok_public_test' => ':label — :valid_to 까지 (:days일 남음). 테스트 모드는 플러그인에 들어 있는 KCP 공개 테스트 인증서·개인키를 씁니다. 라이브로 바꾸기 전에 상점 인증서·개인키를 등록하세요.',
        ],
        'legacy' => [
            'label' => 'KCP 연동 방식 — 기존 방식',
            'deprecated' => '서버에서 실행파일(pp_cli)과 SOAP 으로 통신하는 기존 방식은 2.0.0 에서 제거됩니다.',
            'deprecated_remediation' => 'KCP 에서 서비스 인증서·개인키를 발급받아 아래 「KCP 연동 방식」 구역에서 REST API 로 바꾸세요. REST 는 서버에 실행파일이 필요 없습니다.',
        ],
    ],
    'settings' => [
        'redirect_url_format' => '결제 후 이동 주소는 {shopBase}, / 또는 http(s):// 로 시작해야 하며 공백을 넣을 수 없습니다. 다른 사이트로 보내는 //주소 와 javascript: 는 쓸 수 없습니다.',
        'rest_credentials_invalid' => 'REST API 로 바꾸려면 현재 모드의 서비스 인증서와 개인키가 필요합니다: :reasons',
        'credential_errors' => [
            'cert_missing' => '서비스 인증서가 없습니다',
            'cert_invalid' => '서비스 인증서 형식이 올바르지 않습니다',
            'cert_expired' => '서비스 인증서가 만료됐습니다',
            'cert_not_yet_valid' => '서비스 인증서의 사용 시작일이 지나지 않았습니다',
            'key_missing' => '개인키가 없습니다',
            'key_invalid' => '개인키를 열 수 없습니다(비밀번호를 확인하세요)',
            'key_not_rsa' => '개인키가 RSA 키가 아닙니다',
            'key_mismatch' => '개인키가 서비스 인증서와 짝이 맞지 않습니다',
        ],
    ],
    'kcp_frame' => [
        // PC 결제창 프레임 요청 항목명(공개 #158) — 검증 실패는 빈 400 이라 화면에 나가지 않지만 항목명은 둔다.
        'sdk' => '결제창 SDK 주소',
    ],
    // 입금 전에 취소된 주문의 가상계좌 발급 취소 사유(KCP 로 보내는 취소 사유) — 이커머스 문구와 같은 값
    'vbank_close_reason' => '입금 전 주문 취소',
    // 결제 화면·결제대행사 연동 API 의 오류 응답 문구
    'responses' => [
        'amount_mismatch' => '결제 금액이 주문 금액과 일치하지 않습니다.',
        'claim_amount_mismatch' => '결제 금액이 청구 결제 금액과 일치하지 않습니다.',
        'personal_payment_not_found' => '개인결제를 찾을 수 없습니다.',
        'personal_payment_not_payable' => '결제 대기 중인 개인결제가 아니라 결제를 진행할 수 없습니다.',
        'claim_approval_forbidden' => '이 청구 결제의 NHN KCP 승인키를 요청할 수 없습니다.',
        'order_approval_forbidden' => '이 주문의 NHN KCP 승인키를 요청할 수 없습니다.',
        'approval_key_failed' => 'NHN KCP 결제를 준비하지 못했습니다. :reason',
        'claim_deposit_not_supported' => '클레임 추가결제는 입금 대기 방식(가상계좌)을 지원하지 않습니다.',
        'claim_payment_not_found' => '청구 결제를 찾을 수 없습니다.',
        'claim_payment_not_payable' => '결제할 수 없는 청구 결제입니다.',
        'currency_not_chargeable' => '결제 통화로 청구액을 계산할 수 없습니다.',
        'guest_verification_failed' => '비회원 주문 확인에 실패했습니다.',
        'krw_only' => 'NHN KCP 는 원화 결제만 지원합니다.',
        'order_not_found' => '주문을 찾을 수 없습니다.',
        'order_not_retryable' => '다시 결제할 수 없는 주문입니다.',
        // 이커머스가 고객 안내 사유(쿠폰 사용 불가·할인 한도 소진)로 재결제를 막았을 때 — 이커머스의 안내 문구를 그대로 싣는다
        'retry_blocked' => ':message',
        'ownership_verification_failed' => '주문 소유자 확인에 실패했습니다.',
        'too_many_requests' => '요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.',
        'vbank_session_failed' => '가상계좌 결제를 준비하지 못했습니다. 잠시 후 다시 시도해 주세요.',
    ],
    'settings_validation' => [
        'live_site_cd_required' => '실사용(운영) 모드에서는 라이브 사이트 코드를 입력해 주세요.',
    ],
];
