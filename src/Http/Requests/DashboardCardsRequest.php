<?php

namespace Webkul\MasterDataManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DashboardCardsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return bouncer()->hasPermission('masterdata');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page'   => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function pageNumber(): int
    {
        return (int) ($this->validated('page') ?: 1);
    }

    public function search(): string
    {
        return trim((string) $this->validated('search'));
    }
}
