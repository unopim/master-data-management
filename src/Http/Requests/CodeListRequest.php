<?php

namespace Webkul\MasterDataManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\MasterDataManagement\Http\Requests\Concerns\ReadsSwitches;
use Webkul\MasterDataManagement\Models\CodeListAttributeLinkProxy;
use Webkul\MasterDataManagement\Models\CodeListProxy;
use Webkul\MasterDataManagement\Services\CodeListOptionSync;

class CodeListRequest extends FormRequest
{
    use ReadsSwitches;

    public function authorize(): bool
    {
        return bouncer()->hasPermission(
            $this->isCreating() ? 'masterdata.code_lists.create' : 'masterdata.code_lists.edit'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $defaultLocale = config('masterdata.default_locale');

        return [
            'code' => $this->isCreating()
                ? ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,63}$/', Rule::unique(CodeListProxy::modelClass(), 'code')]
                : ['prohibited'],
            'owner'                                => ['nullable', 'string', 'max:255'],
            'is_versioned'                         => ['sometimes', 'boolean'],
            'attribute_id'                         => [
                'nullable',
                'integer',
                Rule::exists(AttributeProxy::modelClass(), 'id')->whereIn('type', CodeListOptionSync::ATTRIBUTE_TYPES),
                Rule::unique(CodeListAttributeLinkProxy::modelClass(), 'attribute_id')->ignore($this->route('id'), 'code_list_id'),
            ],
            'sync_enabled'                         => ['sometimes', 'boolean'],
            'translations'                         => ['required', 'array'],
            'translations.'.$defaultLocale.'.name' => ['required', 'string', 'max:255'],
            'translations.*.name'                  => ['nullable', 'string', 'max:255'],
            'translations.*.description'           => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code'                       => trans('masterdata::app.code-lists.form.code'),
            'owner'                      => trans('masterdata::app.code-lists.form.owner'),
            'attribute_id'               => trans('masterdata::app.code-lists.attribute-sync.attribute'),
            'translations.*.name'        => trans('masterdata::app.code-lists.form.name'),
            'translations.*.description' => trans('masterdata::app.code-lists.form.description'),
        ];
    }

    /**
     * Read the switches as booleans.
     */
    protected function prepareForValidation(): void
    {
        $this->readSwitches(['is_versioned', 'sync_enabled']);
    }

    /**
     * Get the validated payload keyed for the repository: translations become locale-keyed attributes.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->safe()->except(['translations', 'attribute_id', 'sync_enabled']);

        $locales = core()->getAllActiveLocales()->pluck('code')->all();

        foreach ((array) $this->validated('translations', []) as $locale => $values) {
            if (in_array($locale, $locales, true)) {
                $data[$locale] = [
                    'name'        => $values['name'] ?? null,
                    'description' => $values['description'] ?? null,
                ];
            }
        }

        return $data;
    }

    /**
     * The attribute link of the form: the linked attribute id, or null for none, and whether to sync on publish.
     *
     * @return array{attribute_id: int|null, sync_enabled: bool}
     */
    public function linkPayload(): array
    {
        return [
            'attribute_id' => $this->filled('attribute_id') ? (int) $this->validated('attribute_id') : null,
            'sync_enabled' => (bool) $this->validated('sync_enabled', true),
        ];
    }

    protected function isCreating(): bool
    {
        return ! $this->route('id');
    }
}
