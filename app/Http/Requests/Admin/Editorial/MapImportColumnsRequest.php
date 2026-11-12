<?php

namespace App\Http\Requests\Admin\Editorial;

use App\Models\DataImport;
use App\Services\Editorial\ImportProcessor;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Field mapping for a staged CSV whose headers did not match the template (AD S14).
 */
class MapImportColumnsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each template field maps to one of the uploaded file's headers; required fields must be mapped
     * and a header may be used once.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var DataImport $import */
        $import = $this->route('import');
        $definition = ImportProcessor::TYPES[$import->type];
        $headers = $import->mapping['headers'] ?? [];

        $rules = ['columns' => ['required', 'array:'.implode(',', $definition['columns'])]];

        foreach ($definition['columns'] as $field) {
            $rules["columns.{$field}"] = [
                in_array($field, $definition['required'], true) ? 'required' : 'nullable',
                'string',
                Rule::in($headers),
            ];
        }

        return $rules;
    }

    /**
     * Reject a file column chosen for more than one field.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $chosen = collect((array) $this->input('columns', []))->filter(fn ($value) => is_string($value) && $value !== '');

                $repeated = $chosen->duplicates()->values()->all();

                $chosen->filter(fn (string $header) => in_array($header, $repeated, true))->keys()->each(fn (string $field) => $validator->errors()->add(
                    "columns.{$field}",
                    'This file column is already mapped to another field.',
                ));
            },
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'columns.*.required' => 'Choose the file column for this required field.',
            'columns.*.in' => 'Choose a column from the uploaded file.',
        ];
    }
}
