@php
    $product_url = route('computers.show', $computer->id);
    $price = $computer->price;
    $final_price = \App\Utility\CartUtility::discount_calculation($computer, $price);
    $discount_percent = $price > 0 ? round((1 - $final_price / $price) * 100) : 0;

    // Specs live on the variants, or on the stock rows of a simple computer.
    $options = $computer->computer_variants->isNotEmpty() ? $computer->computer_variants : $computer->stocks;
    $spec_labels = ['chip' => '', 'cpu' => translate('CPU'), 'ram' => translate('RAM'), 'storage' => translate('Storage'), 'display' => translate('Display')];
    $specs = collect($spec_labels)
        ->map(function ($label, $field) use ($options) {
            $value = $options->pluck($field)->map(fn ($item) => trim((string) $item))
                ->reject(fn ($item) => in_array(strtolower($item), ['', 'na', 'n/a', '-', 'none']))
                ->unique()->take(2)->implode(' / ');
            // The CPU is stored as a number of cores.
            $value = $field === 'cpu' && is_numeric($value) ? $value . '-core' : $value;
            return $value === '' ? '' : trim($value . ' ' . $label);
        })
        ->filter()->take(4);
    $colors = collect(json_decode($computer->colors ?: '[]', true) ?: [])->filter(fn ($code) => preg_match('/^#[0-9a-f]{3,8}$/i', $code));
    $warranty = $computer->has_warranty ? $computer->warranty : null;
    $placeholder = static_asset('assets/img/placeholder.jpg');
@endphp
<article class="ky-pc">
    <div class="ky-pc__media">
        <a href="{{ $product_url }}" class="ky-pc__photo" tabindex="-1" aria-hidden="true">
            <img src="{{ uploaded_asset($computer->thumbnail_img) ?: $placeholder }}" alt="" loading="lazy" onerror="this.onerror=null;this.src='{{ $placeholder }}';">
        </a>
        @if ($discount_percent > 0)
            <span class="ky-pc__badge is-sale">-{{ $discount_percent }}%</span>
        @else
            <span class="ky-pc__badge">{{ translate('New') }}</span>
        @endif
    </div>

    <div class="ky-pc__body">
        @if ($computer->brand)
            <span class="ky-pc__brand">{{ $computer->brand->getTranslation('name') }}</span>
        @endif
        <h3 class="ky-pc__title"><a href="{{ $product_url }}">{{ $computer->name }}</a></h3>

        @if ($specs->isNotEmpty())
            <ul class="ky-pc__specs">
                @foreach ($specs as $spec)
                    <li>{{ $spec }}</li>
                @endforeach
            </ul>
        @endif

        @if ($colors->isNotEmpty() || $warranty)
            <div class="ky-pc__facts">
                @if ($colors->isNotEmpty())
                    <span class="ky-pc__colors">
                        <span class="ky-pc__label">{{ translate('Color') }}</span>
                        @foreach ($colors->take(5) as $code)
                            <i style="background: {{ $code }}" title="{{ get_single_color_name($code) }}"></i>
                        @endforeach
                    </span>
                @endif
                @if ($warranty)
                    <span><i class="las la-shield-alt" aria-hidden="true"></i>{{ translate('Warranty') }} {{ $warranty->getTranslation('text') }}</span>
                @endif
            </div>
        @endif

        <div class="ky-pc__footer">
            <div class="ky-pc__price">
                @if ($final_price > 0)
                    @if ($options->pluck('price')->filter()->unique()->count() > 1)
                        <small>{{ translate('Starting at') }}</small>
                    @endif
                    <strong>{{ single_price($final_price) }}</strong>
                    @if ($discount_percent > 0)
                        <del>{{ single_price($price) }}</del>
                    @endif
                @else
                    <span class="ky-pc__ask">{{ translate('Contact us for price') }}</span>
                @endif
            </div>
            <a href="{{ $product_url }}" class="ky-pc__cta" aria-label="{{ translate('View details') }}: {{ $computer->name }}">
                <span>{{ translate('View details') }}</span><i class="las la-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</article>
