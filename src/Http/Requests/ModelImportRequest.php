<?php

namespace Webkul\MasterDataManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Webkul\MasterDataManagement\Http\Requests\Concerns\ReadsSwitches;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleImporter;
use Webkul\MasterDataManagement\Services\ModelTransfer\ModelBundleValidator;

class ModelImportRequest extends FormRequest
{
    use ReadsSwitches;

    public function authorize(): bool
    {
        return bouncer()->hasPermission('masterdata.entity_types.model_import');
    }

    /**
     * Read the switches as booleans.
     */
    protected function prepareForValidation(): void
    {
        $this->readSwitches(['publish']);
    }

    /**
     * The upload must be a JSON file within the size limit; its name is never used. Its content is validated by the queued import.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file'    => ['required', 'file', 'extensions:json', 'mimetypes:application/json,text/plain', 'max:'.(int) config('masterdata.model_transfer.max_file_kb', 5120)],
            'publish' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'file'    => trans('masterdata::app.model-transfer.import.file'),
            'publish' => trans('masterdata::app.model-transfer.import.publish'),
        ];
    }

    /**
     * Refuse a bundle over the size caps before it is queued. Anything else, such as invalid JSON or an unsupported
     * version, is left to the queued import.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $file = $this->file('file');

                if ($validator->errors()->has('file') || ! $file instanceof UploadedFile) {
                    return;
                }

                try {
                    resolve(ModelBundleValidator::class)->assertWithinSizeCaps(resolve(ModelBundleImporter::class)->decode((string) $file->get()));
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $path => $messages) {
                        foreach ($messages as $message) {
                            if ($path === 'file') {
                                continue;
                            }

                            $validator->errors()->add('file', trans('masterdata::app.model-transfer.errors.at-path', ['path' => $path, 'message' => $message]));
                        }
                    }
                }
            },
        ];
    }
}
