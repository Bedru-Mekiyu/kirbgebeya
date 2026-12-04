<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ProductMiniCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function ($data) {
                $wholesale_product = ($data->wholesale_product == 1);
                $basePrice = home_base_price($data, false);
                $discountedPrice = home_discounted_base_price($data, false);
                $discountPct = round((($basePrice - $discountedPrice) * 100) / ($basePrice > 0 ? $basePrice : 1));
                $thumbnailUrl = $data->relationLoaded('thumbnail')
                    ? get_image($data->thumbnail)
                    : uploaded_asset($data->thumbnail_img);

                return [
                    'id' => $data->id,
                    'slug' => $data->slug,
                    'name' => $data->getTranslation('name'),
                    'thumbnail_image' => $thumbnailUrl,
                    'has_discount' => $basePrice != $discountedPrice,
                    'discount' => "-" . $discountPct . "%",
                    'stroked_price' => format_price($basePrice),
                    'main_price' => format_price($discountedPrice),
                    'rating' => (float) $data->rating,
                    'sales' => (int) $data->num_of_sale,
                    'is_wholesale' => $wholesale_product,
                    'links' => [
                        'details' => route('products.show', $data->id),
                    ]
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
}
