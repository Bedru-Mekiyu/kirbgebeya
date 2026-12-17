<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        // The colour switch left on with no colour picked means a product without colours.
        if ($this->has('colors_active') && !$this->filled('colors')) {
            $this->request->remove('colors_active');
            $this->getInputSource()->remove('colors_active');
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [];

        $rules['name']          = 'required|max:255';
        $rules['category_ids']  = 'required';
        $rules['category_id']   = ['required', Rule::in($this->category_ids)];
        $rules['unit']         = 'sometimes|required';
        $rules['min_qty']      = 'sometimes|required|integer|min:1';
        $rules['unit_price']    = 'sometimes|required|numeric|gt:0';
        if ($this->get('discount_type') == 'amount') {
            $rules['discount'] = 'sometimes|required|numeric|min:0|lt:unit_price';
        } else {
            $rules['discount'] = 'sometimes|required|numeric|min:0|lt:100';
        }
        $rules['current_stock'] = 'sometimes|required|numeric|min:0';
        $rules['flat_shipping_cost'] = 'nullable|numeric|min:0';
        $rules['shipping_cost'] = 'nullable|numeric|min:0';
        $rules['tax.*'] = 'nullable|numeric|min:0';
        $rules['starting_bid']  = 'sometimes|required|numeric|min:1';
        $rules['auction_date_range']  = 'sometimes|required';

        // Attribute ids name the fields that follow, so anything else is refused first.
        $rules['choice_no.*'] = 'integer';
        foreach (array_filter((array) $this->choice_no, 'is_scalar') as $no) {
            $rules['choice_options_' . $no] = 'required|array';
        }

        // Price and stock of each variant, named after it: price_Red, qty_Red.
        $amountOff = $this->get('discount_type') == 'amount' && is_numeric($this->discount) && $this->discount > 0 ? $this->discount : null;
        foreach (array_keys($this->all()) as $field) {
            if (strpos((string) $field, 'price_') === 0) {
                $rules[$field] = 'nullable|numeric|min:0' . ($amountOff === null ? '' : '|gt:' . $amountOff);
            } elseif (strpos((string) $field, 'qty_') === 0) {
                $rules[$field] = 'nullable|numeric|min:0';
            }
        }

        return $rules;
    }

    /**
     * Get the validation messages of rules that apply to the request.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'name.required'             => translate('Product name is required'),
            'choice_options_*.required' => translate('Choose at least one value for each attribute'),
            'category_ids.required'     => translate('Product category is required'),
            'category_id.required'      => translate('Main Category is required'),
            'category_id.in'            => translate('Main Category must be within selected categories'),
            'unit.required'             => translate('Product unit is required'),
            'min_qty.required'          => translate('Minimum purchase quantity is required'),
            'min_qty.integer'           => translate('Minimum purchase must be a whole number'),
            'min_qty.min'               => translate('Minimum purchase must be at least 1'),
            'discount.min'              => translate('Discount cannot be below 0'),
            'current_stock.min'         => translate('Current stock cannot be below 0'),
            'flat_shipping_cost.min'    => translate('Shipping cost cannot be below 0'),
            'shipping_cost.min'         => translate('Shipping cost cannot be below 0'),
            'tax.*.min'                 => translate('Tax cannot be below 0'),
            'price_*.gt'                => translate('Discount should be less than the price of every variant'),
            'price_*.min'               => translate('The price of a variant cannot be below 0'),
            'qty_*.min'                 => translate('The stock of a variant cannot be below 0'),
            'unit_price.gt'             => translate('The unit price must be greater than 0'),
            'unit_price.required'       => translate('Unit price is required'),
            'unit_price.numeric'        => translate('Unit price must be numeric'),
            'discount.required'         => translate('Discount is required'),
            'discount.numeric'          => translate('Discount must be numeric'),
            'discount.lt'               => translate('Discount should be less than unit price'),
            'current_stock.required'    => translate('Current stock is required'),
            'current_stock.numeric'     => translate('Current stock must be numeric'),
            'starting_bid.required'     => translate('Starting Bid is required'),
            'starting_bid.numeric'      => translate('Starting Bid must be numeric'),
            'starting_bid.required'     => translate('Minimum Starting Bid is 1'),
            'auction_date_range.required' => translate('Auction Date Range is required')
        ];
    }

    /**
     * Get the error messages for the defined validation rules.*
     * @return array
     */
    public function failedValidation(Validator $validator)
    {
        // dd($this->expectsJson());
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $validator->errors()->all(),
                'result' => false
            ], 422));
        } else {
            throw (new ValidationException($validator))
                ->errorBag($this->errorBag)
                ->redirectTo($this->getRedirectUrl());
        }
    }
}
