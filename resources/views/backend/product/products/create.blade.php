@extends('backend.layouts.app')

@section('content')
    @php
        CoreComponentRepository::instantiateShopRepository();
        CoreComponentRepository::initializeCache();

        // Nested <option> list, shared by the main and the extra category pickers.
        function renderCategoryOptions($categories, $selected = [], $level = 0)
        {
            foreach ($categories as $category) {
                $isSelected = in_array($category->id, array_filter((array) $selected)) ? ' selected' : '';
                echo '<option value="' . $category->id . '"' . $isSelected . '>'
                    . str_repeat('&nbsp;&nbsp;&nbsp;', $level) . e($category->getTranslation('name')) . '</option>';

                if ($category->childrenCategories && $category->childrenCategories->count() > 0) {
                    renderCategoryOptions($category->childrenCategories, $selected, $level + 1);
                }
            }
        }

        // Choices for the variant rows.
        $warranties = \App\Models\Warranty::all();
        $attributeId = fn ($name) => \App\Models\Attribute::where('name', $name)->value('id');
        $variantValues = function ($attribute) {
            return \App\Models\AttributeValue::whereHas('attribute', function ($query) use ($attribute) {
                $query->where('name', $attribute);
            })->pluck('value')->unique();
        };
        $storageValues = $variantValues('Storage')->sortBy(function ($value) {
            return (float) $value * (stripos($value, 'TB') !== false ? 1024 : 1);
        });
    @endphp

    <link rel="stylesheet" href="{{ static_asset('assets/css/product-form.css?v=') }}{{ filemtime(public_path('assets/css/product-form.css')) }}">

    <div class="page-content pf">
        <div class="pf-head">
            <div>
                <h1>{{ translate('Add New Product') }}</h1>
                <p>{{ translate('Fill in steps 1 to 3, then publish. Everything else is optional.') }}</p>
            </div>
            @can('product_duplicate')
                <button type="button" class="btn btn-outline-secondary" onclick="showProductSelectModal()">
                    <i class="las la-copy"></i> {{ translate('Copy an existing product') }}
                </button>
            @endcan
        </div>

        <div class="pf-restored d-none" id="pf-restored" role="status">
            <span>
                <strong>{{ translate('We brought back what you typed last time.') }}</strong>
                {{ translate('Photos and variant details are not saved, so add them again.') }}
            </span>
            <button type="button" class="btn btn-sm btn-light" onclick="clearTempdata()">{{ translate('Start with an empty form') }}</button>
        </div>

        <!-- Data type -->
        <input type="hidden" id="data_type" value="physical">

        <form action="{{ route('products.store') }}" method="POST" enctype="multipart/form-data" id="aizSubmitForm">
            @csrf
            {{-- The save buttons decide this; kept so the request is unchanged. --}}
            <input type="hidden" name="published" value="1">

            <div class="row gutters-16">
                <div class="col-xl-8">

                    <!-- Step 1: Basics -->
                    <section class="pf-card" id="basic-information">
                        <header>
                            <span class="pf-step">1</span>
                            <h2>{{ translate('Basics') }}</h2>
                            @if (get_setting('ai_activation') == 1)
                                    <a href="javascript:void(0)" class="pf-ai" onclick="generateWithAI('basic-information')">
                                        <img src="{{ static_asset('assets/img/generate-icon.svg') }}" alt="">
                                        <span id="basic-information-generate">{{ translate('Write with AI') }}</span>
                                    </a>
                                @endif
                        </header>
                        <div class="form-group">
                            <label for="product-name">{{ translate('Product Name') }} <span class="text-danger">*</span></label>
                            <input type="text" id="product-name" class="form-control form-control-lg" name="name" value="{{ old('name') }}" maxlength="255" placeholder="{{ translate('e.g. iPhone 17 Pro Max (USA) New') }}">
                        </div>
                        <div class="row gutters-10">
                            <div class="col-md-4 form-group" id="category">
                                <label for="category_id">{{ translate('Category') }} <span class="text-danger">*</span></label>
                                <select class="form-control aiz-selectpicker" name="category_id" id="category_id" data-live-search="true">
                                    <option value="" disabled {{ old('category_id') ? '' : 'selected' }}>{{ translate('Select Category') }}</option>
                                    @php renderCategoryOptions($categories, old('category_id')); @endphp
                                </select>
                                @can('add_product_category')
                                    <a href="#" id="add_category" class="pf-add"><i class="las la-plus"></i>{{ translate('New Category') }}</a>
                                @endcan
                            </div>
                            <div class="col-md-4 form-group" id="brand">
                                <label for="brand_id">{{ translate('Brand') }}</label>
                                <select class="form-control aiz-selectpicker" name="brand_id" id="brand_id" data-live-search="true">
                                    <option value="">{{ translate('Select Brand') }}</option>
                                    @foreach (\App\Models\Brand::all() as $brand)
                                        <option value="{{ $brand->id }}">{{ $brand->getTranslation('name') }}</option>
                                    @endforeach
                                </select>
                                @can('add_brand')
                                    <a href="#" id="add_brand" class="pf-add"><i class="las la-plus"></i>{{ translate('New Brand') }}</a>
                                @endcan
                            </div>
                            @php $units = \App\Models\Unit::all(); @endphp
                            <div class="col-md-4 form-group" id="unit">
                                <label for="unit_id">{{ translate('Unit') }} <span class="text-danger">*</span></label>
                                <select class="form-control aiz-selectpicker" name="unit" id="unit_id" data-live-search="true">
                                    <option value="">{{ translate('Select Unit') }}</option>
                                    @foreach ($units as $unit)
                                        {{-- Nothing to choose when there is only one. --}}
                                        <option value="{{ $unit->id }}" @selected(old('unit', $units->count() === 1 ? $unit->id : null) == $unit->id)>{{ $unit->name }}</option>
                                    @endforeach
                                </select>
                                @can('add_unit')
                                    <a href="#" id="add_unit" class="pf-add"><i class="las la-plus"></i>{{ translate('New Unit') }}</a>
                                @endcan
                            </div>
                        </div>
                        <div class="form-group mb-0">
                            <label for="tags">{{ translate('Search words') }}</label>
                            <input type="text" class="form-control aiz-tag-input" id="tags" name="tags[]" placeholder="{{ translate('Type a word and press Enter') }}">
                            <small class="text-muted">{{ translate('Words customers may type to find this product.') }}</small>
                        </div>
                    </section>

                    <!-- Step 2: Photos -->
                    <section class="pf-card" id="pf-photos">
                        <header>
                            <span class="pf-step">2</span>
                            <h2>{{ translate('Photos') }}</h2>
                        </header>
                        <div class="row gutters-16">
                            <div class="col-md-4 form-group mb-md-0" id="pf-thumb">
                                <label>{{ translate('Main photo') }}</label>
                                <div class="input-group file-upload-input pf-drop" data-toggle="aizuploader" data-type="image" role="button" tabindex="0">
                                            <div class="pf-drop-inner"><i class="las la-cloud-upload-alt"></i><span>{{ translate('Choose photo') }}</span></div>
                                            <input type="hidden" name="thumbnail_img" class="selected-files">
                                        </div>
                                        <div class="file-preview box sm"></div>
                                <small class="text-muted">{{ translate('Shown in the product list. Square, at least 800 x 800 px.') }}</small>
                            </div>
                            <div class="col-md-8 form-group mb-0">
                                <label>{{ translate('More photos') }}</label>
                                <div class="input-group file-upload-input pf-drop" data-toggle="aizuploader" data-type="image" data-multiple="true" role="button" tabindex="0">
                                            <div class="pf-drop-inner"><i class="las la-cloud-upload-alt"></i><span>{{ translate('Choose photos') }}</span></div>
                                            <input type="hidden" name="photos" class="selected-files">
                                        </div>
                                        <div class="file-preview box sm"></div>
                                <small class="text-muted">{{ translate('Front, back and side views for the product page. You can choose several.') }}</small>
                            </div>
                        </div>
                    </section>

                    <!-- Step 3: Price, colors and storage -->
                    <section class="pf-card" id="pf-price">
                        <header>
                            <span class="pf-step">3</span>
                            <h2>{{ translate('Price, colors and storage') }}</h2>
                        </header>
                        <div class="row gutters-10">
                            <div class="col-12 form-group">
                                <label for="colors">{{ translate('Colors') }}</label>
                                <input class="d-none" value="1" type="checkbox" name="colors_active" tabindex="-1" aria-hidden="true">
                                <select class="form-control aiz-selectpicker" data-live-search="true" data-selected-text-format="count > 4" title="{{ translate('No colors, sell as a single item') }}" name="colors[]" id="colors" multiple>
                                    @foreach (\App\Models\Color::orderBy('name', 'asc')->get() as $color)
                                        <option value="{{ $color->code }}" data-color-id="{{ $color->id }}" data-content="<span><span class='size-15px d-inline-block mr-2 rounded border' style='background:{{ $color->code }}'></span><span>{{ $color->name }}</span></span>"></option>
                                    @endforeach
                                </select>
                                @can('add_color')
                                    <a href="#" id="add_color" class="pf-add"><i class="las la-plus"></i>{{ translate('New Color') }}</a>
                                @endcan
                            </div>
                        </div>

                        <!-- Single item: price, stock and SKU (with colors, every variant has its own) -->
                        <div id="show-hide-div">
                            <div class="row gutters-10">
                                <div class="col-md-3 form-group mb-md-0">
                                    <label for="unit_price">{{ translate('Price') }} <span class="text-danger">*</span></label>
                                    <input type="number" min="0" step="0.01" id="unit_price" name="unit_price" class="form-control" value="{{ old('unit_price', 0) }}">
                                </div>
                                <div class="col-md-3 form-group mb-md-0">
                                    <label for="current_stock">{{ translate('Quantity in stock') }}</label>
                                    <input type="number" lang="en" id="current_stock" value="0" min="0" step="1" integer-only name="current_stock" class="form-control">
                                </div>
                                <div class="col-md-6 form-group mb-0">
                                    <label for="sku">{{ translate('SKU') }}</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" id="sku" name="sku" value="{{ old('sku') }}" placeholder="{{ translate('Your own product code') }}">
                                        <div class="input-group-append">
                                            <button type="button" id="generateSKUBtn" class="btn btn-secondary" onclick="generateNumber('sku', this)">{{ translate('Generate') }}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Variants -->
                        <div id="variant-div-show-hide" style="display: none;">
                            <div class="form-group">
                                <label id="pf-sizes-label">{{ translate('Storage sizes') }}</label>
                                <div class="pf-chips" id="pf-sizes" role="group" aria-labelledby="pf-sizes-label">
                                    @foreach ($storageValues as $value)
                                        <label><input type="checkbox" class="pf-storage" value="{{ $value }}"><span>{{ $value }}</span></label>
                                    @endforeach
                                    @if ($storageId = $attributeId('Storage'))
                                        <button type="button" class="pf-chip-add" onclick="add_new_fixed_attribute_value({{ $storageId }}, 'Storage', 'storage_')"><i class="las la-plus"></i> {{ translate('New size') }}</button>
                                    @endif
                                </div>
                            </div>

                            <div class="pf-all" id="pf-all">
                                <div class="pf-all-head">
                                    <strong>{{ translate('All colors') }}</strong>
                                    <small>{{ translate('Type here to change every color at once.') }}</small>
                                </div>
                                <div id="pf-all-rows"></div>
                                <div class="pf-all-shared">
                                    <label>{{ translate('Condition') }}
                                        <select class="form-control" data-all="condition">
                                            <option value="__mixed" hidden>{{ translate('Different') }}</option>
                                            <option value="">{{ translate('Not set') }}</option>
                                            @foreach ($variantValues('Condition') as $value)
                                                <option value="{{ $value }}">{{ $value }}</option>
                                            @endforeach
                                            @if ($attributeId('Condition'))
                                                <option value="__new" data-attribute-id="{{ $attributeId('Condition') }}">+ {{ translate('Add New') }}</option>
                                            @endif
                                        </select>
                                    </label>
                                    <label>{{ translate('Country') }}
                                        <select class="form-control" data-all="country">
                                            <option value="__mixed" hidden>{{ translate('Different') }}</option>
                                            <option value="">{{ translate('Not set') }}</option>
                                            @foreach ($variantValues('Code country') as $value)
                                                <option value="{{ $value }}">{{ $value }}</option>
                                            @endforeach
                                            @if ($attributeId('Code country'))
                                                <option value="__new" data-attribute-id="{{ $attributeId('Code country') }}">+ {{ translate('Add New') }}</option>
                                            @endif
                                        </select>
                                    </label>
                                    <label>{{ translate('Warranty') }}
                                        <select class="form-control" data-all="warranty">
                                            <option value="__mixed" hidden>{{ translate('Different') }}</option>
                                            <option value="">{{ translate('No Warranty') }}</option>
                                            @foreach ($warranties as $warrantyOption)
                                                <option value="{{ $warrantyOption->id }}">{{ $warrantyOption->getTranslation('text') }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>
                            </div>

                            <h3 class="pf-sub">{{ translate('Each color') }} <small id="pf-variant-count"></small></h3>
                            <div class="sku_combination" id="sku_combination"></div>
                            <template id="pf-row-template">@include('backend.product.products.variant_row', [
                                'rowKey' => '__KEY__', 'fieldKey' => '__FIELD__', 'warranties' => $warranties,
                                'conditionValues' => $variantValues('Condition'), 'countryValues' => $variantValues('Code country'),
                            ])</template>
                        </div>

                        <details class="pf-panel pf-discount-panel" id="pf-discount">
                            <summary><i class="las la-tag"></i><span><strong>{{ translate('Discount') }}</strong><small>{{ translate('Optional') }}</small></span><i class="las la-angle-down pf-caret"></i></summary>
                            <div class="pf-panel-body">
                                <div class="row gutters-10">
                            <div class="col-md-6 form-group">
                                <label for="discount">{{ translate('Discount') }}</label>
                                <div class="input-group pf-discount">
                                    <input type="text" inputmode="decimal" class="form-control" id="discount" name="discount" value="" placeholder="0">
                                    <select class="form-control aiz-selectpicker" name="discount_type" id="discount_type">
                                        <option value="percent" selected>{{ translate('Percent') }}</option>
                                        <option value="amount">{{ translate('Flat') }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6 form-group">
                                <label for="date_range">{{ translate('Discount dates') }}</label>
                                <input type="text" class="form-control aiz-date-range" id="date_range" name="date_range" placeholder="{{ translate('Select Date') }}" data-time-picker="true" data-past-disable="true" data-format="DD-MM-Y HH:mm:ss" data-separator=" to " autocomplete="off">
                            </div>
                                </div>
                            </div>
                        </details>
                    </section>

                    <!-- Description -->
                    <section class="pf-card" id="product-description">
                        <header>
                            <h2>{{ translate('Description') }} <small>{{ translate('Optional') }}</small></h2>
                            @if (get_setting('ai_activation') == 1)
                                    <a href="javascript:void(0)" class="pf-ai" onclick="generateWithAI('product-description')">
                                        <img src="{{ static_asset('assets/img/generate-icon.svg') }}" alt="">
                                        <span id="product-description-generate">{{ translate('Write with AI') }}</span>
                                    </a>
                                @endif
                        </header>
                        <textarea class="aiz-text-editor" name="description">{{ old('description') }}</textarea>
                    </section>

                    <!-- Optional settings. No field was removed from the old form. -->
                    <section id="pf-more">
                        <h2 class="pf-more-title">{{ translate('More options') }} <small>{{ translate('Open only what you need') }}</small></h2>

                            <details class="pf-panel" id="pf-details">
                                <summary>
                                    <i class="las la-box"></i>
                                    <span><strong>{{ translate('Extra categories, weight and barcode') }}</strong><small>{{ translate('Also minimum order quantity') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div id="product-configuration">
                                        <div class="text-right mb-2">@if (get_setting('ai_activation') == 1)
                                    <a href="javascript:void(0)" class="pf-ai" onclick="generateWithAI('product-configuration')">
                                        <img src="{{ static_asset('assets/img/generate-icon.svg') }}" alt="">
                                        <span id="product-configuration-generate">{{ translate('Write with AI') }}</span>
                                    </a>
                                @endif</div>
                                        <div class="row gutters-10">
                                            <div class="col-12 form-group">
                                                <label for="category_ids">{{ translate('Also show in these categories') }}</label>
                                                <select class="form-control aiz-selectpicker" data-live-search="true" name="category_ids[]" id="category_ids" multiple>
                                                    @php renderCategoryOptions($categories, old('category_ids', [])); @endphp
                                                </select>
                                                <small class="text-muted">{{ translate('The main category is included automatically.') }}</small>
                                            </div>
                                            <div class="col-md-6 form-group">
                                                <label for="weight">{{ translate('Weight (kg)') }}</label>
                                                <input type="number" class="form-control" id="weight" name="weight" value="0.00" min="0" step="0.001">
                                            </div>
                                            <div class="col-md-6 form-group">
                                                <label for="min_qty">{{ translate('Minimum order quantity') }} <span class="text-danger">*</span></label>
                                                <input type="number" lang="en" class="form-control" id="min_qty" name="min_qty" value="{{ old('min_qty') ?? 1 }}" min="1" step="1" integer-only required>
                                            </div>
                                            <div class="col-12 form-group mb-0">
                                                <label for="barcode">{{ translate('Barcode') }}</label>
                                                <div class="input-group">
                                                    <input type="text" class="form-control" id="barcode" name="barcode" value="">
                                                    <div class="input-group-append">
                                                        <button type="button" id="generateBarcodeBtn" class="btn btn-secondary" onclick="generateNumber('barcode', this)">{{ translate('Generate') }}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-warranty">
                                <summary>
                                    <i class="las la-shield-alt"></i>
                                    <span><strong>{{ translate('Warranty') }}</strong><small>{{ translate('Applies to the whole product; each variant can also have its own') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div>
                                        <div class="d-flex align-items-center mt-3 mb-2">
                                            <label class="aiz-switch aiz-switch-blue mb-0 pr-2">
                                                <input type="checkbox" name="has_warranty" onchange="warrantySelection()">
                                                <span></span>
                                            </label>
                                            <span class="fs-14 fw-400 d-block" style="margin-top: -6px">{{translate('Enable warranty for this product') }}</span>
                                        </div>

                                        <div class="form-group mb-0 warranty_selection_div d-none">
                                            <select class="form-control aiz-selectpicker mt-2" name="warranty_id" id="warranty_id">
                                                <option value="">{{ translate('Select Warranty') }}</option>
                                                @foreach (\App\Models\Warranty::all() as $warranty)
                                                    <option value="{{ $warranty->id }}" @selected(old('warranty_id') == $warranty->id)>{{ $warranty->getTranslation('text') }}</option>
                                                @endforeach
                                            </select>
                                            @can('add_product_warranty')
                                                <div class="mt-1">
                                                    <a href="#" id="add_warranty" class=" text-blue fs-12 fw-600 hov-opacity-80 has-transition d-flex align-items-center" style="margin-left: -2px;">
                                                        <svg xmlns="http://www.w3.org/2000/svg"  height="20px" viewBox="0 -960 960 960" width="20px" fill="#3390f3"><path d="M444-444H240v-72h204v-204h72v204h204v72H516v204h-72v-204Z"/></svg>
                                                        <span> {{translate('New Warranty') }}</span>
                                                    </a>
                                                </div>
                                            @endcan
                                        </div>

                                        <div class="mt-3">
                                            <label class="aiz-checkbox mb-0">
                                                <input type="checkbox" name="show_warranty_note" value="1">
                                                <span class="fs-14 fw-400">{{translate('Show notes in warranty section in product page')}}</span>
                                                <span class="aiz-square-check" style="width: 20px; height: 20px;"></span>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="mt-4 pt-3 warranty-notes">
                                        <h6 class="fs-14 fw-700 mb-3">Notes (Add from Preset)</h6>

                                        <input type="hidden" name="warranty_note_id" id="warranty_note_id">
                                        <div class="aiz-carousel gutters-10" data-items="2" data-xxl-items="2" data-xl-items="2"
                                            data-lg-items="2" data-md-items="2" data-sm-items="2" data-xs-items="2"
                                            data-arrows="false" data-dots="false" data-autoplay="false" data-infinite="true"
                                            data-center="false">
                                            @foreach(\App\Models\Note::where("note_type", 'warranty')->orderBy('created_at', 'desc')->get() as $warranty)
                                            <div class="carousel-box">
                                                <div class="single-warranty-notes border border-2 border-gray-300 rounded-2 p-3 overflow-hidden has-transition"
                                                    onclick="selectNote(this, 'warranty_note_id', 'single-warranty-notes', {{ $warranty->id }})"
                                                    data-note-id="{{ $warranty->id }}">

                                                    <p class="fs-14 fw-400 m-0 text-truncate-3">
                                                        {{ $warranty->getTranslation('description') }}
                                                    </p>
                                                </div>
                                            </div>
                                            @endforeach

                                        </div>
                                        @can('add_note')
                                            <div class="mt-4">
                                                <a href="#" id="add_note" data-note-type="warranty"
                                                    class="btn btn-block border border-gray-400 border-dashed hov-bg-soft-secondary mt-2 fs-14 rounded-2 d-flex align-items-center justify-content-center"
                                                    onclick="">
                                                    <i class="las la-plus"></i>
                                                    <span class="ml-2">{{ translate('Add Warranty Note') }}</span>
                                                </a>
                                            </div>
                                        @endcan
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-shipping">
                                <summary>
                                    <i class="las la-truck"></i>
                                    <span><strong>{{ translate('Delivery and payment') }}</strong><small>{{ translate('Shipping cost, delivery time, cash on delivery') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div>
                                        <h6 class="fs-14 fw-700">{{ translate('Shipping Configuration') }}</h6>
                                        @if (get_setting('shipping_type') == 'product_wise_shipping')
                                        <div class="d-flex align-items-center mt-3 mb-2">
                                            <label class="aiz-switch aiz-switch-blue mb-0 pr-2">
                                                <input type="radio" name="shipping_type" value="free" checked>
                                                <span></span>
                                            </label>
                                            <span class="fs-14 fw-400 d-block" style="margin-top: -6px">{{ translate('Free Shipping') }}</span>
                                        </div>
                                        <div class="d-flex align-items-center mt-3 mb-2">
                                            <label class="aiz-switch aiz-switch-blue mb-0 pr-2">
                                                <input type="radio" name="shipping_type" value="flat_rate">
                                                <span></span>
                                            </label>
                                            <span class="fs-14 fw-400 d-block" style="margin-top: -6px">{{ translate('Flat Rate') }}</span>
                                        </div>
                                        <!-- Shipping cost -->
                                        <div class="flat_rate_shipping_div" style="display: none">
                                            <div class="form-group mb-2">
                                                <label class="col-from-label">{{translate('Shipping cost')}}</label>
                                                <input type="number" lang="en" min="0" value="0" step="0.01" placeholder="{{ translate('Shipping cost') }}" name="flat_shipping_cost" class="form-control">
                                            </div>
                                        </div>

                                        <div class="d-flex align-items-center mt-3 mb-2">
                                            <label class="aiz-switch aiz-switch-blue mb-0 pr-2">
                                                <input type="checkbox" name="is_quantity_multiplied" value="1">
                                                <span></span>
                                            </label>
                                            <span class="fs-14 fw-400 d-block" style="margin-top: -6px">{{ translate('Multiply shipping cost by quantity') }}</span>
                                        </div>
                                        @else
                                        <p>
                                            {{ translate('Product wise shipping cost is disable. Shipping cost is configured from here') }}
                                            <a href="{{route('shipping_configuration.shipping_method')}}" class="aiz-side-nav-link {{ areActiveRoutes(['shipping_configuration.shipping_method'])}}">
                                                <span class="aiz-side-nav-text">{{translate('Shipping Method')}}</span>
                                            </a>
                                        </p>
                                        @endif
                                    </div>

                                    <div class="mt-4">
                                        <h6 class="fs-14 fw-700">{{ translate('Estimated Shipping Time') }}</h6>

                                        <div class="form-group mb-2 mb-lg-3 mt-3">
                                            <label class="col-from-label fs-14 fw-400">{{ translate('Shipping Days') }}</label>
                                            <div class="input-group mb-3">
                                                <input placeholder="{{ translate("e.g. 2-3") }}"
                                                    aria-label="Shipping Days" aria-describedby="shipping-days" type="text" class="form-control" name="est_shipping_days" value="{{ old('est_shipping_days') }}" >
                                                <div class="input-group-append">
                                                    <span class="input-group-text fs-13">{{ translate('Days') }}</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="mt-3">
                                            <label class="aiz-checkbox mb-0">
                                                <input type="checkbox" name="show_estimated_shipping_time" value="1" >
                                                <span class="fs-14 fw-400">{{ translate('Show estimated shipping time in product description page') }}</span>
                                                <span class="aiz-square-check" style="width: 20px; height: 20px;"></span>
                                            </label>
                                        </div>
                                        <div class="mt-2">
                                            <label class="aiz-checkbox mb-0">
                                                <input type="checkbox" name="show_shipping_note" value="1">
                                                <span class="fs-14 fw-400">{{translate('Show notes in shipping time section')}}</span>
                                                <span class="aiz-square-check" style="width: 20px; height: 20px;"></span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="mt-4 shipping-notes">
                                        <h6 class="fs-14 fw-700 mb-3">Notes (Add from Preset)</h6>

                                        <input type="hidden" name="shipping_note_id" id="shipping_note_id">
                                        <div class="aiz-carousel gutters-10" data-items="2" data-xxl-items="2" data-xl-items="2"
                                            data-lg-items="2" data-md-items="2" data-sm-items="2" data-xs-items="2"
                                            data-arrows="false" data-dots="false" data-autoplay="false" data-infinite="true"
                                            data-center="false">
                                            @foreach(\App\Models\Note::where("note_type", 'shipping')->orderBy('created_at', 'desc')->get() as $shipping)
                                            <div class="carousel-box">
                                                <div class="shp-notes border border-2 border-gray-300 rounded-2 p-3 overflow-hidden has-transition"
                                                    onclick="selectNote(this, 'shipping_note_id', 'shp-notes', {{ $shipping->id }})"
                                                    data-note-id="{{ $shipping->id }}">

                                                    <p class="fs-14 fw-400 m-0 text-truncate-3">
                                                        {{ $shipping->getTranslation('description') }}
                                                    </p>
                                                </div>
                                            </div>
                                            @endforeach

                                        </div>
                                        @can('add_note')
                                            <div class="mt-4">
                                                <a href="#" id="add_note" data-note-type="shipping"
                                                    class="btn btn-block border border-gray-400 border-dashed hov-bg-soft-secondary mt-2 fs-14 rounded-2 d-flex align-items-center justify-content-center"
                                                    onclick="">
                                                    <i class="las la-plus"></i>
                                                    <span class="ml-2">{{ translate('Add Shipping Note') }}</span>
                                                </a>
                                            </div>
                                        @endcan
                                    </div>
                                    <hr>
                                    <h6 class="fs-14 fw-700">{{ translate('Cash On Delivery') }}</h6>
                                    @if (get_setting('cash_payment') == '1')
                                    <div>
                                        <div class="d-flex align-items-center mt-3 mb-2">
                                            <label class="aiz-switch aiz-switch-blue mb-0 pr-2">
                                                <input type="checkbox" name="cash_on_delivery" value="1">
                                                <span></span>
                                            </label>
                                            <span class="fs-14 fw-400 d-block" style="margin-top: -6px">{{ translate('Cash on delivery available') }}</span>
                                        </div>

                                        <div class="mt-3">
                                            <label class="aiz-checkbox mb-0">
                                                <input type="checkbox" name="show_delivery_notes" value="1" >
                                                <span class="fs-14 fw-400">{{ translate('Show notes in cash on delivery section') }}</span>
                                                <span class="aiz-square-check" style="width: 20px; height: 20px;"></span>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="mt-4 pt-3 cash-on-delivery-notes">
                                        <h6 class="fs-14 fw-700 mb-3">{{ translate('Notes (Add from Preset)') }}</h6>
                                        <input type="hidden" name="delivery_note_id" id="delivery_note_id">
                                        <div class="aiz-carousel gutters-10" data-items="2" data-xxl-items="2" data-xl-items="2"
                                            data-lg-items="2" data-md-items="2" data-sm-items="2" data-xs-items="2"
                                            data-arrows="false" data-dots="false" data-autoplay="false" data-infinite="true"
                                            data-center="false">
                                            @foreach(\App\Models\Note::where("note_type", 'delivery')->orderBy('created_at', 'desc')->get() as $delivery)
                                            <div class="carousel-box">
                                                <div class="delivery-notes border border-2 border-gray-300 rounded-2 p-3 overflow-hidden has-transition"
                                                    onclick="selectNote(this, 'delivery_note_id', 'delivery-notes', {{ $delivery->id }})"
                                                    data-note-id="{{ $delivery->id }}">

                                                    <p class="fs-14 fw-400 m-0 text-truncate-3">
                                                        {{ $delivery->getTranslation('description') }}
                                                    </p>
                                                </div>
                                            </div>
                                            @endforeach

                                        </div>
                                        @can('add_note')
                                            <div class="mt-4">
                                                <a href="#" id="add_note" data-note-type="delivery"
                                                    class="btn btn-block border border-gray-400 border-dashed hov-bg-soft-secondary mt-2 fs-14 rounded-2 d-flex align-items-center justify-content-center"
                                                    onclick="">
                                                    <i class="las la-plus"></i>
                                                    <span class="ml-2">{{ translate('Add Delivery Note') }}</span>
                                                </a>
                                            </div>
                                        @endcan
                                    </div>
                                     @else
                                        <p>
                                            {{ translate('Cash On Delivery option is disabled. Activate this feature from here') }}
                                            <a href="{{route('activation.index')}}" class="aiz-side-nav-link {{ areActiveRoutes(['shipping_configuration.index','shipping_configuration.edit','shipping_configuration.update'])}}">
                                                <span class="aiz-side-nav-text">{{translate('Cash Payment Activation')}}</span>
                                            </a>
                                        </p>
                                    @endif
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-stock-display">
                                <summary>
                                    <i class="las la-eye"></i>
                                    <span><strong>{{ translate('Stock display') }}</strong><small>{{ translate('What customers see, low stock warning') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <label class="d-block">{{ translate('What customers see') }}</label>
                                    @foreach (['quantity' => 'Exact quantity', 'text' => 'In stock / out of stock only', 'hide' => 'Nothing'] as $state => $label)
                                        <label class="pf-radio">
                                            <input type="radio" name="stock_visibility_state" value="{{ $state }}" @checked($state === 'quantity')>
                                            <span>{{ translate($label) }}</span>
                                        </label>
                                    @endforeach
                                    <div class="d-flex align-items-center justify-content-between mt-3">
                                        <span>{{ translate('Show a low stock warning') }}</span>
                                        <label class="aiz-switch aiz-switch-blue mb-0">
                                            <input value="1" type="checkbox" name="low_stock_quantity_warning">
                                            <span></span>
                                        </label>
                                    </div>
                                    <div class="form-group mt-2 mb-0">
                                        <label for="low_stock_quantity">{{ translate('Warn when stock is at or below') }}</label>
                                        <input type="number" id="low_stock_quantity" name="low_stock_quantity" value="1" min="0" step="1" class="form-control">
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-media">
                                <summary>
                                    <i class="las la-video"></i>
                                    <span><strong>{{ translate('Video, 3D and PDF') }}</strong><small>{{ translate('YouTube, short video, 3D model, specification file') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <!-- Youtube Video Link -->
                                    <div class="form-group mb-2 mt-3">
                                        <label
                                            class="col-from-label fs-14 fw-500">{{ translate('Youtube video / shorts link') }}</label>
                                        <small class="d-block text-muted fs-12 fw-400 mb-2">{{ translate('Paste a YouTube video or Shorts URL. The video will be displayed and playable on the product page.') }}</small>
                                        <div class="video-provider-link">
                                            {{-- @if (!$product->video_link) --}}
                                            <div class="row mb-2">
                                                <div class="col-md-12">
                                                    <input type="text" class="form-control" name="video_link[]" value=""
                                                        placeholder="{{ translate('Paste url here') }}">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-group row d-flex justify-content-end mx-0" style="width: 100%">
                                            <button type="button"
                                                class="btn btn-block border border-gray-400 border-dashed hov-bg-soft-secondary fs-14 rounded-2 d-flex align-items-center justify-content-center mt-3"
                                                data-toggle="add-more"
                                                data-content='<div class="row mb-2">
                                                        <div class="col">
                                                            <input type="text" class="form-control" name="video_link[]" value="" placeholder="{{ translate('Paste url here') }}">
                                                        </div>
                                                        <div class="col-auto d-flex justify-content-end">
                                                                <button type="button" class="my-1 pt-2 btn btn-icon btn-circle btn-sm btn-soft-danger" data-toggle="remove-parent" data-parent=".row">
                                                                    <i class="las la-times"></i>
                                                                </button>
                                                        </div>
                                                    </div>'
                                                data-target=".video-provider-link">
                                                <i class="las la-plus mr-2"></i>
                                                {{ translate('Add Another') }}
                                            </button>
                                        </div>
                                    </div>

                                    @include('partials.product.model_3d_field')

                                    <!-- Video/Thumbnail -->
                                    <div class="row mt-4">
                                        <!-- Video -->
                                        <div class="col-md-6 col-lg-5 col-xl-4">
                                            <div class="form-group mb-0">
                                                <label class="col-from-label fs-14 fw-500">
                                                    <span class="d-block">{{ translate('Add Videos') }}</span>
                                                    <span
                                                        class="fs-12 fw-400 text-gray">{{ translate('Under 30s for better performance') }}</span>
                                                </label>

                                                <div class="mt-2 file-upload-input input-group  border border-dashed border-gray-400 rounded-1 w-120px h-120px d-flex align-items-center justify-content-center"
                                                    data-toggle="aizuploader" data-type="video"  data-multiple="true">
                                                    <div
                                                        class="form-control p-0 border-0 d-flex align-items-center justify-content-center">
                                                        <img src="{{ static_asset('assets/img/plus-lg.svg') }}"
                                                            class="w-40px h-40px w-md-64px h-md-64px" alt="generate Icon">
                                                    </div>
                                                    <input type="hidden" name="short_video" class="selected-files" >
                                                </div>
                                                <div class="file-preview box sm">
                                                </div>
                                            </div>
                                        </div>
                                        <!-- Thumbnail -->
                                        <div class="col-md-6 col-lg-5 col-xl-4">
                                            <div class="form-group mb-0">
                                                <label class="col-from-label fs-14 fw-500">
                                                    <span class="d-block">{{ translate('Add Video Thumbnail') }}</span>
                                                    <span
                                                        class="fs-12 fw-400 text-gray">{{ translate('Upload if you want to set video thumb manually') }}</span>
                                                </label>

                                                <div class="mt-2 file-upload-input input-group  border border-dashed border-gray-400 rounded-1 w-120px h-120px d-flex align-items-center justify-content-center"
                                                    data-toggle="aizuploader" data-type="image">
                                                    <div
                                                        class="form-control p-0 border-0 d-flex align-items-center justify-content-center">
                                                        <img src="{{ static_asset('assets/img/plus-lg.svg') }}"
                                                            class="w-40px h-40px w-md-64px h-md-64px" alt="generate Icon">
                                                    </div>
                                                    <input type="hidden" name="short_video_thumbnail" class="selected-files" >
                                                </div>
                                                <div class="file-preview box sm">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- PDF Specification -->
                                    <div class="form-group mt-2">
                                        <label class="col-form-label fs-14 fw-500">{{ translate('PDF Specification') }}</label>
                                        <div class="input-group" data-toggle="aizuploader" data-type="document">
                                            <div class="input-group-prepend">
                                                <div class="input-group-text bg-soft-secondary font-weight-medium">
                                                    {{ translate('Browse') }}</div>
                                            </div>
                                            <div class="form-control file-amount">{{ translate('Choose File') }}</div>
                                            <input type="hidden" name="pdf" class="selected-files">
                                        </div>
                                        <div class="file-preview box sm">
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-flash">
                                <summary>
                                    <i class="las la-bolt"></i>
                                    <span><strong>{{ translate('Flash sale') }}</strong><small>{{ translate('Add this product to a running flash sale') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div class="row gutters-10">
                                        <div class="col-md-4 form-group mb-md-0">
                                            <label for="flash_deal">{{ translate('Flash sale') }}</label>
                                            <select class="form-control aiz-selectpicker" name="flash_deal_id" id="flash_deal">
                                                <option value="">{{ translate('None') }}</option>
                                                @foreach (\App\Models\FlashDeal::where('status', 1)->get() as $flash_deal)
                                                    <option value="{{ $flash_deal->id }}">{{ $flash_deal->title }}</option>
                                                @endforeach
                                            </select>
                                            @can('add_flash_deal')
                                                <a href="#" id="add_flash_sale" class="pf-add"><i class="las la-plus"></i>{{ translate('New Flash Sale') }}</a>
                                            @endcan
                                        </div>
                                        <div class="col-md-4 form-group mb-md-0">
                                            <label for="flash_discount">{{ translate('Flash sale discount') }}</label>
                                            <input type="number" id="flash_discount" name="flash_discount" value="0" min="0" step="0.01" class="form-control">
                                        </div>
                                        <div class="col-md-4 form-group mb-0">
                                            <label for="flash_discount_type">{{ translate('Discount Type') }}</label>
                                            <select class="form-control aiz-selectpicker" name="flash_discount_type" id="flash_discount_type">
                                                <option value="">{{ translate('Choose Discount Type') }}</option>
                                                <option value="amount">{{ translate('Flat') }}</option>
                                                <option value="percent">{{ translate('Percent') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-related">
                                <summary>
                                    <i class="las la-layer-group"></i>
                                    <span><strong>{{ translate('Frequently bought together') }}</strong><small>{{ translate('Suggest other products with this one') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div class="w-100">
                                        <div class="d-flex mb-4">
                                            <div class="radio mar-btm mr-5 d-flex align-items-center">
                                                <input id="fq_bought_select_products" type="radio" name="frequently_bought_selection_type" value="product" onchange="fq_bought_product_selection_type()" checked >
                                                <label for="fq_bought_select_products" class="fs-14 fw-700 mb-0 ml-2">{{translate('Select Product')}}</label>
                                            </div>
                                            <div class="radio mar-btm mr-3 d-flex align-items-center">
                                                <input id="fq_bought_select_category" type="radio" name="frequently_bought_selection_type" value="category" onchange="fq_bought_product_selection_type()">
                                                <label for="fq_bought_select_category" class="fs-14 fw-700 mb-0 ml-2">{{translate('Select Category')}}</label>
                                            </div>
                                        </div>

                                        <div class="card">
                                            <div class="card-body">
                                                <div class="fq_bought_select_product_div">

                                                    <div id="selected-fq-bought-products">

                                                    </div>

                                                    <button
                                                        type="button"
                                                        class="btn btn-block border border-dashed hov-bg-soft-secondary fs-14 rounded-0 d-flex align-items-center justify-content-center"
                                                        onclick="showFqBoughtProductModal()">
                                                        <i class="las la-plus"></i>
                                                        <span class="ml-2">{{ translate('Add More') }}</span>
                                                    </button>
                                                </div>

                                                {{-- Select Category for Frequently Bought Product --}}
                                                <div class="fq_bought_select_category_div d-none">
                                                    <div class="form-group row">
                                                        <label class="col-md-2 col-from-label">{{translate('Category')}}</label>
                                                        <div class="col-md-10">
                                                            <select class="form-control aiz-selectpicker" data-placeholder="{{ translate('Select a Category')}}" name="fq_bought_product_category_id" data-live-search="true" required>
                                                                @foreach ($categories as $category)
                                                                    <option value="{{ $category->id }}">{{ $category->getTranslation('name') }}</option>
                                                                    @foreach ($category->childrenCategories as $childCategory)
                                                                        @include('categories.child_category', ['child_category' => $childCategory])
                                                                    @endforeach
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-seo">
                                <summary>
                                    <i class="las la-search"></i>
                                    <span><strong>{{ translate('Google and sharing (SEO)') }}</strong><small>{{ translate('Filled in from the name and description if left empty') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div id="product-seo-meta-tag">
                                        <div class="text-right mb-2">@if (get_setting('ai_activation') == 1)
                                    <a href="javascript:void(0)" class="pf-ai" onclick="generateWithAI('product-seo-meta-tag')">
                                        <img src="{{ static_asset('assets/img/generate-icon.svg') }}" alt="">
                                        <span id="product-seo-meta-tag-generate">{{ translate('Write with AI') }}</span>
                                    </a>
                                @endif</div>
                                        <div class="row gutters-5">
                                            <!-- Meta Title -->
                                            <div class="col-12">
                                                <div class="form-group mb-2 mb-lg-3">
                                                    <label for="meta_title"
                                                        class="col-from-label fs-14 fw-500">{{ translate('Meta Title') }}</label>
                                                    <input type="text" id="meta_title" class="form-control" name="meta_title"
                                                        value="" placeholder="{{ translate('Meta Title') }}">
                                                </div>
                                            </div>
                                            <!-- Description -->
                                            <div class="col-12">
                                                <div class="form-group mb-2 mb-lg-3">
                                                    <label for="meta_description"
                                                        class="col-from-label fs-14 fw-500">{{ translate('Description') }}</label>
                                                    <textarea id="meta_description" name="meta_description" rows="8" class="form-control">{{ old('meta_description') }}</textarea>
                                                </div>
                                            </div>
                                            <!-- Meta Image -->
                                            <div class="col-12">
                                                <div class="form-group mb-2 mb-lg-3">
                                                    <label class="col-from-label fs-14 fw-500">{{ translate('Meta Image') }}</label>
                                                    <div class="input-group" data-toggle="aizuploader" data-type="image">
                                                        <div class="input-group-prepend">
                                                            <div class="input-group-text bg-soft-secondary font-weight-medium">
                                                                {{ translate('Browse') }}</div>
                                                        </div>
                                                        <div class="form-control file-amount">{{ translate('Choose File') }}</div>
                                                        <input type="hidden" name="meta_img" class="selected-files">
                                                    </div>
                                                    <div class="file-preview box sm">
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Tags -->
                                            <div class="col-12">
                                                <div class="form-group">
                                                    <label for="meta_keywords" class="col-from-label fs-14 fw-500">{{ translate('Keywords') }}</label>
                                                    <input type="text" id="meta_keywords" name="meta_keywords[]" class="form-control aiz-tag-input"
                                                        name="" placeholder="{{ translate('Type and hit enter to add a tag') }}">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-tax">
                                <summary>
                                    <i class="las la-percent"></i>
                                    <span><strong>{{ translate('Tax') }}</strong><small>{{ translate('Tax added to this product') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body pf-flat">
                                    @if (addon_is_activated('gst_system'))
                                    <div class="border border-gray-300 rounded-2 px-3 px-lg-4 py-3 py-lg-4 mt-4">
                                        <h5 class="fs-16 fw-700 border-bottom-dashed mb-3 pb-2">{{translate('HSN & GST')}}</h5>
                                        <div class="form-group mb-0 mt-3">
                                            <label class="col-from-label">{{translate('HSN Code')}}</label>
                                            <input type="text" lang="en" placeholder="{{ translate('HSN Code') }}" name="hsn_code" class="form-control" required>
                                        </div>
                                        <div class="form-group mb-0 mt-3">
                                            <label class="col-from-label">{{translate('GST Rate (%)')}}</label>
                                            <input type="number" lang="en" min="0" value="0" step="0.01" placeholder="{{ translate('GST Rate') }}" name="gst_rate" class="form-control" required>
                                        </div>
                                    </div>
                                    @else
                                    <!-- VAT & Tax Start -->
                                    <div class="border border-gray-300 rounded-2 px-3 px-lg-4 py-3 py-lg-4 mt-4">
                                        <h5 class="fs-16 fw-700 border-bottom-dashed mb-3 pb-2">{{translate('Vat & TAX')}}</h5>
                                        @foreach(\App\Models\Tax::where('tax_status', 1)->get() as $tax)
                                        <div class="form-group mb-0 mt-3">
                                            <label class="col-from-label fs-14 fw-400"> {{$tax->name}}
                                                    <input type="hidden" value="{{$tax->id}}" name="tax_id[]"></label>
                                            <div class="input-group ">
                                                <input type="number" lang="en" min="0" value="0" step="0.01" placeholder="{{ translate('Tax') }}" name="tax[]" class="form-control">
                                                <div class="input-group-append w-140px">
                                                    <select class="form-control aiz-selectpicker" name="tax_type[]">
                                                        <option value="amount">{{ translate('Flat') }}</option>
                                                        <option value="percent">{{ translate('Percentage') }}</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        @endforeach
                                    </div>
                                    @endif
                                </div>
                            </details>
                            @if (addon_is_activated('gst_system'))
                                {{-- HSN code and GST rate are required, so do not hide them. --}}
                                <script>document.getElementById('pf-tax').open = true;</script>
                            @endif

                            <details class="pf-panel" id="pf-link">
                                <summary>
                                    <i class="las la-external-link-alt"></i>
                                    <span><strong>{{ translate('External link') }}</strong><small>{{ translate('Sell this product on another website') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div class="row gutters-10">
                                        <div class="col-md-6 form-group mb-md-0">
                                            <label for="external_link">{{ translate('External link') }}</label>
                                            <input type="text" id="external_link" name="external_link" value="{{ old('external_link') }}" class="form-control" placeholder="https://">
                                        </div>
                                        <div class="col-md-6 form-group mb-0">
                                            <label for="external_link_btn">{{ translate('Link Button Text') }}</label>
                                            <input type="text" id="external_link_btn" name="external_link_btn" value="{{ old('external_link_btn') }}" class="form-control">
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <details class="pf-panel" id="pf-auction">
                                <summary>
                                    <i class="las la-gavel"></i>
                                    <span><strong>{{ translate('Auction') }}</strong><small>{{ translate('Sell to the highest bidder') }}</small></span>
                                    <i class="las la-angle-down pf-caret"></i>
                                </summary>
                                <div class="pf-panel-body">
                                    <div class="pf-flat">
                                        <div class="border border-gray-300 rounded-2 px-3 px-lg-4 py-3 py-lg-4 mt-4">
                                            <div class="d-flex align-items-center justify-content-between border-bottom-dashed mb-3 pb-2">
                                                <div>
                                                    <h5 class="fs-16 fw-700 mb-1">{{ translate('Auction') }}</h5>
                                                    <p class="fs-12 fw-400 text-gray mb-0">{{ translate('Turn this product into an auction with a starting bid and an end date.') }}</p>
                                                </div>
                                                <label class="aiz-switch aiz-switch-blue mb-0">
                                                    <input type="checkbox" name="auction_product" id="auction_product" value="1" @checked(old('auction_product', request('auction')))>
                                                    <span></span>
                                                </label>
                                            </div>

                                            <div id="auction-fields" @class(['d-none' => !old('auction_product', request('auction'))])>
                                                <div class="row gutters-5">
                                                    <div class="col-md-6">
                                                        <div class="form-group mb-2 mb-lg-3">
                                                            <label class="col-from-label fs-14 fw-500">{{ translate('Starting Bid') }}</label>
                                                            <input type="number" lang="en" min="1" step="0.01" name="starting_bid" class="form-control @error('starting_bid') is-invalid @enderror"
                                                                value="{{ old('starting_bid') }}" placeholder="{{ translate('0.00') }}">
                                                            @error('starting_bid')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="form-group mb-2 mb-lg-3">
                                                            <label class="col-from-label fs-14 fw-500">{{ translate('Auction Date Range') }}</label>
                                                            <input type="text" class="form-control aiz-date-range @error('auction_date_range') is-invalid @enderror" name="auction_date_range"
                                                                placeholder="{{ translate('Select Date') }}" data-time-picker="true" data-past-disable="true" data-format="DD-MM-Y HH:mm:ss" data-separator=" to " autocomplete="off"
                                                                value="{{ old('auction_date_range') }}">
                                                            @error('auction_date_range')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            @if (addon_is_activated('refund_request'))
                                <div class="pf-flat pf-panel p-3">
                                    <div class="border border-gray-300 rounded-2 px-3 px-lg-4 py-3 py-lg-4 mt-4">
                                        <h5 class="fs-16 fw-700 border-bottom-dashed mb-3 pb-2">{{ translate('Refund') }}</h5>
                                        <div>
                                            <div class="d-flex align-items-center mt-3 mb-2">
                                                <label class="aiz-switch aiz-switch-blue mb-0 pr-2">
                                                    <input type="checkbox" name="refundable" value="1" onchange="isRefundable()"
                                                        @if(get_setting('refund_type') != 'category_based_refund') checked
                                                        @endif>
                                                    <span></span>
                                                </label>
                                                <span class="fs-14 fw-400 d-block" style="margin-top: -6px">{{ translate('Refundable') }}</span>
                                            </div>
                                            <small id="refundable-note" class="text-muted d-none"></small>
                                            <div class="mt-3">
                                                <label class="aiz-checkbox mb-0">
                                                    <input type="checkbox" name="show_refund_notes" value="1">
                                                    <span class="fs-14 fw-400">{{ translate('Show notes in refund section in product description page') }}</span>
                                                    <span class="aiz-square-check" style="width: 20px; height: 20px;"></span>
                                                </label>
                                            </div>
                                        </div>
                                        <div class="mt-4 pt-3 refundable-notes">
                                            <h6 class="fs-14 fw-700 mb-3">{{translate('Note (Add from preset)')}}</h6>
                                            <input type="hidden" name="refund_note_id" id="refund_note_id">
                                            <div class="aiz-carousel gutters-10" data-items="2" data-xxl-items="2" data-xl-items="2"
                                                data-lg-items="2" data-md-items="2" data-sm-items="2" data-xs-items="2"
                                                data-arrows="false" data-dots="false" data-autoplay="false" data-infinite="true"
                                                data-center="false">
                                                @foreach(\App\Models\Note::where("note_type", 'refund')->orderBy('created_at', 'desc')->get() as $refund)
                                                <div class="carousel-box">
                                                    <div class="refund-notes border border-2 border-gray-300 rounded-2 p-3 overflow-hidden has-transition"
                                                        onclick="selectNote(this, 'refund_note_id', 'refund-notes', {{ $refund->id }})"
                                                        data-note-id="{{ $refund->id }}">

                                                        <p class="fs-14 fw-400 m-0 text-truncate-3">
                                                            {{ $refund->getTranslation('description') }}
                                                        </p>
                                                    </div>
                                                </div>
                                                @endforeach
                                            </div>
                                            @can('add_note')
                                                <div class="mt-4">
                                                    <a href="#" id="add_note" data-note-type="refund"
                                                        class="btn btn-block border border-gray-400 border-dashed hov-bg-soft-secondary mt-2 fs-14 rounded-2 d-flex align-items-center justify-content-center"
                                                        onclick="">
                                                        <i class="las la-plus"></i>
                                                        <span class="ml-2">{{ translate('Add Refund Note') }}</span>
                                                    </a>
                                                </div>
                                            @endcan
                                        </div>
                                    </div>
                                </div>
                            @endif
                            @if (addon_is_activated('club_point'))
                                <div class="pf-flat pf-panel p-3">
                                    <div class="rounded-2 px-3 px-lg-4 py-3 py-lg-4 mt-4 club-point-container">
                                        <h5 class="fs-16 fw-700 border-bottom-dashed mb-3 pb-2">{{translate('Clubpoint') }}</h5>
                                        <div class="form-group mb-0">
                                            <label
                                                class="col-from-label fs-14 fw-400">{{ translate('Set Club Point for this product') }}</label>
                                            <input type="number" lang="en" min="0" value="0" step="1" integer-only placeholder="{{ translate('60') }}" name="earn_point" class="form-control">
                                        </div>
                                    </div>
                                </div>
                            @endif

                    </section>
                </div>

                <div class="col-xl-4">
                    <aside class="pf-side">
                        <section class="pf-card">
                            <header><h2>{{ translate('Ready to publish?') }}</h2></header>
                            <ul class="pf-check" id="pf-check">
                                <li data-check="name" data-go="product-name"><button type="button">{{ translate('Product Name') }}</button></li>
                                <li data-check="category" data-go="category"><button type="button">{{ translate('Category') }}</button></li>
                                <li data-check="unit" data-go="unit"><button type="button">{{ translate('Unit') }}</button></li>
                                <li data-check="photo" data-go="pf-photos"><button type="button">{{ translate('Main photo') }}</button></li>
                                <li data-check="price" data-go="pf-price"><button type="button">{{ translate('Price') }}</button></li>
                                <li data-check="stock" data-go="pf-price"><button type="button">{{ translate('Stock') }}</button></li>
                            </ul>
                        </section>
                        <section class="pf-card" aria-hidden="true">
                            <header><h2>{{ translate('Preview') }}</h2></header>
                            <div class="pf-preview">
                                <div class="pf-preview-img"><i class="las la-image"></i><img id="pf-preview-img" alt="" hidden></div>
                                <div class="pf-preview-name" id="pf-preview-name"></div>
                                <div class="pf-preview-price" id="pf-preview-price"></div>
                                <div class="pf-preview-colors" id="pf-preview-colors"></div>
                                <small class="text-muted" id="pf-preview-meta"></small>
                            </div>
                        </section>
                        <section class="pf-card">
                            <header><h2>{{ translate('Show in special sections') }}</h2></header>
                            @foreach (['featured' => 'Featured', 'todays_deal' => 'Todays Deal'] as $field => $label)
                                <div class="pf-toggle">
                                    <span>{{ translate($label) }}</span>
                                    <label class="aiz-switch aiz-switch-blue mb-0">
                                        <input value="1" type="checkbox" name="{{ $field }}" aria-label="{{ translate($label) }}">
                                        <span></span>
                                    </label>
                                </div>
                            @endforeach
                        </section>
                    </aside>
                </div>
            </div>

            <!-- Save bar -->
            <div class="pf-bar">
                <span class="pf-bar-note" id="pf-bar-note"></span>
                <button type="button" name="button" value="draft" class="btn btn-light action-btn" id="saveDraftBtn">{{ translate('Save as Draft') }}</button>
                <button type="submit" name="button" value="unpublish" data-action="unpublish" class="btn btn-light action-btn">{{ translate('Save & Unpublish') }}</button>
                <button type="submit" name="button" value="publish" data-action="publish" class="btn btn-success action-btn">{{ translate('Save & Publish') }}</button>
            </div>
        </form>
    </div>
@endsection

@section('modal')
    <!-- Frequently Bought Product Select Modal -->
    @include('modals.product_select_modal')

    {{-- Note Modal --}}
    @include('modals.note_modal')

    <!-- Single Product Select Modal -->
    @include('modals.products_select_modal')

    <!-- loading Modal -->
    @include('modals.loading_modal')
@endsection

@section('script')
    @include('backend.product.products.create_js')
    @include('partials.product.product_temp_data')
@endsection
