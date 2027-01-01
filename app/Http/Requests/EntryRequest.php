<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EntryRequest extends FormRequest
{
    const COMPONENTS = ['Brokerage', 'Exchange', 'CDS', 'SEC', 'Taxes', 'Clearing'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('symbol')) {
            $this->merge(['symbol' => strtoupper((string) $this->symbol)]);
        }
    }

    public function rules(): array
    {
        $price = ['required', 'regex:/^\d{1,12}(\.\d{1,6})?$/', 'numeric', 'gt:0'];
        $security = ['required', 'integer', Rule::exists('securities', 'id')->where('user_id', $this->user()->id)];
        $fee = 'regex:/^\d{1,16}(\.\d{1,6})?$/';

        return match ($this->route()->getName()) {
            'security' => ['symbol' => ['required', 'regex:/^[A-Z0-9][A-Z0-9.\-]{0,39}$/', Rule::unique('securities')->where('user_id', $this->user()->id)], 'company' => 'required|string|max:255', 'exchange' => 'nullable|string|max:255', 'sector' => 'nullable|string|max:255'],
            'quote' => ['security_id' => $security, 'price' => $price, 'observed_at' => 'required|date_format:Y-m-d\TH:i|before_or_equal:now', 'source' => 'required|string|max:255', 'kind' => 'required|in:Official close,Last trade,Bid,Manual assumption'],
            'preferences' => ['rate' => 'required|decimal:0,4|between:0,100', 'compact' => 'required|boolean'],
            default => ['security_id' => $security, 'side' => 'required|in:BUY,SELL', 'day' => 'required|date_format:Y-m-d|before_or_equal:today', 'sequence' => 'required|integer|min:1|max:2147483647', 'quantity' => 'required|integer|min:1|max:1000000000', 'price' => $price, 'mode' => 'required|in:total,breakdown', 'status' => 'required|in:confirmed,estimated', 'fees' => ['exclude_unless:mode,total', 'required', $fee], 'items' => ['exclude_unless:mode,breakdown', 'required', 'array:'.implode(',', self::COMPONENTS), 'required_array_keys:'.implode(',', self::COMPONENTS)], 'items.*' => ['nullable', $fee], 'other' => ['exclude_unless:mode,breakdown', 'nullable', $fee], 'label' => 'exclude_unless:mode,breakdown|required_with:other|nullable|string|max:80', 'reference' => 'nullable|string|max:255', 'execution' => 'nullable|date_format:H:i', 'settlement' => 'nullable|date_format:Y-m-d|after_or_equal:day', 'notes' => 'nullable|string|max:5000', 'token' => 'required|uuid']
        };
    }
}
