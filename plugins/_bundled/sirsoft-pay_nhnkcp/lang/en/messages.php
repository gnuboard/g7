<?php

declare(strict_types=1);

return [
    'claim' => [
        'invalid_callback' => 'The callback parameters required to approve the claim payment are missing.',
        'window_failed' => 'The payment window authentication did not complete.',
        'currency_not_supported' => 'NHN KCP claim payments support KRW only.',
        'deposit_not_supported' => 'Claim additional payments do not support deposit-pending methods (virtual account).',
        'compensation_cancel_reason' => 'Automatically cancelled after the claim payment approval was rejected',
        'amount_mismatch' => 'The payment amount does not match the charge, or the charge could not be determined, so the payment was not confirmed (any approved amount is cancelled). Please start the payment again from the claim.',
    ],
    'refund' => [
        'missing_tid' => 'Cannot process refund: transaction number (tno) is missing.',
        'default_reason' => 'Buyer refund request',
        'pg_failed' => 'An error occurred while communicating with the payment gateway. Please try again later.',
        'in_progress' => 'NHN KCP refund is already in progress.',
        'escrow_partial_not_supported' => 'An escrow payment cannot be partially cancelled. Only a full cancellation is possible.',
        'vbank_requires_bank_transfer' => 'A settled virtual account payment cannot be refunded automatically through NHN KCP. Change the refund method to bank transfer and send the money to the customer account directly.',
    ],
    'escrow' => [
        'invoice_required' => 'Please enter the tracking number.',
        'courier_required' => 'Please select a courier.',
    ],
    'errors' => [
        'payment_failed' => 'Payment could not be completed. Please try again in a moment.',
        'vbank_issuance_incomplete' => 'The virtual account issuance details are missing, so the issuance could not be confirmed. Please try the payment again.',
        'wsdl_missing' => 'KCP WSDL file not found: :file',
        'approval_key_error' => 'KCP approval key error [:code]: :message',
        'soap_error' => 'KCP SOAP integration error: :message',
        'mobile_payment_unavailable' => 'Mobile payment is currently unavailable. Please choose another payment method or contact the store.',
        'cli_binary_missing' => 'KCP CLI binary missing: :path',
        'cli_binary_not_executable' => 'KCP CLI binary is not executable. Operator action required (sudo chmod 755 :path)',
        'escrow_delivery_rejected' => 'NHN KCP rejected the escrow delivery registration.',
        'cancel_rejected' => 'NHN KCP rejected the payment cancellation.',
        'escrow_delivery_failed' => 'An error occurred and the escrow delivery registration could not be completed. Please try again later, and check the server log if it keeps failing.',
        // REST API mode: the request was not sent or its result could not be confirmed — shown as-is in admin refund/delivery failure notices
        'rest' => [
            'request_invalid' => 'The request to KCP was not sent because its values are invalid. Please check the order and cancellation details.',
            'tran_cd_missing' => 'The approval was not sent because the payment window returned no request code. Please try the payment again.',
            'unsupported_method' => 'This payment method cannot be approved through the KCP REST API.',
            'partial_amount_invalid' => 'The partial cancellation was not sent because its amount does not match the cancellable amount or the taxable/tax-free split.',
            'trade_registration_unexpected' => 'The mobile payment window was not opened because the KCP trade registration returned an invalid approval key or payment URL.',
            'credentials_unusable' => 'The KCP service certificate or private key cannot be used: :reasons. Please check the credentials under "KCP integration method" in the plugin settings.',
            'result_unknown' => 'The KCP result could not be confirmed. Before trying again, check the result by order number in the KCP merchant admin.',
        ],
    ],
    // Rows of the settings "System check" card (item name, result, remediation) and the payment-server IP source — text built by the server
    'health' => [
        'checked' => 'System check completed.',
        'source' => [
            'public_outbound' => 'Public outbound IP',
            'server_variable' => 'Server IP candidate',
            'unavailable' => 'Needs checking',
        ],
        'exec' => [
            'label' => 'PHP exec() function',
            'ok' => 'CLI can be called',
            'disabled' => 'exec is blocked by disable_functions in php.ini.',
            'disabled_remediation' => "Remove 'exec' from the disable_functions list in php.ini, then restart PHP-FPM (or Apache).\nExample: sudo sed -i 's/disable_functions = .*exec.*/disable_functions =/' /etc/php/8.x/fpm/php.ini && sudo systemctl restart php8.x-fpm",
        ],
        'bin_dir' => [
            'label' => 'CLI binary directory',
            'ok' => 'Directory exists',
            'missing' => 'The bin directory does not exist: :path',
            'missing_remediation' => 'Reinstall the plugin, or copy the CLI binaries provided by KCP into bin/.',
        ],
        'cli' => [
            'label' => 'CLI binary (:arch) — :filename',
            'missing' => 'File not found: :path',
            'missing_remediation' => 'Copy the KCP CLI binary for the current OS (:arch) into bin/. (Bundled with the plugin for the test environment.)',
            'windows' => 'Windows binary — execute permission check skipped',
            'executable' => 'Execute permission OK (:mode)',
            'fixed' => 'Execute permission restored automatically: :before → 0755',
            'not_executable' => 'No execute permission (:before) — automatic fix failed',
            'not_executable_no_permission' => 'No execute permission (:before) — automatic fix skipped because you do not have permission to change plugin settings',
            'not_executable_remediation' => "Grant execute permission to this file:\n  chmod 755 :path\nPrefix it with sudo if you are not the file owner.",
        ],
        'pub_key' => [
            'label' => 'KCP public key (pub.key)',
            'ok' => 'File exists',
            'missing' => 'pub.key file not found: :path',
            'missing_remediation' => 'Copy the pub.key file provided by KCP into bin/. (Bundled with the plugin for the test environment.)',
        ],
        'soap' => [
            'label' => 'PHP SOAP extension',
            'ok' => 'SoapClient available',
            'missing' => 'Mobile payment (SmartPhone Pay) will not work.',
            'missing_remediation' => "Install the PHP SOAP extension and restart PHP-FPM:\nUbuntu/Debian: sudo apt install php8.x-soap && sudo systemctl restart php8.x-fpm\nRHEL/CentOS:   sudo yum install php-soap && sudo systemctl restart php-fpm\nCheck: php -m | grep soap",
        ],
        'wsdl' => [
            'label' => 'WSDL files',
            'ok' => 'Both test and live WSDL files exist',
            'missing' => 'Missing: :files',
            'missing_remediation' => 'Copy the WSDL files provided by KCP into bin/. (One each for test and live.)',
        ],
        'curl' => [
            'label' => 'PHP cURL extension (TLS 1.2)',
            'ok' => 'cURL with TLS 1.2 is available',
            'missing' => 'Cannot talk to the KCP REST API.',
            'missing_remediation' => "Install the PHP cURL extension and restart PHP-FPM:\nUbuntu/Debian: sudo apt install php8.x-curl && sudo systemctl restart php8.x-fpm\nCheck: php -m | grep curl",
        ],
        'openssl' => [
            'label' => 'PHP OpenSSL extension',
            'ok' => 'OpenSSL is available',
            'missing' => 'Cannot read the service certificate or sign cancel requests.',
            'missing_remediation' => 'Enable the PHP OpenSSL extension and restart PHP-FPM. (extension=openssl in php.ini)',
        ],
        'rest_credentials' => [
            'label' => 'Service certificate and private key (REST)',
            'ok' => 'Usable — until :valid_to (:days days left)',
            'invalid' => 'Payments and cancellations cannot be sent: :reasons',
            'invalid_remediation' => 'Enter the service certificate, private key and password for the current mode (test/live) in the "KCP Integration Method" section below and save. Live credentials are issued in the KCP partner admin → Technical Center → Certificate Center → KCP-PG API.',
            'expiring' => 'Expires on :valid_to (:days days left).',
            'expiring_remediation' => 'Issue a new service certificate in the KCP partner admin and replace it. Payments and cancellations stop once it expires.',
            'public_test_label' => 'Using the KCP public test certificate',
            'ok_public_test' => ':label — valid until :valid_to (:days days left). Test mode uses the KCP public test certificate and private key bundled with the plugin. Register your store certificate and private key before switching to live.',
        ],
        'legacy' => [
            'label' => 'KCP integration method — legacy',
            'deprecated' => 'The legacy method that talks to KCP through server-side binaries (pp_cli) and SOAP is removed in 2.0.0.',
            'deprecated_remediation' => 'Get a service certificate and private key from KCP and switch to the REST API in the "KCP Integration Method" section below. REST needs no binaries on the server.',
        ],
    ],
    'settings' => [
        'redirect_url_format' => 'The post-payment redirect address must start with {shopBase}, /, http:// or https:// and cannot contain spaces. Protocol-relative //addresses and javascript: are not allowed.',
        'rest_credentials_invalid' => 'Switching to the REST API needs a usable service certificate and private key for the current mode: :reasons',
        'credential_errors' => [
            'cert_missing' => 'the service certificate is missing',
            'cert_invalid' => 'the service certificate is not a valid PEM certificate',
            'cert_expired' => 'the service certificate has expired',
            'cert_not_yet_valid' => 'the service certificate is not valid yet',
            'key_missing' => 'the private key is missing',
            'key_invalid' => 'the private key cannot be opened (check the password)',
            'key_not_rsa' => 'the private key is not an RSA key',
            'key_mismatch' => 'the private key does not match the service certificate',
        ],
    ],
    'kcp_frame' => [
        // Field label for the PC payment frame request (공개 #158) — validation failures return an empty 400.
        'sdk' => 'payment window SDK URL',
    ],
    // Cancel reason sent to KCP when closing the virtual account of an order cancelled before deposit
    'vbank_close_reason' => 'Order cancelled before deposit',
    // Error messages of the payment screen and PG integration APIs
    'responses' => [
        'amount_mismatch' => 'Payment amount does not match the order amount.',
        'claim_amount_mismatch' => 'Payment amount does not match the claim payment amount.',
        'personal_payment_not_found' => 'Personal payment not found.',
        'personal_payment_not_payable' => 'This personal payment is not awaiting payment.',
        'claim_approval_forbidden' => 'You cannot request a NHN KCP approval key for this claim payment.',
        'order_approval_forbidden' => 'You cannot request a NHN KCP approval key for this order.',
        'approval_key_failed' => 'Failed to prepare the NHN KCP payment. :reason',
        'claim_deposit_not_supported' => 'Claim additional payments do not support deposit-pending methods (virtual account).',
        'claim_payment_not_found' => 'Claim payment not found.',
        'claim_payment_not_payable' => 'This claim payment cannot be paid.',
        'currency_not_chargeable' => 'The charge cannot be calculated in the payment currency.',
        'guest_verification_failed' => 'Guest order verification failed.',
        'krw_only' => 'NHN KCP supports KRW payments only.',
        'order_not_found' => 'Order not found.',
        'order_not_retryable' => 'This order cannot be paid again with NHN KCP.',
        // 이커머스가 고객 안내 사유(쿠폰 사용 불가·할인 한도 소진)로 재결제를 막았을 때 — 이커머스의 안내 문구를 그대로 싣는다
        'retry_blocked' => ':message',
        'ownership_verification_failed' => 'Order ownership verification failed.',
        'too_many_requests' => 'Too many requests. Please try again later.',
        'vbank_session_failed' => 'Failed to prepare the virtual account payment. Please try again later.',
    ],
    'settings_validation' => [
        'live_site_cd_required' => 'Enter the live site code to use live mode.',
    ],
];
