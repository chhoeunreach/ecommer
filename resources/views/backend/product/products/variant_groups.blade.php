{{-- Variants on the create page: one group per color. Rows for new colors are added in the browser. --}}
@php
    $values = fn ($attribute) => \App\Models\AttributeValue::whereHas('attribute', fn ($query) => $query->where('name', $attribute))->pluck('value')->unique();
    $shared = [
        'conditionValues' => $values('Condition'),
        'countryValues' => $values('Code country'),
        'warranties' => \App\Models\Warranty::all(),
    ];
@endphp
@foreach (\App\Models\Color::whereIn('code', (array) request('colors'))->orderBy('id')->get()->unique('code')->sortBy('name') as $color)
    @php
        // Same key as ProductStockService::store().
        $fieldKey = md5($color->name);
        // Keyed by color id, so values survive when the color is renamed.
        $rowKeys = array_filter((array) request()->input('pf_rows.' . $color->id, []), 'is_string');
    @endphp
    <div class="pf-color" data-field-key="{{ $fieldKey }}" data-color-id="{{ $color->id }}" data-color-name="{{ $color->name }}">
        <div class="pf-color-head">
            <i style="background: {{ $color->code }}"></i>
            <strong>{{ $color->name }}</strong>
            <small></small>
            @can('edit_color')
                <button type="button" class="pf-icon-btn" onclick="editProductColor({{ $color->id }})" title="{{ translate('Edit color') }}" aria-label="{{ translate('Edit color') }} {{ $color->name }}"><i class="las la-pen"></i></button>
            @endcan
            <button type="button" class="pf-icon-btn" onclick="removeProductColor({{ $color->id }})" title="{{ translate('Remove color') }}" aria-label="{{ translate('Remove color') }} {{ $color->name }}"><i class="las la-trash"></i></button>
        </div>
        <div class="pf-color-rows">
            @foreach ($rowKeys as $rowKey)
                @include('backend.product.products.variant_row', $shared + compact('fieldKey', 'rowKey'))
            @endforeach
        </div>
        <div class="pf-color-missing"></div>
    </div>
@endforeach
