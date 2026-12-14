<?php

namespace App\Utility;

use App\Models\BusinessSetting;
use Illuminate\Http\Request;

/** A seller's answers to the verification form the admin defined. */
class SellerVerification
{
    /** Validates the request against the form and returns the answers to keep. */
    public static function collect(Request $request): array
    {
        $elements = json_decode(BusinessSetting::where('type', 'verification_form')->value('value')) ?: [];

        $rules = $names = [];
        foreach ($elements as $i => $element) {
            $rules['element_' . $i] = match ($element->type) {
                // Checked by content: a script named like a picture must never reach the uploads folder.
                'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx', 'max:10240'],
                'multi_select' => ['required', 'array'],
                default => ['required', 'string', 'max:1000'],
            };
            $names['element_' . $i] = $element->label;
        }
        $request->validate($rules, [], $names);

        $answers = [];
        foreach ($elements as $i => $element) {
            $value = $request['element_' . $i];
            $answers[] = [
                'type' => $element->type === 'radio' ? 'select' : $element->type,
                'label' => $element->label,
                'value' => match ($element->type) {
                    'file' => $value->store('uploads/verification_form'),
                    'multi_select' => json_encode($value),
                    default => $value,
                },
            ];
        }

        return $answers;
    }
}
