<div class="aiz-main-wrapper d-flex flex-column justify-content-center bg-light" style="min-height:100vh">
    <div class="container py-5">
        <div class="mx-auto bg-white border rounded p-4 p-md-5" style="max-width:460px">
            <h1 class="fs-20 fw-700 mb-1">{{ $title }}</h1>
            <p class="fs-13 text-secondary mb-4">{{ $subtitle }}</p>
            @if ($errors->any())
                <div class="alert alert-danger fs-13">{{ $errors->first() }}</div>
            @endif
            {{ $slot }}
            <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
                @csrf
                <button type="submit" class="btn btn-link fs-12 text-secondary p-0">Log out / ចាកចេញ</button>
            </form>
        </div>
    </div>
</div>
