@extends('auth.layouts.authentication')

@section('meta_title', 'Recovery codes')

@section('content')
    @component('auth.two_factor._card', [
        'title' => '2FA is on. Save your recovery codes',
        'subtitle' => 'រក្សាទុកកូដទាំងនេះនៅកន្លែងសុវត្ថិភាព។ កូដនីមួយៗប្រើបានតែម្តង ពេលបាត់ទូរស័ព្ទ។ ទំព័រនេះបង្ហាញតែម្តងប៉ុណ្ណោះ។',
    ])
        <ul class="list-unstyled bg-light border rounded p-3 text-monospace fs-15 mb-4" style="columns:2">
            @foreach ($codes as $code)
                <li class="py-1">{{ $code }}</li>
            @endforeach
        </ul>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-primary btn-block fw-700">I saved them, continue / បន្ត</a>
    @endcomponent
@endsection
