<?php

namespace Caesargustav\MauveProducts\Fieldtypes;

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use Caesargustav\MauveProducts\Services\MauveApiClient;
use Statamic\Fields\Fieldtype;

class MauveProductPicker extends Fieldtype
{
    protected static $handle = 'mauve_product_picker';

    protected $component = 'mauve-product-picker';

    public function defaultValue()
    {
        return [];
    }

    public function preProcess($value)
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($row) => is_array($row) && isset($row['pzn'])
                ? ['pzn' => (string) $row['pzn']]
                : null,
            $value
        )));
    }

    public function process($value)
    {
        if (! is_array($value)) {
            return [];
        }

        $seen = [];
        $out = [];
        foreach ($value as $row) {
            if (! is_array($row) || ! isset($row['pzn'])) {
                continue;
            }
            $pzn = trim((string) $row['pzn']);
            if ($pzn === '' || isset($seen[$pzn])) {
                continue;
            }
            $seen[$pzn] = true;
            $out[] = ['pzn' => $pzn];
        }

        return $out;
    }

    public function rules(): array
    {
        return ['array', 'min:1'];
    }

    public function extraRules(): array
    {
        $value = $this->field?->value() ?? [];
        if (! is_array($value)) {
            return [];
        }

        $handle = $this->field->handle();
        $rules = [];

        foreach ($value as $i => $row) {
            $pzn = is_array($row) && isset($row['pzn']) ? trim((string) $row['pzn']) : '';
            $key = "{$handle}.{$i}.pzn";

            // Format check runs first; if it fails, the closure-based API check is skipped by the validator.
            $rowRules = ['required', 'string', 'regex:/^[0-9]{7,8}$/'];

            if ($pzn !== '' && preg_match('/^[0-9]{7,8}$/', $pzn)) {
                $rowRules[] = function ($attribute, $value, $fail) use ($pzn) {
                    $client = app(MauveApiClient::class);
                    try {
                        $product = $client->fetchProduct($pzn);
                    } catch (MauveApiException $e) {
                        $fail(__('mauve-products::validation.unknown_pzn', ['pzn' => $pzn]));

                        return;
                    }
                    if ($product === null) {
                        $fail(__('mauve-products::validation.unknown_pzn', ['pzn' => $pzn]));
                    }
                };
            }

            $rules[$key] = $rowRules;
        }

        return $rules;
    }
}
