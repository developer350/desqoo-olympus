<?php

namespace App\Http\Requests\SerialNumbers;

use App\Models\SerialNumber;
use Illuminate\Foundation\Http\FormRequest;

class StoreSerialNumberAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SerialNumber|null $serialNumber */
        $serialNumber = $this->route('serialNumber');

        return $serialNumber !== null && ($this->user()?->can('update', $serialNumber) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,csv,txt,png,jpg,jpeg,webp',
                'max:10240',
            ],
        ];
    }
}
