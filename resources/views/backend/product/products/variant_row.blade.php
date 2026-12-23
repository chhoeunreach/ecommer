{{-- One variant (a color in one storage size). Also used as the blank template on the create page. --}}
@php $old = fn ($field, $default = '') => collect(request()->input($field . '_' . $rowKey, $default))->first(); @endphp
<div class="pf-v" data-key="{{ $rowKey }}">
    <div class="pf-v-main">
        <div class="pf-v-size">
            <strong></strong>
            <small></small>
        </div>
        <label class="pf-v-field">
            <span>{{ currency_symbol() }}</span>
            <input type="number" lang="en" min="0" step="0.01" class="form-control" data-v="price" name="price_{{ $rowKey }}" value="{{ $old('price') }}" placeholder="0" aria-label="{{ translate('Price') }}" required>
        </label>
        <label class="pf-v-field">
            <span>{{ translate('Qty') }}</span>
            <input type="number" lang="en" min="0" step="1" class="form-control" data-v="qty" name="qty_{{ $rowKey }}" value="{{ $old('qty') }}" aria-label="{{ translate('Quantity') }}" required>
        </label>
        <button type="button" class="pf-v-toggle" aria-expanded="false">{{ translate('Details') }} <i class="las la-angle-down"></i></button>
        <button type="button" class="pf-icon-btn pf-v-remove" title="{{ translate('Remove') }}" aria-label="{{ translate('Remove') }}"><i class="las la-times"></i></button>
    </div>
    <div class="pf-v-more" hidden>
        <input type="hidden" class="pf-v-tracker" name="storage_rows_{{ $fieldKey }}[]" value="{{ $rowKey }}">
        <input type="hidden" data-v="storage" name="storage_{{ $rowKey }}[]" value="{{ $old('storage') }}">
        <label>{{ translate('Condition') }}
            <select class="form-control" data-v="condition" name="condition_{{ $rowKey }}[]">
                <option value="">{{ translate('Not set') }}</option>
                @foreach ($conditionValues as $value)
                    <option value="{{ $value }}" @selected($old('condition') == $value)>{{ $value }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ translate('Country') }}
            <select class="form-control" data-v="country" name="country_{{ $rowKey }}[]">
                <option value="">{{ translate('Not set') }}</option>
                @foreach ($countryValues as $value)
                    <option value="{{ $value }}" @selected($old('country') == $value)>{{ $value }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ translate('Warranty') }}
            <select class="form-control" data-v="warranty" name="warranty_{{ $rowKey }}">
                <option value="">{{ translate('No Warranty') }}</option>
                @foreach ($warranties as $warranty)
                    <option value="{{ $warranty->id }}" @selected($old('warranty') == $warranty->id)>{{ $warranty->getTranslation('text') }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ translate('SKU') }}
            <input type="text" class="form-control" data-v="sku" name="sku_{{ $rowKey }}" value="{{ $old('sku') }}">
        </label>
        <label>{{ translate('Code') }}
            <input type="text" class="form-control" name="code_{{ $rowKey }}" value="{{ $old('code') }}">
        </label>
        <div class="pf-v-photo">{{ translate('Photo') }}
            <div class="input-group" data-toggle="aizuploader" data-type="image" role="button" tabindex="0">
                <div class="form-control file-amount text-truncate">{{ translate('Choose Photo') }}</div>
                <input type="hidden" name="img_{{ $rowKey }}" class="selected-files" value="{{ $old('img') }}">
            </div>
            <div class="file-preview box sm"></div>
        </div>
    </div>
</div>
