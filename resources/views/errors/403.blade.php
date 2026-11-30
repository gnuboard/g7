@php
    // IP 접근 제한으로 막힌 요청은 관리자 영역이라도 홈 버튼을 사이트 루트로 보낸다 —
    // '/admin' 은 방금 막힌 바로 그 영역이라 눌러도 같은 화면으로 돌아온다.
    $ipRestricted = ($ipRestricted ?? false) === true;
    // 차단 목록에 걸린 요청은 "허용 밖" 과 다른 문구를 쓴다(운영자가 일부러 막은 IP).
    $ipBlocked = $ipRestricted && (($ipBlocked ?? false) === true);
    $ipKey = $ipBlocked ? 'errors.ip_blocked' : 'errors.ip_restricted';
    $homeUrl = $ipRestricted ? '/' : (str_starts_with(request()->path(), 'admin') ? '/admin' : '/');
@endphp

@extends('errors.layout')

@section('code', '403')
@section('title', $ipRestricted ? __($ipKey.'.title') : __('errors.403.title'))
@section('message', $ipRestricted ? __($ipKey.'.message') : __('errors.403.message'))

@if ($ipRestricted && filled($clientIp ?? null))
    @section('extra')
        <p class="error-message error-message--mono">
            {{ __('errors.ip_restricted.client_ip', ['ip' => $clientIp]) }}
        </p>
    @endsection
@endif
