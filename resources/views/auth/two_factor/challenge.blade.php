@extends('auth.layouts.authentication')

@section('meta_title', 'Two-factor authentication')

@section('content')
    @component('auth.two_factor._card', [
        'title' => 'Two-factor authentication',
        'subtitle' => 'បញ្ចូលលេខកូដ ៦ ខ្ទង់ពី Authenticator app របស់អ្នក។',
    ])
        <form method="POST" action="{{ route('admin.2fa.verify') }}">
            @csrf
            <label class="fs-13 fw-600" for="code">6-digit code / លេខកូដ ៦ ខ្ទង់</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                   class="form-control form-control-lg mb-3" autofocus>
            <details class="mb-3">
                <summary class="fs-12 text-secondary">Lost your phone? Use a recovery code / ប្រើ recovery code</summary>
                <input name="recovery_code" type="text" maxlength="20" autocomplete="off" class="form-control mt-2" placeholder="XXXXX-XXXXX">
            </details>
            <button type="submit" class="btn btn-primary btn-block fw-700">Verify / ផ្ទៀងផ្ទាត់</button>
        </form>
    @endcomponent
@endsection
