@extends('frontend.layouts.app')

@section('content')
<style>
    /* Shadcn UI Inspired Styles for Frontend */
    .shadcn-section {
        background-color: #f8fafc;
        min-height: calc(100vh - 200px);
        padding: 4rem 0;
    }
    .shadcn-header-title {
        font-size: 2.25rem;
        font-weight: 700;
        color: #0f172a;
        letter-spacing: -0.025em;
        margin-bottom: 0.5rem;
    }
    .shadcn-header-subtitle {
        font-size: 1.125rem;
        color: #64748b;
        margin-bottom: 3rem;
    }
</style>

<main class="ky-accessories-page">
<section class="shadcn-section">
    <div class="container">
        <div class="text-center ky-accessories-page__head">
            <h1 class="shadcn-header-title">{{ translate('Our Accessories') }}</h1>
            <p class="shadcn-header-subtitle">{{ translate('Explore our premium collection of accessories designed just for you.') }}</p>
        </div>

        <div class="row gutters-16 row-cols-xxl-6 row-cols-xl-5 row-cols-lg-4 row-cols-md-3 row-cols-2 justify-content-center" id="accessories-grid">
            @forelse ($accessories as $accessory)
                <div class="col ky-accessory-item listing-product-card mb-3">
                    @include('frontend.' . get_setting('homepage_select') . '.partials.home_accessory_box', ['accessory' => $accessory])
                </div>
            @empty
                <div class="col-12 text-center py-5">
                    <h5 class="text-muted">{{ translate('No accessories found.') }}</h5>
                </div>
            @endforelse
        </div>

        <div class="aiz-pagination mt-4">
            {{ $accessories->links() }}
        </div>
    </div>
</section>
</main>

@endsection
