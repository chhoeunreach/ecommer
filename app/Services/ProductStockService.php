<?php

namespace App\Services;

use AizPackages\CombinationGenerate\Services\CombinationService;
use App\Models\ProductStock;
use App\Utility\ProductUtility;
use Illuminate\Support\Facades\Log;

class ProductStockService
{
    public function store(array $data, $product)
    {
        //Log::info('Product Stock Request:', $data);
        $collection = collect($data);

        // Two colors can share one code; without this every variant would be saved twice.
        if (is_array($collection->get('colors'))) {
            $collection['colors'] = array_values(array_unique($collection['colors']));
        }

        $options = ProductUtility::get_attribute_options($collection);
        
        //Generates the combinations of customer choice options
        $combinations = (new CombinationService())->generate_combination($options);
        
        $variant = '';
        if (count($combinations) > 0) {
            $product->variant_product = 1;
            $product->save();
            foreach ($combinations as $key => $combination) {
                $str = ProductUtility::get_combination_string($combination, $collection);
                $fieldKey = md5($str);

                // Storage can be split across several rows per combination (one per storage
                // value); the tracker lists every row key that belongs to this combination.
                $rowKeys = request()->input('storage_rows_' . $fieldKey, [$fieldKey]);
                if (!is_array($rowKeys) || count($rowKeys) === 0) {
                    $rowKeys = [$fieldKey];
                }

                foreach (array_unique($rowKeys) as $rowKey) {
                    // If the user removed this variant row from the UI, its inputs won't be in the request.
                    if (!request()->has('price_' . $rowKey)) {
                        continue;
                    }

                    $product_stock = new ProductStock();
                    $product_stock->product_id = $product->id;
                    $product_stock->variant = $str;
                    $product_stock->price = request()->input('price_' . $rowKey) ?? 0;
                    $product_stock->sku = request()->input('sku_' . $rowKey, $str);
                    $product_stock->storage = is_array(request()->input('storage_' . $rowKey)) ? implode(',', request()->input('storage_' . $rowKey)) : request()->input('storage_' . $rowKey);
                    $product_stock->country = is_array(request()->input('country_' . $rowKey)) ? implode(',', request()->input('country_' . $rowKey)) : request()->input('country_' . $rowKey);
                    $product_stock->condition = is_array(request()->input('condition_' . $rowKey)) ? implode(',', request()->input('condition_' . $rowKey)) : request()->input('condition_' . $rowKey);
                    $product_stock->code = request()->input('code_' . $rowKey);
                    $product_stock->qty = request()->input('qty_' . $rowKey) ?? 0;
                    $product_stock->image = request()->input('img_' . $rowKey);
                    $product_stock->warranty_id = request()->input('warranty_' . $rowKey) ?: null;
                    $product_stock->save();
                }
            }

            $product->unit_price = $product->stocks()->min('price') ?? 0;
            $product->save();
        } else {
            $product->variant_product = 0;
            $product->save();
            unset($collection['colors_active'], $collection['colors'], $collection['choice_no']);
            $qty = $collection['current_stock'];
            $price = $collection['unit_price'];
            unset($collection['current_stock']);

            $data = $collection->merge(compact('variant', 'qty', 'price'))->toArray();
            
            ProductStock::create($data);
        }
    }

    public function product_duplicate_store($product_stocks , $product_new)
    {
        foreach ($product_stocks as $key => $stock) {
            $product_stock              = new ProductStock;
            $product_stock->product_id  = $product_new->id;
            $product_stock->variant     = $stock->variant;
            $product_stock->price       = $stock->price;
            $product_stock->sku         = null;
            $product_stock->qty         = $stock->qty;
            $product_stock->storage     = $stock->storage;
            $product_stock->condition   = $stock->condition;
            $product_stock->country     = $stock->country;
            $product_stock->image       = $stock->image;
            $product_stock->warranty_id = $stock->warranty_id;
            $product_stock->save();
        }
    }
}
