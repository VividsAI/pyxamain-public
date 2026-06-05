<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProSkills\System\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSkillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        // If file is present, validate the file upload
        if ($this->hasFile('file')) {
            return [
                'file' => ['required', 'file', 'max:5120', function ($attribute, $value, $fail) {
                    $origExt = strtolower($value->getClientOriginalExtension());
                    $mime = $value->getMimeType();

                    // Block archive/container uploads regardless of mime quirks.
                    if (in_array($origExt, ['zip', 'skill'], true) || $mime === 'application/zip') {
                        $fail(__('Zip and .skill uploads are not allowed. Please upload a single markdown file.'));
                        return;
                    }

                    $allowedExts = ['md', 'markdown'];
                    $allowedMimes = ['text/plain', 'text/markdown', 'text/x-markdown', 'application/octet-stream'];

                    if (! in_array($origExt, $allowedExts, true) && ! in_array((string) $mime, $allowedMimes, true)) {
                        $fail(__('Please upload a markdown file (.md).'));
                    }
                }],
            ];
        }

        // Otherwise, validate manual creation fields
        return [
            'name'         => ['required', 'string', 'max:255'],
            'description'  => ['required', 'string', 'max:2000'],
            'instructions' => ['required', 'string', 'max:50000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.max' => __('The skill file must not be larger than 5MB.'),
        ];
    }
}
