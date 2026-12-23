<script type="text/javascript">
    var duplicateProductUrl = "{{ route('products.duplicate', ':id') }}";
    var currencySymbol = @json(currency_symbol());

    @include('backend.product.products.storage_variant_js')

    /* ---------- Variants ---------- */

    var skuRequest = null;

    // Colors are "on" as soon as one is chosen; there is no separate switch.
    function syncColorsActive() {
        $('input[name="colors_active"]').prop('checked', ($('#colors').val() || []).length > 0);
    }

    // Colors are saved by code. Two names with one code would save every variant twice.
    function dropSameCodeColors() {
        var seen = {};
        var $extra = $('#colors option:selected').filter(function () {
            var repeated = seen[this.value];
            seen[this.value] = true;
            return repeated;
        });
        if ($extra.length) {
            $extra.prop('selected', false);
            $('#colors').selectpicker('refresh');
        }
    }

    function update_sku() {
        dropSameCodeColors();
        syncColorsActive();

        var hasColors = $('input[name="colors_active"]').is(':checked');
        $('#variant-div-show-hide').toggle(hasColors);
        $('#show-hide-div').toggle(!hasColors);

        // Only the newest request counts; an older, slower one must not overwrite it.
        if (skuRequest) {
            skuRequest.abort();
            skuRequest = null;
        }

        if (!hasColors) {
            $('#sku_combination').empty().removeClass('is-loading');
            setSaving(false);
            refreshSummary();
            return;
        }

        // Saving while the table reloads would lose variants.
        setSaving(true);
        $('#sku_combination').addClass('is-loading');

        var request = skuRequest = $.ajax({
            type: 'POST',
            url: '{{ route('products.sku_combination') }}',
            data: $('#aizSubmitForm').serialize() + '&variant_layout=rows&' + $.param({pf_rows: rowKeysByColor()}),
            global: false, // no full-screen loader for a table refresh
            success: function (data) {
                $('#sku_combination').html(data);
                fillNewColors();
                $('#sku_combination [data-toggle="aizuploader"]').each(function () {
                    if ($(this).find('.selected-files').val()) {
                        AIZ.uploader.inputSelectPreviewGenerate($(this));
                    }
                });
            },
            error: function (xhr, status) {
                if (status !== 'abort') {
                    AIZ.plugins.notify('danger', '{{ translate('The variants could not be loaded. Change a color to try again.') }}');
                }
            },
            complete: function () {
                if (skuRequest !== request) {
                    return;
                }
                skuRequest = null;
                $('#sku_combination').removeClass('is-loading');
                setSaving(false);
                refreshSummary();
            }
        });
    }

    function setSaving(busy) {
        $('.pf-bar .action-btn').prop('disabled', busy);
    }

    $('#colors').on('change', update_sku);

    /* Storage sizes: choosing one adds it to every color, unchoosing removes it. */

    var DEFAULT_QTY = 10;
    var rowNumber = 0;

    function field($row, name) { return $row.find('[data-v="' + name + '"]'); }
    function allRows() { return $('#sku_combination .pf-v'); }
    function chosenSizes() { return $('.pf-storage:checked').map(function () { return this.value; }).get(); }
    function rowsOfSize($scope, size) {
        return $scope.find('.pf-v').filter(function () { return field($(this), 'storage').val() === size; });
    }

    // The value shared by all rows, or null when they differ.
    function commonValue($rows, name) {
        var values = $rows.map(function () { return field($(this), name).val(); }).get();
        return values.length && values.every(function (value) { return value === values[0]; }) ? values[0] : null;
    }

    function rowKeysByColor() {
        var keys = {};
        $('#sku_combination .pf-color').each(function () {
            keys[$(this).data('color-id')] = $(this).find('.pf-v').map(function () { return $(this).attr('data-key'); }).get();
        });
        return keys;
    }

    // A new row starts with whatever the other colors already use for that size.
    function addRow($color, size) {
        var $same = rowsOfSize($('#sku_combination'), size);
        var $others = allRows();
        var fieldKey = $color.attr('data-field-key');
        var key = fieldKey + '_s' + Date.now() + (rowNumber += 1);
        var $row = $($.trim($('#pf-row-template').html()).replace(/__KEY__/g, key).replace(/__FIELD__/g, fieldKey));
        var price = commonValue($same, 'price');
        var qty = commonValue($same, 'qty');

        field($row, 'storage').val(size);
        field($row, 'price').val(price !== null ? price : (Number($('#unit_price').val()) || ''));
        field($row, 'qty').val(qty !== null ? qty : DEFAULT_QTY);
        field($row, 'sku').val(defaultSku($color, size));
        ['condition', 'country', 'warranty'].forEach(function (name) {
            field($row, name).val(commonValue($others, name) || '');
        });
        $row.appendTo($color.find('.pf-color-rows'));
    }

    function defaultSku($color, size) {
        return $color.attr('data-color-name') + (size ? '-' + size : '');
    }

    function sortRows($color) {
        var order = $('.pf-storage').map(function () { return this.value; }).get();
        var $rows = $color.find('.pf-v').sort(function (a, b) {
            return order.indexOf(field($(a), 'storage').val()) - order.indexOf(field($(b), 'storage').val());
        });
        $color.find('.pf-color-rows').append($rows);
    }

    function fillNewColors() {
        var sizes = chosenSizes();
        $('#sku_combination .pf-color').each(function () {
            var $color = $(this);
            if (!$color.find('.pf-v').length) {
                (sizes.length ? sizes : ['']).forEach(function (size) { addRow($color, size); });
            }
            $color.find('[data-toggle="aizuploader"]').each(function () {
                if ($(this).find('.selected-files').val()) {
                    AIZ.uploader.inputSelectPreviewGenerate($(this));
                }
            });
        });
    }

    $('#pf-sizes').on('change', '.pf-storage', function () {
        var size = this.value;
        var isOn = this.checked;

        $('#sku_combination .pf-color').each(function () {
            var $color = $(this);
            if (!isOn) {
                rowsOfSize($color, size).remove();
                if (!$color.find('.pf-v').length) addRow($color, '');
                return;
            }
            if (rowsOfSize($color, size).length) return;

            // The row without a size becomes the first size and keeps its values.
            var $blank = rowsOfSize($color, '').first();
            if ($blank.length) {
                field($blank, 'storage').val(size);
                var $sku = field($blank, 'sku');
                if (!$sku.val() || $sku.val() === defaultSku($color, '')) $sku.val(defaultSku($color, size));
            } else {
                addRow($color, size);
            }
            sortRows($color);
        });
        refreshSummary();
    });

    /* All colors: shows what the rows have in common and changes them together. */

    function refreshVariants() {
        var $rows = allRows();
        var sizes = chosenSizes().filter(function (size) { return rowsOfSize($('#sku_combination'), size).length; });
        if (!sizes.length) sizes = [''];

        $('#pf-all').toggle($rows.length > 1);
        var $all = $('#pf-all-rows').toggle($('#sku_combination .pf-color').length > 1);
        var shown = $all.children().map(function () { return $(this).attr('data-size'); }).get();

        if (shown.join('|') !== sizes.join('|') || shown.length !== sizes.length) {
            $all.empty();
            sizes.forEach(function (size) {
                var box = function (name, text, label, step) {
                    return $('<label class="pf-v-field">').append($('<span>').text(text),
                        $('<input type="number" min="0" class="form-control">').attr({'data-all': name, step: step, 'aria-label': label}));
                };
                $('<div class="pf-v-main">').attr('data-size', size).append(
                    $('<div class="pf-v-size">').append($('<strong>').text(size || '{{ translate('Every color') }}')),
                    box('price', currencySymbol, '{{ translate('Price') }}', '0.01'),
                    box('qty', '{{ translate('Qty') }}', '{{ translate('Quantity') }}', '1')
                ).appendTo($all);
            });
        }
        $all.find('input').not(document.activeElement).each(function () {
            var value = commonValue(rowsOfSize($('#sku_combination'), $(this).closest('[data-size]').attr('data-size')), $(this).data('all'));
            this.value = value === null ? '' : value;
            this.placeholder = value === null ? '{{ translate('Different') }}' : '0';
        });
        $('.pf-all-shared select').each(function () {
            var value = commonValue($rows, $(this).data('all'));
            this.value = value === null ? '__mixed' : value;
        });

        $rows.each(function () {
            var $row = $(this);
            var details = ['condition', 'country', 'warranty'].map(function (name) {
                var $select = field($row, name);
                return $select.val() ? $.trim($select.find('option:selected').text()) : '';
            }).filter(Boolean);
            var size = field($row, 'storage').val();
            field($row, 'storage').prop('disabled', !size);
            $row.find('.pf-v-size strong').text(size || '{{ translate('One size') }}');
            $row.find('.pf-v-size small').text(details.join(' · '));
        });

        $('#sku_combination .pf-color').each(function () {
            var $color = $(this);
            var stock = $color.find('[data-v="qty"]').get().reduce(function (sum, input) { return sum + (Number(input.value) || 0); }, 0);
            $color.find('.pf-color-head small').text(stock + ' {{ translate('in stock') }}');
            var $missing = $color.find('.pf-color-missing').empty();
            chosenSizes().forEach(function (size) {
                if (!rowsOfSize($color, size).length) {
                    $('<button type="button" class="pf-chip-add">').attr('data-size', size).text('+ ' + size).appendTo($missing);
                }
            });
        });
    }

    $('#pf-all').on('input', 'input', function () {
        if (this.value === '') return;
        field(rowsOfSize($('#sku_combination'), $(this).closest('[data-size]').attr('data-size')), $(this).data('all')).val(this.value);
    }).on('input', 'select', function () { // 'input' comes before 'change', whose refresh would reset it
        var name = $(this).data('all');
        if (this.value === '__new') {
            add_new_fixed_attribute_value($(this).find(':selected').data('attribute-id'), $.trim(this.parentNode.firstChild.textContent), name + '_');
        } else {
            field(allRows(), name).val(this.value);
        }
        refreshVariants();
    }).on('focusout', refreshVariants);

    $(document).on('fixed-attribute-value-added', function (event, prefix, value) {
        var name = prefix.slice(0, -1);
        if (name === 'storage') {
            var $chip = $('.pf-storage').filter(function () { return this.value === value; });
            if (!$chip.length) {
                $chip = $('<input type="checkbox" class="pf-storage">').val(value);
                $('<label>').append($chip, $('<span>').text(value)).insertBefore('#pf-sizes .pf-chip-add');
            }
            if (!$chip.prop('checked')) $chip.prop('checked', true).trigger('change');
            return;
        }
        var template = document.getElementById('pf-row-template').content;
        $('[data-all="' + name + '"], #sku_combination [data-v="' + name + '"]').add($(template).find('[data-v="' + name + '"]')).each(function () {
            if ($(this).find('option').filter(function () { return this.value === value; }).length) return;
            var $new = $(this).find('option[value="__new"]');
            var $option = $('<option>').val(value).text(value);
            $new.length ? $option.insertBefore($new) : $option.appendTo(this);
        });
        $('[data-all="' + name + '"]').val(value).trigger('input');
    });

    $('#sku_combination').on('click', '.pf-v-toggle', function () {
        var $more = $(this).closest('.pf-v').find('.pf-v-more');
        $more.prop('hidden', !$more.prop('hidden'));
        $(this).attr('aria-expanded', String(!$more.prop('hidden')));
    }).on('click', '.pf-v-remove', function () {
        var $color = $(this).closest('.pf-color');
        if ($color.find('.pf-v').length === 1) {
            removeProductColor($color.data('color-id'));
            return;
        }
        var size = field($(this).closest('.pf-v'), 'storage').val();
        $(this).closest('.pf-v').remove();
        if (!rowsOfSize($('#sku_combination'), size).length) {
            $('.pf-storage').filter(function () { return this.value === size; }).prop('checked', false);
        }
        refreshSummary();
    }).on('click', '.pf-color-missing button', function () {
        var $color = $(this).closest('.pf-color');
        addRow($color, $(this).attr('data-size'));
        sortRows($color);
        refreshSummary();
    });

    // A renamed color gets a new key on the server, so reload the rows (values are kept).
    $(document).ajaxSuccess(function (event, xhr, settings) {
        if (settings.url === '{{ route('colors.update') }}') update_sku();
    });

    /* ---------- Category ---------- */

    // The main category is always one of the product's categories. Changing it
    // removes the previous one, unless it was picked separately.
    var autoCategory = null;

    function syncMainCategory() {
        var main = $('#category_id').val();
        var $related = $('#category_ids');

        $related.find('option').prop('disabled', false);
        if (autoCategory && autoCategory !== main) {
            $related.find('option[value="' + autoCategory + '"]').prop('selected', false);
            autoCategory = null;
        }
        if (main) {
            var $option = $related.find('option[value="' + main + '"]');
            if (!$option.prop('selected')) {
                autoCategory = main;
            }
            $option.prop('selected', true).prop('disabled', true);
        }
        $related.selectpicker('refresh');
    }

    // Disabled options are not sent with a form, so switch it on just before saving.
    function enableMainCategory() {
        var main = $('#category_id').val();
        if (main) {
            $('#category_ids option[value="' + main + '"]').prop('disabled', false).prop('selected', true);
        }
    }

    $('#category_id').on('change', function () {
        syncMainCategory();
        isRefundable();
    });

    /* ---------- Checklist and preview ---------- */

    function money(value) {
        return currencySymbol + Number(value || 0).toLocaleString(undefined, {maximumFractionDigits: 2});
    }

    function variantNumbers(prefix) {
        return $('#sku_combination input[name^="' + prefix + '"]').map(function () { return Number(this.value) || 0; }).get();
    }

    function checklist() {
        var hasColors = $('input[name="colors_active"]').is(':checked');
        var prices = hasColors ? variantNumbers('price_') : [Number($('#unit_price').val()) || 0];
        var quantities = hasColors ? variantNumbers('qty_') : [Number($('#current_stock').val()) || 0];
        return {
            name: !!$.trim($('#product-name').val()),
            category: !!$('#category_id').val(),
            unit: !!$('#unit_id').val(),
            photo: !!$('input[name="thumbnail_img"]').val(),
            price: prices.length > 0 && prices.every(function (price) { return price > 0; }),
            stock: quantities.some(function (quantity) { return quantity > 0; }),
            prices: prices,
            quantities: quantities,
            hasColors: hasColors
        };
    }

    function refreshSummary() {
        refreshVariants();
        var state = checklist();
        var missing = 0;

        $('#pf-check li').each(function () {
            var done = state[$(this).data('check')];
            $(this).toggleClass('is-done', done);
            missing += done ? 0 : 1;
        });
        $('#basic-information .pf-step').toggleClass('is-done', state.name && state.category && state.unit);
        $('#pf-photos .pf-step').toggleClass('is-done', state.photo);
        $('#pf-price .pf-step').toggleClass('is-done', state.price && state.stock);
        $('#pf-bar-note').text(missing
            ? '{{ translate('Still to fill in') }}: ' + $('#pf-check li:not(.is-done) button').map(function () { return $.trim($(this).text()); }).get().join(', ')
            : '{{ translate('All set. You can publish this product.') }}');

        var total = state.quantities.reduce(function (sum, quantity) { return sum + quantity; }, 0);
        var low = state.prices.length ? Math.min.apply(null, state.prices) : 0;
        var high = state.prices.length ? Math.max.apply(null, state.prices) : 0;
        var discount = Number($('#discount').val()) || 0;
        var after = $('#discount_type').val() === 'percent' ? low * (1 - discount / 100) : low - discount;

        $('#pf-preview-name').text($('#product-name').val() || '{{ translate('Product Name') }}');
        var $price = $('#pf-preview-price').empty();
        if (discount > 0 && after >= 0) {
            $price.append(document.createTextNode(money(after)), $('<del>').text(money(low)));
        } else {
            $price.text(low === high ? money(low) : money(low) + ' - ' + money(high));
        }
        var $colors = $('#pf-preview-colors').empty();
        ($('#colors').val() || []).forEach(function (code) { $('<i>').css('background', code).appendTo($colors); });
        $('#pf-preview-meta').text(total + ' {{ translate('in stock') }}');
        $('#pf-variant-count').text(state.hasColors ? state.prices.length + ' {{ translate('variants') }}, ' + total + ' {{ translate('in stock') }}' : '');
    }

    $('#pf-check').on('click', 'button', function () {
        var target = document.getElementById($(this).parent().data('go'));
        target.scrollIntoView({behavior: 'smooth', block: 'center'});
        if (target.matches('input')) {
            target.focus({preventScroll: true});
        }
    });

    $('#aizSubmitForm').on('input change', refreshSummary);

    // The uploader fills its hidden field without an event, so watch the preview instead.
    new MutationObserver(function () {
        var $image = $('#pf-thumb .file-preview img').first();
        $('#pf-preview-img').prop('hidden', !$image.length).attr('src', $image.attr('src') || null);
        $('.pf-preview-img > i').toggle(!$image.length);
        refreshSummary();
    }).observe(document.querySelector('#pf-thumb .file-preview'), {childList: true, subtree: true});

    $('.pf-drop').on('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            $(this).trigger('click');
        }
    });

    /* ---------- Optional panels ---------- */

    // Sliders measure themselves while hidden, so let them measure again when shown.
    $('.pf-panel').on('toggle', function () {
        if (this.open) {
            $(this).find('.slick-initialized').slick('setPosition');
        }
    });

    // Never leave an error inside a closed panel.
    function revealErrors() {
        $('.pf-panel').removeClass('has-error').has('.is-invalid').addClass('has-error').prop('open', true);
    }
    document.getElementById('aizSubmitForm').addEventListener('invalid', function (event) {
        $(event.target).closest('.pf-panel').prop('open', true);
    }, true);
    $(document).ajaxError(function (event, xhr) {
        if (xhr.status === 422) {
            revealErrors();
        }
    });

    $('#auction_product').on('change', function () {
        $('#auction-fields').toggleClass('d-none', !this.checked).find('input').prop('disabled', !this.checked);
    });

    $('[name=shipping_type]').on('change', function () {
        $('.flat_rate_shipping_div').toggle($('[name=shipping_type]:checked').val() === 'flat_rate');
    });

    /* ---------- Saving ---------- */

    // Enter in a text field must not save the product.
    $('#aizSubmitForm').on('keydown', 'input', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });

    // Warn before customers can see a product with no photo, price or stock.
    var publishConfirmed = false;
    $('.pf-bar [data-action="publish"]').on('click', function (event) {
        var button = this;
        var state = checklist();
        var missing = $('#pf-check li').filter(function () {
            return ['photo', 'price', 'stock'].indexOf($(this).data('check')) !== -1 && !state[$(this).data('check')];
        }).map(function () { return $.trim($(this).text()); }).get();

        // Name, category and unit are checked by the server, next to the field.
        if (publishConfirmed || !missing.length || !state.name || !state.category || !state.unit || !window.Swal) {
            publishConfirmed = false;
            return;
        }

        event.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: '{{ translate('Publish anyway?') }}',
            text: '{{ translate('Not filled in') }}: ' + missing.join(', '),
            showCancelButton: true,
            confirmButtonText: '{{ translate('Publish') }}',
            cancelButtonText: '{{ translate('Go back') }}',
            reverseButtons: true
        }).then(function (result) {
            if (result.isConfirmed) {
                publishConfirmed = true;
                button.click();
            }
        });
    });

    // Runs before the shared submit handler reads the form.
    document.getElementById('aizSubmitForm').addEventListener('submit', enableMainCategory, true);

    var draftProductId = null;

    $('#saveDraftBtn').on('click', function () {
        var $button = $(this);
        var label = '{{ translate('Save as Draft') }}';

        enableMainCategory();
        var formData = new FormData($('#aizSubmitForm')[0]);
        syncMainCategory();
        if (draftProductId) {
            formData.append('id', draftProductId);
        }

        $('#aizSubmitForm').find('.is-invalid').removeClass('is-invalid');
        $('#aizSubmitForm').find('.invalid-feedback').remove();
        setSaving(true);
        $button.html('<i class="las la-spinner la-spin"></i> ' + AIZ.local.saving_as_draft);

        $.ajax({
            url: "{{ route('products.store_as_draft') }}",
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function (response) {
                if (!response.success) {
                    AIZ.plugins.notify('danger', response.message);
                    return;
                }
                draftProductId = response.product_id;
                // From now on the save buttons update this draft instead of adding a second product.
                $('#aizSubmitForm').attr('action', "{{ url('admin/products/update') }}/" + draftProductId);
                AIZ.plugins.notify('success', response.message);
                savedClearTempdata();
            },
            error: function (xhr) {
                var body = xhr.responseJSON || {};
                if (xhr.status === 422 && body.errors) {
                    $.each(body.errors, function (field, messages) {
                        $('#aizSubmitForm [name="' + field + '"]').addClass('is-invalid').closest('.form-group')
                            .append($('<div class="invalid-feedback d-block">').text(messages[0]));
                    });
                    AIZ.plugins.notify('danger', Object.values(body.errors)[0][0]);
                } else {
                    AIZ.plugins.notify('danger', body.message || '{{ translate('The draft could not be saved. Please try again.') }}');
                }
            },
            complete: function () {
                setSaving(false);
                $button.text(label);
            }
        });
    });

    // 15-digit number, used for barcodes and SKUs.
    function generateNumber(inputId, button) {
        $('#' + inputId).val(Date.now().toString() + Math.floor(Math.random() * 100).toString().padStart(2, '0')).trigger('blur');
        $(button).text('{{ translate('Regenerate') }}');
    }

    $(function () {
        $('#auction_product').trigger('change');
        syncMainCategory();
        warrantySelection();
        isRefundable();
        refreshSummary();

        // Filled by product_temp_data, which runs after this.
        var saved = {};
        try { saved = JSON.parse(localStorage.getItem('tempdataproduct_physical')) || {}; } catch (error) { saved = {}; }
        var hasSaved = localStorage.getItem('tempload_physical') === 'yes' && Object.keys(saved).length > 0;
        $('#pf-restored').toggleClass('d-none', !hasSaved);
        setTimeout(function () {
            refreshSummary();
            $('#pf-discount').prop('open', Number($('#discount').val()) > 0);
        }, 0);
    });

    /* ---------- Unchanged helpers ---------- */

    function fq_bought_product_selection_type(){
        var productSelectionType = $("input[name='frequently_bought_selection_type']:checked").val();
        if(productSelectionType == 'product'){
            $('.fq_bought_select_product_div').removeClass('d-none');
            $('.fq_bought_select_category_div').addClass('d-none');
        }
        else if(productSelectionType == 'category'){
            $('.fq_bought_select_category_div').removeClass('d-none');
            $('.fq_bought_select_product_div').addClass('d-none');
        }
    }

    function showFqBoughtProductModal() {
        $('#fq-bought-product-select-modal').modal('show', {backdrop: 'static'});
    }

    function filterFqBoughtProduct() {
        var searchKey = $('input[name=search_keyword]').val();
        var fqBroughCategory = $('select[name=fq_brough_category]').val();
        $.post('{{ route('product.search') }}', { _token: AIZ.data.csrf, product_id: null, search_key:searchKey, category:fqBroughCategory, product_type:"physical" }, function(data){
            $('#product-list').html(data);
            AIZ.plugins.sectionFooTable('#product-list');
        });
    }

    function addFqBoughtProduct() {
        var selectedProducts = [];
        $("input:checkbox[name=fq_bought_product_id]:checked").each(function() {
            selectedProducts.push($(this).val());
        });

        var fqBoughtProductIds = [];
        $("input[name='fq_bought_product_ids[]']").each(function() {
            fqBoughtProductIds.push($(this).val());
        });

        var productIds = selectedProducts.concat(fqBoughtProductIds.filter((item) => selectedProducts.indexOf(item) < 0))

        $.post('{{ route('get-selected-products') }}', { _token: AIZ.data.csrf, product_ids:productIds}, function(data){
            $('#fq-bought-product-select-modal').modal('hide');
            $('#selected-fq-bought-products').html(data);
            AIZ.plugins.sectionFooTable('#selected-fq-bought-products');
        });
    }

    function warrantySelection(){
        if($('input[name="has_warranty"]').is(':checked')) {
            $('.warranty_selection_div').removeClass('d-none');
            $('#warranty_id').attr('required', true);
        }
        else {
            $('.warranty_selection_div').addClass('d-none');
            $('#warranty_id').removeAttr('required');
        }
    }

    function isRefundable() {
        const refundType = "{{ get_setting('refund_type') }}";
        const $refundable = $('input[name="refundable"]');
        const categoryId = $('#category_id').val();
        const $note = $('#refundable-note');

        $refundable.off('change.isRefundableLock');

        if (!refundType) {
            $refundable.prop('checked', false);
            $refundable.prop('disabled', true);
            $('.refundable-notes').addClass('d-none');
            $note.text('{{ translate("Refund system is not configured.") }}')
                .removeClass('d-none');
            return;
        }

        if (refundType !== 'category_based_refund') {
            $refundable.prop('disabled', false);
            $note.addClass('d-none');
            $('.refundable-notes').toggleClass('d-none', !$refundable.is(':checked'));
            return;
        }

        if (!categoryId) {
            $refundable.prop('checked', false);
            $refundable.prop('disabled', true);
            $('.refundable-notes').addClass('d-none');
            $note.text('{{ translate("Your refund type is category based. At first select the main category.") }}')
                .removeClass('d-none');
            return;
        }

        $.ajax({
            type: 'POST',
            url: '{{ route("admin.products.check_refundable_category") }}',
            data: {
                _token: '{{ csrf_token() }}',
                category_id: categoryId
            },
            success: function (response) {
                if (response.status === 'success' && response.is_refundable) {
                    $refundable.prop('disabled', false);
                    $note.text('{{ translate("This product allows refunds.") }}')
                        .removeClass('d-none');
                    $refundable.on('change.isRefundableLock', function () {
                        $('.refundable-notes').toggleClass('d-none', !$refundable.is(':checked'));
                    });
                } else {
                    $refundable.prop('checked', false);
                    $refundable.prop('disabled', true);
                    $('.refundable-notes').addClass('d-none');
                    $note.text('{{ translate("Selected main category has no refund. Select a refundable category.") }}')
                        .removeClass('d-none');
                }
            },
            error: function () {
                $refundable.prop('checked', false);
                $refundable.prop('disabled', true);
                $('.refundable-notes').addClass('d-none');
                $note.text('{{ translate("Could not verify category refund status.") }}')
                    .removeClass('d-none');
            }
        });
    }

    function noteModal(noteType){
        $.post('{{ route('get_notes') }}',{_token:'{{ @csrf_token() }}', note_type: noteType}, function(data){
            $('#note_modal #note_modal_content').html(data);
            $('#note_modal').modal('show', {backdrop: 'static'});
        });
    }

    function addNote(noteId, noteType){
        var noteDescription = $('#note_description_'+ noteId).val();
        $('#'+noteType+'_note_id').val(noteId);
        $('#'+noteType+'_note').html(noteDescription);
        $('#'+noteType+'_note').addClass('border border-gray my-2 p-2');
        $('#note_modal').modal('hide');
    }

    function showProductSelectModal() {
        $('#products_select_modal').modal('show', {backdrop: 'static'});
        $('#products_select_modal #modal-title-text').text("{{ translate('Copy Products') }}");
        $('#products_select_modal .action-btn').text("{{ translate('Copy') }}").attr('onclick', 'duplicateProduct()');
        filterProductByCategory();
    }

    function filterProductByCategory() {
        var searchKey = $('input[name=search_product_keyword]').val();
        var selectedCategory = $('select[name=selected_Products_category]').val();
        $.post('{{ route('products.search') }}', { _token: AIZ.data.csrf, product_id: null, search_key:searchKey, category:selectedCategory, product_type:"physical",single_select: 1 }, function(data){
            $('#products-list').html(data);
            AIZ.plugins.sectionFooTable('#products-list');
        });
    }

    function generateWithAI(selectedSections = null) {
        let productName = ($('input[name="name"]').val() || '').trim();

        if (!productName) {
            AIZ.plugins.notify('warning', '{{ translate("Please enter a product name first") }}');
            return;
        }

        let textEl = $('#' + selectedSections + '-generate');
        let iconEl = $('#' + selectedSections).find('img').first();
        textEl.addClass('generate-gradient-text');
         $('#' + selectedSections).addClass('animated-gradient-border');
        iconEl.attr('src', '{{ static_asset("assets/img/generate-icon-2.svg") }}');
        textEl.html('{{ translate("Generating") }}...');


        let inputData = {};

        let $scope = selectedSections
            ? $('#' + selectedSections)
            : $('#aizSubmitForm');

        $scope.find('input[name]:not(:disabled), select[name]:not(:disabled), textarea[name]:not(:disabled)')
        .each(function () {
            let name = $(this).attr('name');
            if (!name) return;

            if (name.endsWith('[]')) {
                name = name.replace('[]', '');
            }

            if ($(this).is(':checkbox')) {
                inputData[name] = $(this).is(':checked') ? 1 : 0;
            } 
            else if ($(this).is(':radio')) {
                if ($(this).is(':checked')) {
                    inputData[name] = $(this).val();
                }
            } 
            else {
                inputData[name] = $(this).val();
            }
        });

        // alert(selectedSections);
        // alert(JSON.stringify(inputData));

        $.ajax({
            url: '{{ route("products.generate-with-ai") }}',
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                product_name: productName,
                input_data: inputData,
                section: selectedSections
            },
            success: function(response) {
                textEl.text('{{ translate("Regenerate") }}');
                if (response.success) {
                    fillGeneratedData(response.data);
                    AIZ.plugins.notify('success', '{{ translate("Product content generated successfully!") }}');
                } else {
                    AIZ.plugins.notify('danger', response.message || '{{ translate("Failed to generate content") }}');
                }
            },
            error: function(xhr) {
                console.error(xhr);
                var errorMessage = '{{ translate("Error connecting to AI service") }}';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    errorMessage = xhr.responseJSON.message;
                }
                AIZ.plugins.notify('danger', errorMessage);
            },
            complete: function() {
                textEl.removeClass('generate-gradient-text');
                $('#' + selectedSections).removeClass('animated-gradient-border');
                iconEl.attr('src', '{{ static_asset("assets/img/generate-icon.svg") }}');
                $('#generateWithAI').prop('disabled', false)
            }
        });
    }

    function fillGeneratedData(data) {
       // console.log('AI Generated Data:', data);

        $.each(data, function(fieldName, fieldValue) {
            if (!fieldValue && fieldValue !== 0) return; // Skip empty values if preferred

            // 1. find the element by name
            let $field = $(`[name="${fieldName}"], [name="${fieldName}[]"]`);

            // 2. Summernote (Description)
            if (fieldName === 'description') {
                let $editor = $('.aiz-text-editor');
                if ($editor.length && typeof $editor.summernote === 'function') {
                    $editor.summernote('code', fieldValue || '');
                    return; // Exit current iteration
                }
            }

            // for tagify
            if ($field.hasClass('aiz-tag-input') || fieldName.includes('tag') || fieldName === 'meta_keywords') {
                handleTagify($field, fieldValue);
                return;
            }

            // 4. Generic Dynamic filed (Barcode, HSN, Meta, Unit, Price, etc.)
            if ($field.length) {
                $field.val(fieldValue).trigger('input').trigger('change');
            }
        });
    }

    function handleTagify($input, fieldValue) {
        let tagifyTags = fieldValue;
        if (typeof fieldValue === 'string') {
            try { tagifyTags = JSON.parse(fieldValue); } 
            catch (e) { tagifyTags = fieldValue.split(',').map(t => ({ value: t.trim() })); }
        } else if (Array.isArray(fieldValue) && typeof fieldValue[0] === 'string') {
            tagifyTags = fieldValue.map(tag => ({ value: tag }));
        }

        let tagifyInstance = $input[0].tagify || $input.data('tagify');
        if (tagifyInstance) {
            tagifyInstance.removeAllTags();
            tagifyInstance.addTags(tagifyTags);
        } else {
            // Fallback
            let tagValues = tagifyTags.map(t => t.value || t).join(',');
            $input.val(tagValues).trigger('change');
        }
    }

        function selectNote(element, hiddenInputId, wrapperClass, noteId) {
        // Set hidden input value
        document.getElementById(hiddenInputId).value = noteId;

        // Remove border-primary from all siblings
        document.querySelectorAll('.' + wrapperClass).forEach(function(el){
            el.classList.remove('border-primary');
        });

        // Add border-primary to clicked
        element.classList.add('border-primary');
    }
</script>
