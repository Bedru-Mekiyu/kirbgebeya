<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\ResourceCollection;
use App\Models\Review;
use App\Models\Attribute;


class ProductDetailCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function ($data) {
                $precision = 2;
                $calculable_price = home_discounted_base_price($data, false);
                $calculable_price = number_format($calculable_price, $precision, '.', '');
                $calculable_price = floatval($calculable_price);
                // $calculable_price = round($calculable_price, 2);
                $photo_paths = get_images_path($data->photos);

                $photos = [];


                if (!empty($photo_paths)) {
                    for ($i = 0; $i < count($photo_paths); $i++) {
                        if ($photo_paths[$i] != "") {
                            $item = array();
                            $item['variant'] = "";
                            $item['path'] = $photo_paths[$i];
                            $photos[] = $item;
                        }
                    }
                }

                foreach ($data->stocks as $stockItem) {
                    if ($stockItem->image != null && $stockItem->image != "") {
                        $item = array();
                        $item['variant'] = $stockItem->variant;
                        $item['path'] = uploaded_asset($stockItem->image);
                        $photos[] = $item;
                    }
                }

                $brand = [
                    'id' => 0,
                    'name' => "",
                    'slug' => "",
                    'logo' => "",
                ];

                if ($data->brand != null) {
                    $brand = [
                        'id' => $data->brand->id,
                        'slug' => $data->brand->slug,
                        'name' => $data->brand->getTranslation('name'),
                        'logo' => uploaded_asset($data->brand->logo),
                    ];
                }

                $firstStock = $data->stocks->first();
                $whole_sale = [];
                if (addon_is_activated('wholesale') && $firstStock != null) {
                    $whole_sale = ProductWholesaleResource::collection($firstStock->wholesalePrices);
                }

                $shop = optional($data->user)->shop;
                $discountedRange = (string) home_discounted_price($data, false);
                $rangeParts = array_map('trim', explode('-', $discountedRange));
                $baseParts = array_map('trim', explode('-', (string) home_discounted_base_price($data, false)));
                $lowDiscounted = (float) ($rangeParts[0] ?? 0);
                $highDiscounted = (float) ($rangeParts[1] ?? $lowDiscounted);
                $lowBase = (float) ($baseParts[0] ?? 0);
                $priceHighLow = ($lowBase == $highDiscounted || count($rangeParts) < 2)
                    ? format_price($lowDiscounted)
                    : "From " . format_price($lowDiscounted) . " to " . format_price($highDiscounted);

                return [
                    'id' => (int)$data->id,
                    'name' => $data->getTranslation('name'),
                    'added_by' => $data->added_by,
                    'seller_id' => (int) ($data->user_id ?? optional($data->user)->id ?? 0),
                    'shop_id' => $data->added_by == 'admin' ? 0 : (int) (optional($shop)->id ?? 0),
                    'shop_slug' => $data->added_by == 'admin' ? '' : (optional($shop)->slug ?? ''),
                    'shop_name' => $data->added_by == 'admin' ? translate('In House Product') : (optional($shop)->name ?? ''),
                    'shop_logo' => $data->added_by == 'admin' ? uploaded_asset(get_setting('header_logo')) : (optional($shop)->logo ? uploaded_asset($shop->logo) : ""),
                    'photos' => $photos,
                    'thumbnail_image' => uploaded_asset($data->thumbnail_img),
                    'tags' => explode(',', $data->tags),
                    'price_high_low' => $priceHighLow,
                    'choice_options' => $this->convertToChoiceOptions(json_decode($data->choice_options)),
                    'colors' => json_decode($data->colors) ?? [],
                    'has_discount' => home_base_price($data, false) != home_discounted_base_price($data, false),
                    'discount' => "-" . discount_in_percentage($data) . "%",
                    'stroked_price' => home_base_price($data),
                    'main_price' => home_discounted_base_price($data),
                    'calculable_price' => $calculable_price,
                    'currency_symbol' => currency_symbol(),
                    'current_stock' => (int) ($firstStock ? $firstStock->qty : ($data->current_stock ?? 0)),
                    'unit' => $data->unit ?? "",
                    'rating' => (float)$data->rating,
                    'rating_count' => (int)Review::where(['product_id' => $data->id])->count(),
                    'earn_point' => (float)$data->earn_point,
                    'description' => $data->getTranslation('description'),
                    'downloads' => $data->pdf ? uploaded_asset($data->pdf) : null,
                    'video_link' => $data->video_link != null ?  $data->video_link : "",
                    'brand' => $brand,
                    'link' => route('product', $data->slug),
                    'wholesale' => $whole_sale,
                    'est_shipping_time' => (int)$data->est_shipping_days,

                ];
            })
        ];
    }

    public function with($request)
    {
        return [
            'success' => true,
            'status' => 200
        ];
    }

    protected function convertToChoiceOptions($data)
    {
        $result = array();
        if ($data) {
            foreach ($data as $key => $choice) {
                $attribute = Attribute::find($choice->attribute_id);
                $item['name'] = $choice->attribute_id;
                $item['title'] = $attribute ? $attribute->getTranslation('name') : '';
                $item['options'] = $choice->values;
                array_push($result, $item);
            }
        }
        return $result;
    }

    protected function convertPhotos($data)
    {
        $result = array();
        foreach ($data as $key => $item) {
            array_push($result, uploaded_asset($item));
        }
        return $result;
    }
}
