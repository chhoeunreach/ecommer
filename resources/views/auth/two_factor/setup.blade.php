@extends('auth.layouts.authentication')

@section('meta_title', 'Set up two-factor authentication')

@section('content')
    @component('auth.two_factor._card', [
        'title' => 'Set up two-factor authentication',
        'subtitle' => 'ដាក់ 2FA សម្រាប់គណនី admin/staff។ Scan QR ខាងក្រោមដោយ Google Authenticator, Microsoft Authenticator ឬ Authy។',
    ])
        <div class="text-center mb-3">{!! $qr !!}</div>
        <p class="fs-12 text-secondary mb-1">Can't scan? Enter this key manually:</p>
        <p class="fs-14 fw-700 text-monospace mb-4" style="word-break:break-all">{{ trim(chunk_split($secret, 4, ' ')) }}</p>
        <form method="POST" action="{{ route('admin.2fa.confirm') }}">
            @csrf
            <label class="fs-13 fw-600" for="code">6-digit code / លេខកូដ ៦ ខ្ទង់</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                   class="form-control form-control-lg mb-3" required autofocus>
            <button type="submit" class="btn btn-primary btn-block fw-700">Confirm / បញ្ជាក់</button>
        </form>
    @endcomponent
@endsection
