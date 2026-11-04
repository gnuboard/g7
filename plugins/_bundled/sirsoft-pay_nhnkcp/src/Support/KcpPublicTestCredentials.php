<?php

declare(strict_types=1);

namespace Plugins\Sirsoft\PayNhnkcp\Support;

/**
 * KCP 공개 테스트 서비스 인증서·개인키 — 테스트 모드에서 운영자가 테스트 인증 자료를 넣지 않았을 때 쓰는 대체값.
 *
 * KCP 개발자센터가 누구에게나 같은 값으로 내려주는 파일(splCert.pem·splPrikeyPKCS8.pem)과 공개 비밀번호다.
 * 테스트 사이트코드(T0000 일반·T0007 에스크로) 전용이라 노출돼도 위험이 없다 — 2026-11-03 KCP 테스트 서버에서
 * 두 코드 모두 이 인증서로 승인·취소가 통과했다. 발급 spl.kcp.co.kr, 대상 2021062910000024, 유효 2026-06-29 ~ 2031-06-28.
 * KCP 가 재발급하면 두 상수를 새 다운로드본으로 바꾼다(`KcpCredentialServiceTest` 가 대상·만료일을 잠근다).
 *
 * PEM 파일 대신 상수로 두는 이유: 저장소 `.gitignore` 가 `*.pem` 을 모두 제외한다.
 * PO 결정(2026-11-04): 테스트 인증 자료는 고정값이라 입력하게 하지 않는다.
 */
final class KcpPublicTestCredentials
{
    /** KCP 공개 테스트 인증서 비밀번호 (KCP 개발자센터 공개값) */
    public const PASSWORD = 'changeit';

    /** 대체값을 쓴 인증 자료의 출처 표시 */
    public const SOURCE = 'public_test';

    /** 운영자가 넣은(설정에 저장된) 인증 자료의 출처 표시 */
    public const SOURCE_STORED = 'stored';

    private const CERT_PEM = <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIDgTCCAmmgAwIBAgIHBzKxiAs+9jANBgkqhkiG9w0BAQsFADBzMQswCQYDVQQGE
wJLUjEOMAwGA1UECAwFU2VvdWwxEDAOBgNVBAcMB0d1cm8tZ3UxFTATBgNVBAoMDE
5ITktDUCBDb3JwLjETMBEGA1UECwwKSVQgQ2VudGVyLjEWMBQGA1UEAwwNc3BsLmt
jcC5jby5rcjAeFw0yNjA2MjkwNjEwNTdaFw0zMTA2MjgwNjEwNTdaMHAxCzAJBgNV
BAYTAktSMQ4wDAYDVQQIDAVTZW91bDEQMA4GA1UEBwwHR3Vyby1ndTERMA8GA1UEC
gwITG9jYWxXZWIxETAPBgNVBAsMCERFVlBHV0VCMRkwFwYDVQQDDBAyMDIxMDYyOT
EwMDAwMDI0MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAppkVQkU4SwN
TYbIUaNDVhu2w1uvG4qip0U7h9n90cLfKymIRKDiebLhLIVFctuhTmgY7tkE7yQTN
kD+jXHYufQ/qj06ukwf1BtqUVru9mqa7ysU298B6l9v0Fv8h3ztTYvfHEBmpB6AoZ
DBChMEua7Or/L3C2vYtU/6lWLjBT1xwXVLvNN/7XpQokuWq0rnjSRThcXrDpWMbqY
YUt/CL7YHosfBazAXLoN5JvTd1O9C3FPxLxwcIAI9H8SbWIQKhap7JeA/IUP1Vk4K
/o3Yiytl6Aqh3U1egHfEdWNqwpaiHPuM/jsDkVzuS9FV4RCdcBEsRPnAWHz10w8CX
7e7zdwIDAQABox0wGzAOBgNVHQ8BAf8EBAMCB4AwCQYDVR0TBAIwADANBgkqhkiG9
w0BAQsFAAOCAQEAt8c1yT65AP32LOAaADoPelluhBgFVYEiFNOTTjO34ZO5X17ySA
zQmIKc+3K4TesH46zSe1F91CBvBLjUCvWgzrycevdtqinOgDkN3J9zSGc5aw5sRIS
rK4mdQ/Hx/TtT6mc2jiuJo4k6iBWWMtJnCOHl9urei3HIMR8quRIHMCFDfCpkjXez
EUvM3kw6TCCeTkII7K+RZxQRyhI1xJzLsCMl1I9H+Znt/aBjFz4MWayXmE6yFZ+Gp
T+BL5lG/J9PSUQLb5mVp7+PXJhepSQRYDYrvtX5oL8J6CZz91K8gxJxD2qX1AI72P
ej4M9lVDLGtvVfndE4bazMZEyj2O42hw==
-----END CERTIFICATE-----
PEM;

    private const PRIVATE_KEY_PEM = <<<'PEM'
-----BEGIN ENCRYPTED PRIVATE KEY-----
MIIE9jAoBgoqhkiG9w0BDAEDMBoEFFvH6G3SXuphZHSeeCUXxFRrK+EYAgIIAASC
BMghqwqvkan1kJMkUHnr4qhOKVSHuKgYDYh1rOQDwXS0Ln78pEug3l+2ox5TgAHp
RscUP84VVYRt5RnLP7VzsopYEHUsbD5onrC2DEVelV2imToKy91DntXzmJ54xGUL
q8vYACGStPsvZGvYlmfkCpmz0fYW8pZfPddCS6QRNBlalWHomN/E3dT7XUmudTGa
GJTQRtCDbnSdXkvQv2BLx7Y+lwnDo591MoqnbZ+gwj+a8aGKQF58y4HwjNzR7DTv
fe4pCrMNUo3i5SvAajlALuhKBxL/wRvStpe8xF8B+YZai0RU5wSgEd/+OS5uz/wU
4UTPHE2RrP6yDFacKRKHx76JTcxHHfGbjB8Wd73yL20wW11/Sh7To/HkiDJhQD1M
QP2d4cmFKQoKL9XiHYH9igBYqmtTkupFmaine+gRqKQy65RhHAVZYoX074VNL/eI
eMH+QDv/7Yd1SwXytqM12OSdCQCfETbDDNIMkLkny+ku9SY/1cEWB6Is0IfMz/b2
FKZt1zTWIwrqbRP91CCiEBekWs2JScnQ1scwIMg6stCF8c4ORz14Apc/wLdGN3MY
nx0BuJpL5ACSlMl6KueaE26MHHn6KaSV2SHCO6xH/YXLT+Mc5gWi5ax4+GrD9k/3
/bP/ie8EZFpO7PNyvYvJVhT2CZPWZiyBX43mxqqHp9j7EyXEdlI2qHxWHfCTSrix
2jVb2HkjCsIdOTAd7BT6bCrCVww07V6Q5QYwi4+wLd8KK92850sKxKZi39zrQdvr
HktG8qC2sFMNCI8AHcEQ34XkC+GfgFJdJVlmddVAkrW61X/pnkk3IOmOvIW7y30M
2lFpNMzDLmwEFfxMQC1HBev1FLRvs0LHEatv+v8gvRw7GdK0C5GsemStQJCuxqTT
RjMdyCXOiS9q1hF8AfTuWWFiSVi8jLe4HBAjAr8uGBcTlb7dZEd3GaugFSKjOFuR
S8LGAOf6ZzCjm4K7zJ2k56zolPc7azMHLVWEnYMuDHEJH7HY+zyumOCROil2nab8
ngQmeWwviRM283CwjmikZUdUlWYg9eOVZHYPThDSEoCiOn7XwgT1LZzTo3o9eiBJ
8/VPTJ4xnfaL0/9/GUDLyL6NM6Z98SwySutqWWT4QXpTEVacu736m7+OwtOTs/gZ
do1uUXj1HnEdgBRhoW+Y/7n2aNkUm9d5tGKLMzfvmttNiLgDbN4y7fL8wtHLwOJy
nz8cQWBOOSBp1Kem+7Y679FsNis7AabD28VajhrndnWZd0KSPF2NPOFoBGxGo0lm
JJlTev5FBblIWCC9sbIkNQSeGhJoeS0pWbuOKFqXLC80nXBV3047b526ih/0ZsfP
Ztn6g62d2aOUkC3UFgpLqRgzOmjUfGjmXuCe9WoZvKIrmu2ZNxgYZc6sgyCt0HWZ
ufzz+ZUhE27fBd3fEElc2nutaZ3cNHWFldeVeFO2UzGFrUbqN9F9/IoJFRNMVbGw
PlBnHdlZ5C1ct17WW+SeWKwuDJmUPOEcPos+1V5g3HdrvkiTI46cggg6rbhmiFjg
X//1O+m2cpj7v4IZN1YNyle+zw3eSThES84olm1pdZWEl60Ls8suzWi0IldMEv88
mJEySEAzL/hYgScJTHV/d6JDR02ERNGaaig=
-----END ENCRYPTED PRIVATE KEY-----
PEM;

    /**
     * KCP 공개 테스트 서비스 인증서 PEM.
     *
     * @return string 인증서 PEM
     */
    public static function certPem(): string
    {
        return self::CERT_PEM;
    }

    /**
     * KCP 공개 테스트 개인키(암호화 PKCS8) PEM.
     *
     * @return string 개인키 PEM
     */
    public static function privateKeyPem(): string
    {
        return self::PRIVATE_KEY_PEM;
    }

    /**
     * 실제로 쓸 인증 자료를 고른다 — 테스트 모드이고 인증서·개인키가 둘 다 비어 있을 때만 공개 테스트 자료로 바꾼다.
     *
     * 하나만 넣은 경우는 메우지 않는다(짝이 맞지 않는 조합을 만들지 않게 — 검사가 빠진 쪽을 알린다). 라이브 모드는 언제나 저장값.
     *
     * @param  bool  $isTestMode  테스트 모드 여부
     * @param  string  $certPem  저장(입력)된 인증서 PEM
     * @param  string  $keyPem  저장(입력)된 개인키 PEM
     * @param  string  $password  저장(입력)된 개인키 비밀번호
     * @return array{cert: string, key: string, password: string, source: string} 쓸 인증 자료와 출처
     */
    public static function resolve(bool $isTestMode, string $certPem, string $keyPem, string $password): array
    {
        if ($isTestMode && trim($certPem) === '' && trim($keyPem) === '') {
            return ['cert' => self::CERT_PEM, 'key' => self::PRIVATE_KEY_PEM, 'password' => self::PASSWORD, 'source' => self::SOURCE];
        }

        return ['cert' => $certPem, 'key' => $keyPem, 'password' => $password, 'source' => self::SOURCE_STORED];
    }
}
